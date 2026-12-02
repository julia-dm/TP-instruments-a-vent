# Schéma de la base de données

[Retour au README](../../README.md)

Modèle conçu à l'étape 4 (branche `feature/04-datas-model`) pour MariaDB 11.4, Doctrine ORM 3 et DBAL 4.6.
Décisions associées :

- [ADR 0001 — Catégories (bois)](decisions/0001-categorie-instruments-bois.md)
- [ADR 0002 — Conventions du modèle](decisions/0002-conventions-modele-donnees.md)

## Vue d'ensemble

```
category 1 ──< product 1 ──< (0..n) order_item >── 1 order >── 1 user
                         (SET NULL)                (CASCADE)    (RESTRICT)
```

| Entité | Table | Clé primaire | Rôle |
|---|---|---|---|
| `Category` | `category` | `INT UNSIGNED` auto-incrémentée | Type d'instrument de la famille des bois |
| `Product` | `product` | UUIDv7 (`BINARY(16)`) | Instrument vendu |
| `User` | `` `user` `` | UUIDv7 (`BINARY(16)`) | Compte client ou administrateur |
| `Order` | `` `order` `` | UUIDv7 (`BINARY(16)`) | Commande, pilotée par le workflow `order_process` |
| `OrderItem` | `order_item` | `INT UNSIGNED` auto-incrémentée | Ligne de commande : archive figée, non modifiable |

`user` et `order` sont des mots réservés (ou sensibles) en SQL. Leurs noms de table sont donc protégés par des backticks dans le mapping (`#[ORM\Table(name: '`order`')]`), comme le génère `make:entity`.

## Conventions communes

- `declare(strict_types=1);` dans chaque fichier, classes `final` sauf contrainte de Doctrine (les entités ne sont **pas** `final`, à cause des proxys).
- UUIDv7 : `#[ORM\Column(type: UuidType::NAME, unique: true)]`, propriété `private Uuid $id`, affectée dans le constructeur (`$this->id = Uuid::v7();`). Dans les requêtes, toujours `setParameter(..., UuidType::NAME)`.
- Montants : `int` en centimes, `INT UNSIGNED` (`options: ['unsigned' => true]`). Prix TTC, une seule devise (EUR).
- Dates : `\DateTimeImmutable`, type `Types::DATETIME_IMMUTABLE`. `createdAt` est affecté dans le constructeur. `updatedAt` est mis à jour par un callback `#[ORM\PreUpdate]` (entités en `#[ORM\HasLifecycleCallbacks]`).
- Noms de colonnes : stratégie `underscore` (`priceInCents` donne `price_in_cents`).
- Index et contraintes d'unicité **nommés explicitement** (`#[ORM\Index(name: ...)]`, `#[ORM\UniqueConstraint(name: ...)]`) pour que les migrations restent lisibles.

## `Category`

| Propriété | Colonne | Type SQL | Null | Contraintes / validation |
|---|---|---|---|---|
| `id` | `id` | `INT UNSIGNED` AI | non | PK |
| `name` | `name` | `VARCHAR(100)` | non | unique `uniq_category_name` ; `NotBlank`, `Length(max: 100)` |
| `slug` | `slug` | `VARCHAR(120)` | non | unique `uniq_category_slug` ; `NotBlank`, `Length(max: 120)`, `Regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')` |
| `description` | `description` | `TEXT` | oui | — |
| `position` | `position` | `SMALLINT UNSIGNED` | non, défaut `0` | index `idx_category_position` ; `PositiveOrZero` |
| `products` | — | OneToMany inverse (`mappedBy: 'category'`) | — | pas de cascade, pas d'`orphanRemoval` |

Classe : `#[UniqueEntity('name')]`, `#[UniqueEntity('slug')]`. `__toString()` renvoie `name` (listes EasyAdmin).

## `Product`

| Propriété | Colonne | Type SQL | Null | Contraintes / validation |
|---|---|---|---|---|
| `id` | `id` | `BINARY(16)` (uuid) | non | PK, UUIDv7 |
| `category` | `category_id` | FK vers `category.id` | non | `ON DELETE RESTRICT` ; `NotNull` |
| `name` | `name` | `VARCHAR(150)` | non | `NotBlank`, `Length(max: 150)` |
| `description` | `description` | `TEXT` | oui | — |
| `priceInCents` | `price_in_cents` | `INT UNSIGNED` | non | `Positive` |
| `stock` | `stock` | `INT UNSIGNED` | non, défaut `0` | `PositiveOrZero` |
| `imageFilename` | `image_filename` | `VARCHAR(255)` | oui | nom de fichier seul (jamais de BLOB) |
| `imageFile` | — (non mappé) | `?File` | — | `#[Vich\UploadableField(mapping: 'products', fileNameProperty: 'imageFilename')]` ; `Image(maxSize: '5M', mimeTypes: ['image/jpeg', 'image/png', 'image/webp'])` |
| `isActive` | `is_active` | `TINYINT(1)` | non, défaut `1` | index `idx_product_active` |
| `createdAt` | `created_at` | `DATETIME` | non | constructeur |
| `updatedAt` | `updated_at` | `DATETIME` | non | constructeur + `PreUpdate` + `setImageFile()` |

Autres points :

- La classe porte `#[Vich\Uploadable]` (namespace `Vich\UploaderBundle\Mapping\Attribute`), indispensable avec Vich 3.0.
- `setImageFile(?File $file)` met `updatedAt` à jour quand `$file !== null`. C'est ce qui permet à Doctrine de détecter le changement et à Vich d'enregistrer le fichier.
- Pas de slug produit : la page détail utilise l'UUID (étape 6).
- Pas de setter d'identifiant. `setPriceInCents(int)` et `setStock(int)` sont typés `int`.

## `User`

Minimum compatible avec `make:user` (l'authentification arrive à l'étape 7).

| Propriété | Colonne | Type SQL | Null | Contraintes / validation |
|---|---|---|---|---|
| `id` | `id` | `BINARY(16)` (uuid) | non | PK, UUIDv7 |
| `email` | `email` | `VARCHAR(180)` | non | unique `uniq_user_email` ; `NotBlank`, `Email`, `Length(max: 180)` |
| `roles` | `roles` | `JSON` | non | `list<string>` ; `getRoles()` ajoute toujours `ROLE_USER` |
| `password` | `password` | `VARCHAR(255)` | non | mot de passe **haché** uniquement |
| `createdAt` | `created_at` | `DATETIME` | non | constructeur |
| `orders` | — | OneToMany inverse (`mappedBy: 'customer'`) | — | pas de cascade |

Autres points :

- Implémente `UserInterface` et `PasswordAuthenticatedUserInterface`. `getUserIdentifier()` renvoie l'email.
- `setEmail()` normalise l'adresse en minuscules (`mb_strtolower(trim(...))`), pour que la contrainte d'unicité ne soit pas contournée par la casse.
- `#[UniqueEntity('email', message: 'Un compte existe déjà avec cette adresse e-mail.')]`.
- Reprendre les méthodes générées par `make:user` en Symfony 7.4 (`__serialize()` qui stocke un hash `crc32c` du mot de passe, `eraseCredentials()` dépréciée marquée `#[\Deprecated]`), mais avec l'identifiant UUIDv7.
- Nom, prénom et adresse ne sont pas ajoutés : ils seront décidés à l'étape 7 (compte) ou 9 (livraison).

## `Order`

| Propriété | Colonne | Type SQL | Null | Contraintes / validation |
|---|---|---|---|---|
| `id` | `id` | `BINARY(16)` (uuid) | non | PK, UUIDv7 |
| `reference` | `reference` | `VARCHAR(32)` | non | unique `uniq_order_reference` ; format `CMD-AAAAMMJJ-XXXXXXXX` (8 hexadécimaux majuscules tirés de `random_bytes(4)`), générée dans le constructeur |
| `customer` | `customer_id` | FK vers `` `user`.id `` | non | `ON DELETE RESTRICT` |
| `status` | `status` | `VARCHAR(20)` | non, défaut `'cart'` | `enumType: OrderStatus::class` ; index `idx_order_status` |
| `totalInCents` | `total_in_cents` | `INT UNSIGNED` | non, défaut `0` | recalculé par l'entité |
| `items` | — | OneToMany (`mappedBy: 'order'`) | — | `cascade: ['persist']`, `orphanRemoval: true` |
| `createdAt` | `created_at` | `DATETIME` | non | constructeur ; index `idx_order_created_at` |
| `updatedAt` | `updated_at` | `DATETIME` | non | constructeur + `PreUpdate` |

Comportement :

- Constructeur `__construct(User $customer)` : il affecte l'id, la référence, `status = OrderStatus::Cart`, `totalInCents = 0` et les dates.
- `getStatus(): OrderStatus`, **sans `setStatus()` public** (ADR 0002). Le marking store du workflow est prévu à l'étape 9.
- `addItem(OrderItem $item): void` : `LogicException` si le statut n'est pas `Cart`, ou si la ligne appartient à une autre commande. Ajoute la ligne puis appelle `recalculateTotal()` (privée).
- `getItems()` renvoie une `Collection` en lecture. Pas de `removeItem()` à cette étape (inutile avant l'étape 9).
- Le total n'a **pas** de setter public.

## `OrderItem`

Archive figée : aucun setter, `#[ORM\Entity(repositoryClass: OrderItemRepository::class, readOnly: true)]`.

| Propriété | Colonne | Type SQL | Null | Contraintes / validation |
|---|---|---|---|---|
| `id` | `id` | `INT UNSIGNED` AI | non | PK |
| `order` | `order_id` | FK vers `` `order`.id `` | non | `ON DELETE CASCADE` ; `inversedBy: 'items'` |
| `product` | `product_id` | FK vers `product.id` | **oui** | `ON DELETE SET NULL` (référence de confort, pas de relation inverse sur `Product`) |
| `productName` | `product_name` | `VARCHAR(150)` | non | copie de `Product::name` |
| `productImage` | `product_image` | `VARCHAR(255)` | oui | copie de `Product::imageFilename` |
| `unitPriceInCents` | `unit_price_in_cents` | `INT UNSIGNED` | non | copie de `Product::priceInCents` |
| `quantity` | `quantity` | `INT UNSIGNED` | non | `Positive` (vérifiée par la fabrique : `InvalidArgumentException` si `< 1`) |

Autres points :

- Unicité `uniq_order_item_order_product (order_id, product_id)` : une ligne par produit et par commande. Les quantités sont regroupées en amont (le panier stocke déjà `[productUuid => quantity]`). Plusieurs `product_id` à `NULL` restent permis.
- Fabrique `public static function snapshot(Order $order, Product $product, int $quantity): self` : copie les trois valeurs, puis appelle `$order->addItem($item)`. Le constructeur est **privé**.
- `getLineTotalInCents(): int` = `unitPriceInCents * quantity`. Calculé, non stocké.

## `App\Enum\OrderStatus`

```php
enum OrderStatus: string
{
    case Cart = 'cart';
    case PendingPayment = 'pending_payment';
    case Paid = 'paid';
    case Shipped = 'shipped';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';
}
```

Les valeurs sont exactement les noms des places du futur `state_machine` `order_process` (étape 9). Une méthode `label(): string` (libellé français pour EasyAdmin et Twig) est autorisée. **Aucune** logique de transition dans l'enum : c'est le rôle du workflow.

## Règles de suppression

| Suppression de… | Effet |
|---|---|
| `Category` avec produits | refusée (`RESTRICT`) |
| `Product` | les `order_item.product_id` passent à `NULL`, le snapshot est conservé. Il vaut mieux désactiver (`isActive = false`) que supprimer. |
| `User` avec commandes | refusée (`RESTRICT`). Une éventuelle anonymisation RGPD est à prévoir plus tard. |
| `Order` | ses lignes sont supprimées (`CASCADE` en base, `orphanRemoval` côté ORM) |

Images : `delete_on_update` et `delete_on_remove` sont à `false` dans le mapping Vich `products`, pour que les images référencées par l'historique restent disponibles (ADR 0002).
