# 0004 — Commande, checkout et workflow `order_process`

- **Date :** 2026-12-04
- **Statut :** acceptée
- **Étape :** 9 (commande et workflow), branche `feature/09-fake-payment`

## Contexte

CLAUDE.md §4.3 impose une `state_machine` nommée `order_process`, adossée à la BackedEnum `App\Enum\OrderStatus` (`cart` → `pending_payment` → `paid` → `shipped`, plus `cancelled` et `refunded`). Le statut ne change que par des transitions, jamais par `setStatus()`. La décrémentation du stock et l'e-mail de confirmation sont déclenchés sur `workflow.order_process.completed.pay` : ce point relève de l'étape 10, avec le paiement factice.

L'ADR 0002 a laissé `Order` sans setter de statut et a renvoyé le choix du marking store à cette étape. L'ADR 0003 a fixé la frontière avec le panier : l'`Order` est créée en `cart`, les lignes passent par `OrderItem::snapshot()`, la commande passe en `pending_payment` dans la même transaction et le panier n'est vidé qu'après le `flush`. Le stock, `isActive` et le prix courant sont revérifiés.

Choix produit confirmés par l'utilisatrice le 2026-12-04 :

- un **compte est obligatoire pour commander**. Le panier reste anonyme et la connexion est demandée au checkout ;
- l'**adresse de livraison est copiée dans la commande** (snapshot) ;
- la **livraison est gratuite** et les **prix sont TTC, sans ventilation de TVA**.

Vérifications faites dans `vendor/` (Symfony 7.4) :

- `MethodMarkingStore` sait convertir une BackedEnum, mais seulement par une méthode `setStatus()` **publique** ou une propriété publique ;
- la configuration `framework.workflows` accepte `places: 'FQCN::glob'` (constantes ou cas d'enum), des BackedEnum dans `from`, `to` et `initial_marking`, et `marking_store.service` ;
- les attributs `#[AsGuardListener]` et `#[AsCompletedListener]` existent ;
- `symfony/clock` est installé (fonction `Symfony\Component\Clock\now()`).

## Décision

### 1. Définition du workflow

`config/packages/workflow.yaml` :

```yaml
framework:
    workflows:
        order_process:
            type: state_machine
            audit_trail:
                enabled: '%kernel.debug%'
            marking_store:
                service: App\Workflow\OrderStatusMarkingStore
            supports:
                - App\Entity\Order
            initial_marking: cart
            places: 'App\Enum\OrderStatus::*'
            transitions:
                checkout: { from: cart, to: pending_payment }
                pay: { from: pending_payment, to: paid }
                ship: { from: paid, to: shipped }
                cancel: { from: [cart, pending_payment], to: cancelled }
                refund: { from: [paid, shipped], to: refunded }
```

| Transition | De → vers | Déclenchée par | Étape |
|---|---|---|---|
| `checkout` | `cart` → `pending_payment` | `OrderPlacer` (checkout client) | 9 |
| `pay` | `pending_payment` → `paid` | passerelle de paiement (`PaymentGatewayInterface`) | 10 |
| `ship` | `paid` → `shipped` | administrateur (EasyAdmin) | 11 |
| `cancel` | `cart`, `pending_payment` → `cancelled` | client propriétaire (étape 9), « Simuler abandon » (étape 10), administrateur (étape 11) | 9 |
| `refund` | `paid`, `shipped` → `refunded` | administrateur | 11 |

- Les places viennent de l'enum (`App\Enum\OrderStatus::*`). Un test vérifie qu'elles correspondent exactement aux valeurs de `OrderStatus::cases()`. Les `from` et `to` sont écrits en chaînes pour que le YAML reste lisible et que `workflow:dump` soit clair.
- **Pas d'annulation après paiement** : une commande `paid` sort par `ship` ou par `refund`, jamais par `cancel`.
- `cancel` depuis `cart` ne sert qu'aux données anciennes ou de test : le parcours client ne persiste jamais de commande en `cart`.
- Les 5 transitions sont déclarées dès l'étape 9 pour que le graphe soit complet. Le code de l'étape 9 n'applique que `checkout` et `cancel`.

### 2. Marking store sans setter public

- Service `App\Workflow\OrderStatusMarkingStore` (classe `final`, implémente `MarkingStoreInterface`) :
  - `getMarking()` renvoie `new Marking([$order->getStatus()->value => 1])` ;
  - `setMarking()` exige une seule place, la convertit par `OrderStatus::from()` et appelle la méthode **privée** `Order::changeStatus(OrderStatus)` grâce à une closure liée à l'objet (`\Closure::call`) ;
  - le service lève une `\InvalidArgumentException` si le sujet n'est pas une `Order` et une `LogicException` si le marquage contient plusieurs places.
- `Order::changeStatus()` est privée. Elle affecte le statut et, à la première entrée en `pending_payment`, la date `placedAt`. `Order` n'a donc **aucune méthode publique qui modifie le statut**.

### 3. Gardes métier et autorisations

- Les **gardes du workflow** ne contiennent que des invariants métier, valables partout (web, console, fixtures, tests). Le listener `App\Workflow\OrderCheckoutGuard` (`#[AsGuardListener(workflow: 'order_process', transition: 'checkout')]`) bloque la transition, avec un `TransitionBlocker` et un message en français, si la commande n'a aucune ligne, si son total vaut 0 ou si l'adresse de livraison manque.
- Les **autorisations** (qui a le droit d'agir) ne passent **pas** par des expressions `guard:` (`is_granted()` échoue sans jeton, en console et dans les fixtures). Elles relèvent d'un voter `App\Security\Voter\OrderVoter` :
  - `ORDER_VIEW` : l'utilisateur est le propriétaire (`customer`) ;
  - `ORDER_CANCEL` : l'utilisateur est le propriétaire, la commande est en `pending_payment` **et** `cancel` est possible (`WorkflowInterface::can()`).
- L'étape 10 pourra ajouter sur `pay` une garde de disponibilité du stock (voir « Frontière avec l'étape 10 »).

### 4. Adresse de livraison (snapshot)

- Embeddable Doctrine `App\Entity\Embeddable\ShippingAddress` (classe `final`, propriétés privées, getters, aucun setter), intégré à `Order` par `#[ORM\Embedded(class: ShippingAddress::class, columnPrefix: 'shipping_')]`.
- Doctrine ne gère pas les embeddables nullables : il instancie toujours l'objet. Les colonnes sont donc nullables en base (une commande en `cart` n'a pas encore d'adresse, et les lignes existantes doivent passer la migration). `Order::getShippingAddress(): ?ShippingAddress` renvoie `null` si `fullName` est nul.
- Les champs non nuls sont garantis par le constructeur de `ShippingAddress` et par la garde `checkout`.
- `Order::shipTo(ShippingAddress $address): void` n'est permise qu'au statut `cart` (`LogicException` sinon). Une fois la commande passée, l'adresse est figée.
- Pays : enum `App\Enum\ShippingCountry` (string, code ISO 3166-1 alpha-2, avec `label()`). **Défaut à confirmer : `FR`, `BE`, `LU`, `CH`.** La Suisse est hors Union européenne (douane, TVA française non applicable), mais elle est acceptée en démo puisque la TVA n'est pas ventilée. Contrôle du code postal selon le pays : 5 chiffres pour `FR`, 4 chiffres pour `BE`, `LU` et `CH`.
- **Pas de carnet d'adresses sur `User`.** Le formulaire de checkout est pré-rempli avec l'adresse de la dernière commande passée du client (`OrderRepository::findLatestShippingAddress(User)`), ou avec rien.
- Pas de numéro de téléphone (choix produit ouvert, voir « Points ouverts »).

### 5. Dates

- `placedAt` (`?\DateTimeImmutable`, colonne nullable) est la date de passage de la commande, affectée par `changeStatus()` à l'entrée en `pending_payment`. `createdAt` reste la date de création technique. Les deux sont quasi identiques dans le parcours client, mais elles divergent pour les commandes de démo ou créées par d'autres canaux. Les pages client affichent `placedAt`.
- Pas de `paidAt`, `shippedAt` ni d'historique des statuts à cette étape. L'`audit_trail` du workflow journalise les transitions en développement.
- `Order` lit l'heure par `Symfony\Component\Clock\now()` au lieu de `new \DateTimeImmutable()` (constructeur, `placedAt`, `PreUpdate`). Les fixtures et les tests peuvent alors dater les commandes avec `Clock::set(new MockClock(...))`, sans setter de date.

### 6. Checkout

- Route `GET|POST /commande` (`app_checkout`), `CheckoutController` maigre, `#[IsGranted('ROLE_USER')]`, et règle `access_control` `^/commande` → `ROLE_USER`. Un visiteur anonyme est redirigé vers `/connexion`. Le pare-feu mémorise la cible (requête GET) et l'y renvoie après connexion. Le panier en session est conservé (stratégie `migrate`, ADR 0003).
- Page : récapitulatif du panier réconcilié (lecture seule), formulaire d'adresse, total TTC, mention « Livraison gratuite », bouton « Valider la commande ».
- Données du formulaire : DTO `App\Dto\Checkout\CheckoutData`, qui contient `ShippingAddressData $address` et `string $cartFingerprint` (champ caché). Ces classes sont **mutables**, comme `RegistrationData`, parce que le composant Form hydrate les propriétés. Elles sont validées par `Assert`. Le formulaire est `CheckoutType`, qui intègre `ShippingAddressType`, et utilise le CSRF « stateless » existant (`token_id: submit`).
- **Empreinte du panier** : `CartSummary::fingerprint(): string` est un hash (`sha256`) des triplets `uuid:quantité:prix unitaire` triés. Elle est calculée au GET, envoyée en champ caché, puis comparée au POST. Si elle diffère (prix modifié, quantité changée dans un autre onglet, réconciliation), la commande est refusée. Le client valide donc exactement ce qu'il a vu. Le **montant n'est jamais lu depuis la requête** : l'empreinte sert seulement à comparer.
- Service `App\Service\OrderPlacer` (et non `OrderFactory`, nom déjà pris par la fabrique Foundry), avec `place(User $customer, ShippingAddress $address, string $expectedFingerprint): Order` :
  1. `CartService::getCart()`. Panier vide : `EmptyCartException`. Messages de réconciliation présents ou empreinte différente : `CartChangedException` (qui porte les messages) ;
  2. `EntityManagerInterface::wrapInTransaction()` : `new Order($customer)`, `shipTo()`, `OrderItem::snapshot()` pour chaque ligne (prix **courant**, produits relus par `getCart()`), contrôle `totalInCents === CartSummary::totalInCents` (`LogicException` sinon), `persist`, `apply($order, 'checkout')` ;
  3. **après** le commit seulement : `CartService::clear()`, puis renvoi de l'`Order`.
  En cas d'exception, rien n'est persisté et le panier reste intact.
- **Pas de verrou pessimiste ni de réservation de stock au checkout** : le stock n'est pas modifié à cette étape (ADR 0003). La cohérence du stock se règle à `pay`, à l'étape 10.
- Double envoi : la session (gestionnaire natif, verrouillée) sérialise les deux requêtes. La seconde trouve un panier vide et renvoie vers `/panier` avec le message « Votre panier est vide ». Une seule commande est créée. Turbo désactive aussi le bouton pendant l'envoi. Pas de jeton d'idempotence dédié.
- Réponses du contrôleur :
  - GET avec panier vide : redirection vers `/panier` avec un message flash ;
  - GET avec des corrections de réconciliation : chaque message est ajouté en flash `warning`, puis redirection vers `/panier` (la session a déjà été réécrite, la page panier ne les afficherait plus) ;
  - POST invalide : nouvel affichage avec le statut 422 ;
  - `EmptyCartException` ou `CartChangedException` : messages flash puis redirection vers `/panier` ;
  - succès : flash « Commande CMD-… enregistrée, en attente de paiement », puis redirection vers `/compte/commandes/{id}`.
- `CartLiveComponent` : la mention « La commande sera disponible prochainement » est remplacée par un lien « Commander » vers `app_checkout` (un lien GET simple, pas une `LiveAction`). Pour un visiteur anonyme, une mention signale que la connexion sera demandée.

### 7. Après la création (étape 9, sans paiement)

- La page de détail de la commande affiche son statut « En attente de paiement ». Un encart « Paiement » contient un bouton désactivé (« Le paiement sera disponible prochainement »), que l'étape 10 branchera sur `FakePaymentController`.
- **Annulation par le client** d'une commande `pending_payment` : `POST /compte/commandes/{id}/annuler` (`app_account_order_cancel`), protégée par `#[IsCsrfTokenValid('order-cancel', tokenKey: '_token')]` (le jeton `order-cancel` est ajouté à `stateless_token_ids`) et par `ORDER_CANCEL`. La logique passe par `App\Service\OrderCanceller::cancel(Order)` : `can()`, `apply('cancel')`, `flush`, et `OrderTransitionException` si la transition est impossible. L'étape 10 réutilise ce service pour « Simuler abandon ». **Défaut à confirmer.**
- Pas d'expiration automatique des commandes `pending_payment` (une commande console de nettoyage pourra venir plus tard).

### 8. Espace client

- `AccountOrderController` :
  - `GET /compte/commandes` (`app_account_orders`) : commandes du client, sauf celles en `cart`, triées par date décroissante. `OrderRepository::findPlacedByCustomer(User)`, paramètre `UuidType::NAME` ;
  - `GET /compte/commandes/{id}` (`app_account_order_show`, `requirements: ['id' => Requirement::UUID_V7]`) : détail lu **uniquement** depuis le snapshot (`productName`, `productImage`, `unitPriceInCents`, `quantity`, adresse). Le lien vers la fiche produit n'apparaît que si `item.product` n'est pas nul et que le produit est actif.
- Contrôle d'accès : la commande est chargée par `OrderRepository::findOneByIdAndCustomer(Uuid $id, User $customer)`. Si elle est introuvable ou appartient à un autre client, la réponse est un **404** (et non un 403), pour ne pas révéler qu'elle existe. `OrderVoter` (`ORDER_VIEW`) est vérifié en plus, par défense en profondeur. L'UUID mal formé est rejeté par la contrainte de route (404).
- La page `/compte` reçoit un lien « Mes commandes ».

### 9. Données de démo

- `OrderFactory` devient un service (injection de `#[Target('order_process')] WorkflowInterface`). Elle gagne `withShippingAddress(...)` (par défaut, une adresse Faker `fr_FR` avec le pays `FR`) et `withTransitions(list<string>)`. Dans `afterInstantiate`, avant la persistance, elle appelle `shipTo()` puis `apply()` pour chaque transition demandée. La commande est donc persistée une seule fois, dans son état final, **sans setter**.
- `AppStory` : plus aucune commande en `cart`. Le compte `client@instruments.test` reçoit au moins une commande `pending_payment`, une `paid`, une `shipped`, une `cancelled` et une `refunded`. Les autres clients reçoivent des états variés. Les commandes sont **datées dans le passé** (de quelques jours à 2 mois) grâce à `Clock::set(new MockClock(...))`, et l'horloge native est restaurée dans un bloc `finally`.
- Attention pour l'étape 10 : appliquer `pay` dans les fixtures déclenchera le subscriber `completed.pay` (stock et e-mail). Voir ci-dessous.

### 10. Frontière avec l'étape 10

Livré par l'étape 9 : le workflow complet (5 transitions), le marking store, la garde `checkout`, `OrderPlacer`, `OrderCanceller`, l'adresse, les pages client et les fixtures.

Laissé à l'étape 10 : `PaymentGatewayInterface` et son implémentation factice, `FakePaymentController`, l'application de `pay`, le subscriber `workflow.order_process.completed.pay` (stock et e-mail Mailpit) et le bouton de paiement. Recommandations pour l'étape 10 :

- décrémenter le stock de façon atomique (`UPDATE … SET stock = stock - :q WHERE id = :id AND stock >= :q`, ADR 0002), dans la même transaction que la transition `pay`. Ajouter éventuellement une garde `pay` qui vérifie la disponibilité, pour refuser le paiement plutôt que de survendre ;
- « Simuler échec » : aucune transition, message flash, retour à la page de paiement de la commande. Le panier a déjà été vidé, donc « retour au checkout » s'entend comme un retour au récapitulatif de la commande ;
- dans les fixtures, passer un contexte (`apply($order, 'pay', ['source' => 'fixtures'])`, lu par `getContext()`) pour que le subscriber n'envoie pas d'e-mail, ou l'accepter explicitement.

## Alternatives écartées

- **`MethodMarkingStore` avec `setStatus()` public**, même marqué `@internal` : il rouvrirait la porte à `$order->setStatus(...)`, interdit par CLAUDE.md §4.3.
- **Propriété `status` publique** (ou `public private(set)`) : `MethodMarkingStore` exige une écriture publique et la règle serait contournable de la même façon.
- **Marking store par réflexion sur la propriété privée** : il fonctionne, mais contourne les règles de l'entité. La closure liée appelle une méthode privée de l'entité, qui reste maîtresse de ses effets de bord (`placedAt`).
- **Expressions `guard:` avec `is_granted()`** : elles échouent sans jeton de sécurité (console, fixtures, tests) et mélangent autorisation et règle métier.
- **`cancel` depuis `paid`** : une commande payée doit être remboursée (`refund`) pour rester traçable.
- **Carnet d'adresses sur `User`** (entité `Address` en OneToMany) : une nouvelle entité, du CRUD et des écrans, pour un gain faible. Le pré-remplissage depuis la dernière commande suffit.
- **Adresse en entité séparée liée à `Order`** : une jointure de plus, et l'immutabilité reste à garantir. L'embeddable reste dans la table `order` et forme un snapshot naturel.
- **Adresse en JSON** : non typée, non validée par la base, difficile à filtrer.
- **Persister l'`Order` en `cart` à l'ouverture du checkout** (avant validation) : crée des commandes orphelines (ADR 0003).
- **Verrou pessimiste ou réservation de stock au checkout** : inutile tant que le stock ne bouge qu'au paiement. Une réservation exigerait une expiration.
- **Jeton d'idempotence dédié** : la session verrouillée et le vidage du panier suffisent pour la sandbox.
- **403 sur la commande d'un autre client** : révèle l'existence de la commande (IDOR par énumération). Le 404 est plus sûr, et l'UUIDv7 n'est de toute façon pas devinable.
- **Service nommé `OrderFactory`** : conflit avec `App\Factory\OrderFactory` (Foundry).

## Conséquences

- **Migration** : sur la table `` `order` ``, ajout de `placed_at`, `shipping_full_name`, `shipping_line1`, `shipping_line2`, `shipping_postal_code`, `shipping_city`, `shipping_country` (toutes nullables) et de l'index `idx_order_customer_created_at (customer_id, created_at)`. Le détail est dans `database-schema.md`.
- `Order` gagne `changeStatus()` (privée), `shipTo()`, `getShippingAddress()` et `getPlacedAt()`, et utilise `Clock\now()`.
- Nouveaux fichiers : `App\Workflow\OrderStatusMarkingStore`, `App\Workflow\OrderCheckoutGuard`, `App\Entity\Embeddable\ShippingAddress`, `App\Enum\ShippingCountry`, `App\Security\Voter\OrderVoter`, `App\Service\OrderPlacer`, `App\Service\OrderCanceller`, trois exceptions, deux DTO, deux types de formulaire et deux contrôleurs.
- `config/packages/workflow.yaml`, `security.yaml` (`^/commande`) et `csrf.yaml` (`order-cancel`) sont modifiés.
- Les commandes de démo couvrent tous les états. Le point ouvert de la mémoire sur les commandes en `cart` est clos.
- Vérification : `php bin/console workflow:dump order_process` et `php bin/console debug:config framework workflows`.

## Points ouverts (choix produit, défauts à confirmer)

- Pays de livraison : `FR`, `BE`, `LU`, `CH` par défaut.
- Annulation par le client d'une commande `pending_payment` : autorisée par défaut.
- Numéro de téléphone pour la livraison : non demandé par défaut.
- Remise en stock lors d'un `refund` : à décider à l'étape 11 (défaut proposé : aucune remise automatique).
- Expiration des commandes `pending_payment` abandonnées : aucune par défaut.
