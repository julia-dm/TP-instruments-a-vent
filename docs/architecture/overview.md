# Vue d'ensemble de l'architecture

[Retour au README](../../README.md)

Plateforme e-commerce factice (démonstrateur) vendant des instruments à vent, sous-famille des bois (ADR 0001). Le paiement, l'expédition et l'e-mail sont simulés. Ce document décrit le code tel qu'il existe ; les règles détaillées sont dans les ADR et dans [database-schema.md](database-schema.md).

## Stack

| Brique | Version / choix | Remarque |
|---|---|---|
| Symfony | 7.4 LTS (`--webapp`) | `declare(strict_types=1);` dans chaque fichier PHP |
| PHP | 8.5 (php-fpm) | Image `docker/php/Dockerfile` |
| Base | MariaDB 11.4 | Schéma uniquement par migrations |
| ORM | Doctrine ORM 3, DBAL 4 | UUIDv7 (`BINARY(16)`) et `int` pour les montants |
| Front | Twig, AssetMapper, Symfony UX (`twig-component`, `live-component`, `turbo`) | Aucun Node.js |
| Médias | VichUploaderBundle, LiipImagineBundle (driver `gd`) | Fichiers dans `public/uploads/products/`, base : nom de fichier seul |
| Back-office | EasyAdminBundle 5 | Réservé à `ROLE_ADMIN`, chemin `/admin` |
| Workflow | `symfony/workflow`, `state_machine` `order_process` | Voir ci-dessous |
| Messagerie | Symfony Messenger, transport `async` = `doctrine://default` | E-mails de confirmation |
| Démo | doctrine-fixtures-bundle, zenstruck/foundry | Fixtures = `AppStory`, factories dans `src/Factory/` |

## Services Docker

Définis dans `compose.yaml` (projet `ecommerce-sandbox`). Détails : [docs/devops/docker-setup.md](../devops/docker-setup.md).

| Service | Rôle |
|---|---|
| `nginx` | Sert `public/` (dont `/uploads/products/`) et transmet le PHP à `php:9000` |
| `php` | php-fpm 8.5, non-root `app` ; console, Composer, PHPUnit (`docker compose exec php ...`) |
| `worker` | Même image que `php` ; exécute `messenger:consume async` et envoie les e-mails vers Mailpit |
| `database` | MariaDB 11.4 |
| `phpmyadmin` | Administration SQL |
| `mailer` | Mailpit : capture SMTP (`mailer:1025`) et interface web |

## Arborescence `src/` et rôle des couches

| Dossier | Contenu | Rôle |
|---|---|---|
| `Entity/` | `Category`, `Product`, `User`, `Order`, `OrderItem`, `Embeddable/ShippingAddress` | Modèle Doctrine. `Order` n'expose pas de `setStatus()` ; `OrderItem` est en lecture seule. |
| `Repository/` | Un repository par entité | Requêtes. `ProductRepository` porte les `UPDATE` atomiques du stock. |
| `Enum/` | `OrderStatus` (BackedEnum, places du workflow), `ShippingCountry`, `CartUpdateStatus` | Valeurs fermées |
| `Service/` | `CartService` (session), `OrderPlacer` (checkout), `OrderTransitioner` (transitions sous verrou), `OrderCanceller`, `StockDecrementer`, `StockRestorer`, `RegistrationService`, `Admin/` (`OrderAdminTransitions`, `ProductAdminUpdater`, `UserAdminGuard`) | Logique métier, appelée par les contrôleurs, les commandes et les admins |
| `Controller/` | Catalogue, panier, checkout, paiement, compte, commandes, inscription, sécurité ; `Admin/` (CRUD EasyAdmin) | Contrôleurs maigres : délèguent aux services |
| `Twig/Components/` | `CartLiveComponent`, `AddToCartButtonComponent`, `CartCounter` (`#[AsLiveComponent]`) | Panier réactif sans JavaScript manuel |
| `Twig/` | `PriceExtension` (centimes vers affichage), `NavigationExtension` (menu des catégories) | Helpers Twig |
| `Dto/` | Données d'entrée et de sortie (`CheckoutData`, `ShippingAddressData`, `CartSummary`, `RegistrationData`, ...) | Contraintes `Assert` sur les DTO d'entrée |
| `Form/` | `CheckoutType`, `ShippingAddressType`, `RegistrationFormType` | Formulaires Symfony |
| `Workflow/` | `OrderStatusMarkingStore`, `OrderCheckoutGuard`, `OrderTransitionContext` | Intégration du workflow `order_process` |
| `Payment/` | `PaymentGatewayInterface`, `PaymentGatewayLocator`, `PaymentProcessor`, `Fake/FakePaymentGateway`, `PaymentOutcome`, `PaymentRedirect` | Passerelle de paiement extensible |
| `EventSubscriber/` | `OrderPaidSubscriber` (`completed.pay`), `OrderRefundedSubscriber` (`completed.refund`) | Effets de bord des transitions |
| `Mailer/` | `OrderConfirmationMailer` (`TemplatedEmail`, envoyé via Messenger) | Confirmation de commande |
| `Security/Voter/` | `OrderVoter` | Autorisations sur les commandes (propriétaire, paiement, ...) |
| `Command/` | `ExpirePendingOrdersCommand` (`app:orders:expire`) | Annulation des commandes en attente trop longtemps |
| `Exception/` | Exceptions métier (stock insuffisant, panier modifié, transition impossible, ...) | Interceptées par les services et contrôleurs qui les traitent |
| `DataFixtures/`, `Story/`, `Factory/` | `AppFixtures` délègue à `AppStory` ; factories Foundry | Données de démo |

Gabarits : `templates/` (`account/`, `admin/`, `cart/`, `catalogue/`, `checkout/`, `components/`, `emails/`, `payment/`, `registration/`, `security/`).

## Parcours principal

1. **Catalogue** : `CatalogueController` (`/`, `/catalogue`, `/catalogue/{slug}`, `/produit/{id}`). Seuls les produits actifs (`isActive`) sont affichés.
2. **Panier en session** : `CartService` stocke `[uuid => quantité]` dans la clé `cart` (50 lignes max, quantité de 1 à `min(stock, 10)`). Aucune `Order` n'existe à ce stade (ADR 0003). Le panier se modifie par les composants Live.
3. **Checkout** (`/commande`, `ROLE_USER`) : `OrderPlacer::place()` crée une `Order` (`cart`), ajoute les lignes par `OrderItem::snapshot()`, copie l'adresse dans `ShippingAddress`, applique `checkout` (`cart` vers `pending_payment`) dans **une seule transaction**, puis vide le panier après le `commit`. Une empreinte du panier protège contre une modification concurrente (`CartChangedException`).
4. **Paiement factice** : depuis le détail de la commande, `POST /compte/commandes/{id}/payer` (`PaymentController`) passe par `PaymentProcessor::start()` puis redirige vers `/paiement-factice/{id}` (`FakePaymentController`). Trois actions : succès (`/succes`, transition `pay`), échec (`/echec`, aucune transition, retour au détail de commande), abandon (`/abandon`, transition `cancel`).
5. **Transition `pay`** : `PaymentProcessor::confirm()` appelle `OrderTransitioner::applyLocked('pay')`. Dans la même transaction, `OrderPaidSubscriber` décrémente le stock (`UPDATE ... WHERE stock >= :q`) puis envoie l'e-mail de confirmation (`TemplatedEmail` mis en file Messenger). Si le stock est insuffisant, tout est annulé et la commande reste en `pending_payment`.
6. **Traitement** : l'e-mail est consommé par le service `worker` et apparaît dans Mailpit.
7. **Back-office** (`/admin`, `ROLE_ADMIN`) : sur le détail d'une commande, `ship` (`paid` vers `shipped`), `cancel` et `refund` (`paid` ou `shipped` vers `refunded`, avec remise en stock par `OrderRefundedSubscriber`). Les transitions passent par `OrderAdminTransitions` puis `OrderTransitioner`. `pay` n'est pas proposé à l'administration.
8. **Expiration** : `php bin/console app:orders:expire --older-than=24 [--dry-run]` annule les `pending_payment` plus anciennes que le délai (transition `cancel`). Pas encore planifiée (cron prévu en préproduction, étape 13).

## Workflow `order_process`

Source : `config/packages/workflow.yaml`. Les places sont les cas de `App\Enum\OrderStatus`. Le marking store `App\Workflow\OrderStatusMarkingStore` est le seul chemin d'écriture du statut (il appelle la méthode privée `Order::changeStatus()`).

```mermaid
stateDiagram-v2
    [*] --> cart
    cart --> pending_payment : checkout
    pending_payment --> paid : pay
    paid --> shipped : ship
    cart --> cancelled : cancel
    pending_payment --> cancelled : cancel
    paid --> refunded : refund
    shipped --> refunded : refund
    cancelled --> [*]
    refunded --> [*]
```

| Transition | De | Vers | Garde / effet |
|---|---|---|---|
| `checkout` | `cart` | `pending_payment` | `OrderCheckoutGuard` : lignes présentes, total > 0, adresse renseignée |
| `pay` | `pending_payment` | `paid` | `OrderPaidSubscriber` : décrément du stock, e-mail (ignoré si `source=fixtures`) |
| `ship` | `paid` | `shipped` | Aucun effet de bord |
| `cancel` | `cart`, `pending_payment` | `cancelled` | Aucun effet de bord |
| `refund` | `paid`, `shipped` | `refunded` | `OrderRefundedSubscriber` : remise en stock des produits existants |

Les gardes ne contiennent que les invariants métier. Les autorisations (qui peut faire quoi) sont dans `OrderVoter` et les contrôleurs. Toute transition passe par `OrderTransitioner::applyLocked()` : transaction, `refresh(PESSIMISTIC_WRITE)`, `can()`, `apply()`.

## Invariants

- **Montants** : `int` en centimes, colonnes `INT UNSIGNED`, prix TTC. Aucun `float` (CLAUDE.md §4.1).
- **Identifiants** : UUIDv7 pour `Product`, `Order`, `User` (`BINARY(16)`, affectés dans le constructeur). Entiers pour `Category` et `OrderItem` (ADR 0002).
- **Snapshot** : `OrderItem` copie `productName`, `productImage` et `unitPriceInCents` au moment de l'achat. Il ne change plus ensuite. `product_id` peut devenir `NULL` (`ON DELETE SET NULL`).
- **Statut** : jamais de `setStatus()`. Seul le workflow modifie le statut (ADR 0004).
- **Images** : nom de fichier seul en base, fichiers physiques conservés (`delete_on_update` et `delete_on_remove` à `false`).
- **Verrou optimiste** : `Product.version` (`#[ORM\Version]`). Les décréments et remises en stock l'incrémentent aussi (`UPDATE ... version = version + 1`), ce qui fait échouer une édition admin concurrente (ADR 0006).
- **Dépendances** : injection par promotion de propriétés (`private readonly`) ; la passerelle de paiement est choisie par `PAYMENT_GATEWAY` (ADR 0005).

## Décisions d'architecture (ADR)

| ADR | Sujet |
|---|---|
| [0001](decisions/0001-categorie-instruments-bois.md) | Classement par entité `Category`, sous-famille des bois |
| [0002](decisions/0002-conventions-modele-donnees.md) | Conventions du modèle : UUIDv7, montants en centimes, `OrderItem` figé, statut |
| [0003](decisions/0003-panier-session.md) | Panier en session, composants Live, frontière avec la commande |
| [0004](decisions/0004-commande-workflow.md) | Commande, checkout, workflow `order_process`, adresse de livraison |
| [0005](decisions/0005-paiement-factice.md) | Paiement factice, passerelle extensible, stock et e-mail |
| [0006](decisions/0006-back-office-easyadmin.md) | Back-office EasyAdmin, verrou optimiste, remboursement, expiration |

Schéma de la base : [database-schema.md](database-schema.md).
