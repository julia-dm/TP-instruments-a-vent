# 0003 — Panier en session, composants Live et frontière avec la commande

- **Date :** 2026-12-04
- **Statut :** acceptée
- **Étape :** 8 (panier), branche `feature/08-shoppingCart`

## Contexte

CLAUDE.md §4.2 impose :

- un service `App\Service\CartService` qui manipule la session via `RequestStack::getSession()` et ne stocke que des paires `[productUuid => quantity]` ;
- l'affichage et la modification du panier uniquement par des `#[AsLiveComponent]` (`CartLiveComponent`, `AddToCartButtonComponent`), sans `fetch()` manuel ;
- des montants en centimes (`int`).

L'entité `Order` existe déjà, avec l'état initial `OrderStatus::Cart` et un `customer` obligatoire (ADR 0002). Le workflow `order_process` arrive à l'étape 9 et la décrémentation du stock à l'étape 10 (`workflow.order_process.completed.pay`).

Plusieurs points restaient ouverts : le lien entre le panier en session et l'état `cart`, le panier anonyme, le comportement à la connexion et à la déconnexion, les règles de quantité et de stock, la synchronisation du compteur de l'en-tête et la protection CSRF des actions Live avec le CSRF « stateless » mis en place à l'étape 7.

## Décision

### Frontière panier / commande
- Jusqu'au checkout, le panier existe **uniquement en session**. Aucune `Order` n'est persistée pendant l'étape 8.
- À l'étape 9, le checkout crée l'`Order` (état initial `cart`), ajoute les lignes par `OrderItem::snapshot()`, puis applique **dans la même transaction** la transition qui mène à `pending_payment` (nom fixé à l'étape 9). L'état `cart` est donc l'état initial du workflow, mais une commande persistée par le parcours client est toujours au moins en `pending_payment`. Le panier en session n'est vidé qu'après le `flush` réussi.
- Le checkout de l'étape 9 devra **revérifier** le stock et `isActive`, et prendre le prix **courant** au moment du snapshot. Le panier n'est qu'une intention d'achat.

### Stockage en session
- Clé de session unique `cart`, valeur `array<string, int>` : UUID du produit au format RFC 4122 → quantité (≥ 1). Ni prix, ni nom, ni objet sérialisé.
- Les UUID reçus sont validés (`Uuid::isValid()`) et normalisés (`Uuid::fromString()->toRfc4122()`). Un UUID invalide ou inconnu est ignoré, sans exception ni écriture en session.
- Au plus **50 lignes distinctes** (garde-fou technique contre le gonflement de la session).
- Lire le compteur ne doit pas démarrer de session pour un visiteur qui n'en a pas : `count()` renvoie `0` si la session n'est pas démarrée et que la requête n'a pas de session précédente.

### Panier anonyme, connexion, déconnexion
- Le panier est **accessible sans compte**. La connexion ne sera exigée qu'au checkout (étape 9).
- À la connexion, la stratégie `session_fixation_strategy: migrate` (défaut) conserve les attributs : le panier anonyme est conservé.
- À la déconnexion, `invalidate_session` (défaut) **vide le panier**. C'est acceptable (poste partagé, aucune persistance en base) ; défaut à confirmer par l'utilisatrice.

### Règles de quantité et de stock
- Quantité par ligne : minimum 1, maximum `min(stock, CartService::MAX_QUANTITY_PER_LINE)` avec `MAX_QUANTITY_PER_LINE = 10` (valeur à confirmer).
- À l'ajout : produit introuvable, inactif ou en rupture → refus. Quantité au-delà du plafond → **plafonnée**, avec un statut qui permet au composant d'en informer l'utilisateur.
- À la lecture (`getCart()`), le panier est **réconcilié** : une ligne dont le produit est supprimé, inactif ou en rupture est retirée ; une quantité supérieure au stock est réduite. Chaque correction produit un **message** affiché par `CartLiveComponent` (pas de retrait silencieux), et la session est réécrite.
- Le stock **n'est pas réservé** avant le paiement. Il est décrémenté à `workflow.order_process.completed.pay` (étape 10).
- Le prix affiché est le prix courant du produit. Les sous-totaux et le total sont calculés côté serveur en `int` (centimes).
- Les produits sont chargés **en une seule requête** (`ProductRepository::findByIds()`, `IN` sur des UUID binaires).

### Composants Live
- `AddToCartButtonComponent` : `LiveProp` `product` non modifiable (hydratation Doctrine, protégée par la somme de contrôle), `LiveProp(writable: true)` `quantity` bornée par `Assert\Range` et `ValidatableComponentTrait`. Une `LiveAction` `add`.
- `CartLiveComponent` : page `/panier`, aucune prop modifiable. Actions `increment`, `decrement`, `remove`, `clear` avec un `#[LiveArg] string $productId`, validé par le service.
- Compteur de l'en-tête : petit composant Live **`CartCounter`** qui écoute `#[LiveListener('cart:updated')]`. Les deux autres composants émettent `cart:updated` (`ComponentToolsTrait::emit()`) après chaque modification. Pas de Turbo Stream ni de JavaScript.
- CSRF : `symfony/ux-live-component` 3.8 protège ses requêtes en exigeant `X-Requested-With: XMLHttpRequest` et l'en-tête `Accept: application/vnd.live-component+html`. Une requête d'une autre origine déclenche donc un *preflight* CORS, auquel Symfony ne répond pas. Il n'y a pas de jeton à configurer et rien à changer dans `config/packages/csrf.yaml`.

### Contrôleur
- `CartController` (`GET /panier`, route `app_cart`), maigre : il rend un template qui contient `<twig:CartLiveComponent />`. Accès public, aucune règle `access_control`.

## Alternatives écartées

- **Panier persisté en `Order` à l'état `cart`** dès le premier ajout : contraire à CLAUDE.md §4.2. Il imposerait un `customer` (donc une connexion ou un invité) et créerait des commandes orphelines à purger.
- **Prix ou nom copiés en session** : contraire à la règle « uniquement `[uuid => quantité]` » et source de prix périmés. Le snapshot se fait au checkout.
- **Réservation du stock à l'ajout au panier** : demande une expiration et un nettoyage, et bloque le stock pour des paniers abandonnés. La décrémentation reste au paiement.
- **Retrait silencieux des produits indisponibles** : l'utilisateur verrait son total changer sans explication.
- **Compteur mis à jour par Turbo Stream ou par événement navigateur et JavaScript** : un composant Live à l'écoute d'un événement émis côté serveur suffit et respecte la règle « composants Live uniquement ».
- **Conserver le panier après déconnexion** (cookie ou base) : il faudrait une persistance hors session et une fusion à la connexion. C'est trop lourd pour la sandbox.
- **Exiger une connexion pour le panier** : frein inutile. La connexion est requise au checkout.

## Conséquences

- `ProductRepository` gagne `findByIds()` (paramètre tableau de UUID binaires, `ArrayParameterType::BINARY`, car `UuidType::NAME` ne s'applique pas aux tableaux).
- `CartService::getCart()` peut **écrire** en session (réconciliation). Il est donc appelé une fois par rendu (`computed.cart` dans le template).
- Le compteur de l'en-tête additionne les quantités en session sans requête SQL. Il peut afficher un nombre légèrement supérieur au panier réconcilié jusqu'à l'ouverture de `/panier`.
- L'étape 9 lit le panier via `CartService::getCart()` (lignes réconciliées) puis le vide via `clear()` après le `flush` de la commande.
- Les fixtures ne changent pas : le panier n'existe pas en base.
