# 0002 — Conventions du modèle de données (identifiants, montants, historique des commandes, statut)

- **Date :** 2026-12-02
- **Statut :** acceptée
- **Étape :** 4 (modèle de données), branche `feature/04-datas-model`

## Contexte

CLAUDE.md §4.1 et §4.3 imposent les règles suivantes :

- UUIDv7 pour `Product`, `Order` et `User` ;
- montants en centimes (`int`) ;
- `OrderItem` comme archive immuable ;
- statut de commande piloté uniquement par le workflow `order_process`.

Il restait à décider comment appliquer ces règles concrètement sur MariaDB 11.4 avec Doctrine ORM 3 / DBAL 4.6, VichUploader 3.0 et Workflow 7.4.

## Décision

### Identifiants
- `Product`, `Order` et `User` : propriété `Uuid $id`, type Doctrine `uuid` (`UuidType::NAME`), **affectée dans le constructeur** (`Uuid::v7()`). L'identifiant existe donc dès la construction de l'objet, avant le `flush`, et n'est jamais nul.
- DBAL ne connaît pas de type UUID natif sur MariaDB. La colonne est donc un `BINARY(16)`. Dans les requêtes DQL et QueryBuilder, il faut **toujours** passer le type au paramètre (`setParameter('id', $uuid, UuidType::NAME)`), sinon la comparaison échoue sans erreur.
- `Category` et `OrderItem` : clé entière auto-incrémentée. Elles ne sont jamais exposées par leur identifiant dans une URL (slug pour la catégorie, accès par la commande pour la ligne).

### Montants et quantités
- Tous les montants sont des `int` en centimes, colonne `INT UNSIGNED` (jusqu'à 42 949 672,95 €). Aucun `float`, aucun `decimal`.
- Les prix sont **TTC**. La TVA n'est pas modélisée à cette étape.
- Le stock et les quantités sont des `INT UNSIGNED`. La base refuse donc un stock négatif, en plus de la validation.

### Historique des commandes (snapshot)
- `OrderItem` est créé uniquement par la fabrique `OrderItem::snapshot(Order, Product, int $quantity)`, qui copie `productName`, `productImage` (= `Product::imageFilename`) et `unitPriceInCents`. Il n'a **aucun setter** et il est déclaré `#[ORM\Entity(readOnly: true)]`.
- `OrderItem.product` reste une référence de confort, **nullable**, avec `ON DELETE SET NULL` : supprimer un produit ne supprime ni ne modifie aucune ligne de commande.
- On évite toutefois de supprimer un produit : il existe un drapeau `Product::isActive` pour le retirer du catalogue.
- VichUploader : `delete_on_update` et `delete_on_remove` passent à **`false`** dans le mapping `products`. Sinon, le fichier dont le nom est copié dans `OrderItem.productImage` serait effacé dès qu'on remplace l'image ou qu'on supprime le produit, et l'historique afficherait une image cassée. Contrepartie : les fichiers orphelins s'accumulent dans `public/uploads/products/`. Une commande de nettoyage (qui ne supprime que les fichiers référencés ni par `product` ni par `order_item`) pourra être écrite plus tard.
- `Order.totalInCents` est stocké. Il est recalculé par l'entité à chaque ajout de ligne (somme des `unitPriceInCents × quantity`), jamais saisi de l'extérieur.

### Statut de commande
- `App\Enum\OrderStatus` : `string` BackedEnum à 6 cas (`cart`, `pending_payment`, `paid`, `shipped`, `cancelled`, `refunded`). La colonne est un `VARCHAR(20)` avec `enumType`, pas un `ENUM` SQL : ajouter un état ne demande qu'une migration triviale.
- `Order::$status` est privé, initialisé à `OrderStatus::Cart` dans le constructeur et exposé par `getStatus(): OrderStatus`. **Pas de `setStatus()` public** à cette étape.
- À l'étape 9, le marking store de `order_process` devra écrire le statut sans setter public. Piste retenue : un marking store dédié (`App\Workflow\OrderStatusMarkingStore`, `marking_store.service`). Le `MethodMarkingStore` de Symfony 7.4 sait convertir une BackedEnum, mais il exige une méthode `setStatus()` publique ou une propriété publique, ce qui rouvrirait la porte à `$order->setStatus(...)`. Le choix final revient à l'architecte de l'étape 9.
- Les lignes d'une commande ne peuvent être ajoutées que tant qu'elle est au statut `cart` (exception `LogicException` sinon).

## Alternatives écartées

- **Générateur Doctrine `UuidGenerator` / `doctrine.uuid_generator`** : l'identifiant ne serait connu qu'au `persist`. L'affectation dans le constructeur est plus simple à tester.
- **UUID en `CHAR(36)`** : plus lisible dans phpMyAdmin, mais plus volumineux et plus lent à indexer. `BINARY(16)` est le comportement par défaut du bridge.
- **`DECIMAL` / objet `Money`** : la règle des centimes `int` est imposée et suffit pour une seule devise (EUR).
- **`ON DELETE CASCADE` ou `RESTRICT` sur `OrderItem.product`** : `CASCADE` détruit l'historique. `RESTRICT` rendrait tout produit vendu impossible à supprimer, même par l'administrateur. Le snapshot rend `SET NULL` sans risque.
- **Copie physique de l'image dans un dossier d'archive de commande** : plus robuste, mais il faudrait gérer des fichiers au moment de la commande. Désactiver la suppression Vich suffit pour la sandbox.
- **`setStatus()` public marqué `@internal`** : repose sur la discipline des développeurs, alors que la règle « transitions uniquement » de CLAUDE.md §4.3 est stricte.

## Conséquences

- Les repositories qui filtrent sur un UUID doivent typer le paramètre (`UuidType::NAME`). À vérifier en revue.
- La configuration `config/packages/vich_uploader.yaml` change (deux booléens).
- L'étape 9 doit fournir le marking store. Tant qu'il n'existe pas, aucun code ne peut changer le statut, ce qui est voulu.
- L'étape 10 (décrémentation du stock) devra faire une mise à jour atomique (`UPDATE product SET stock = stock - :q WHERE id = :id AND stock >= :q`) ou un verrou, pour éviter la survente. Aucune colonne `version` n'est ajoutée à ce stade.
