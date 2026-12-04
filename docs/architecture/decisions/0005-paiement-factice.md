# 0005 — Paiement factice, passerelle extensible, stock et e-mail de confirmation

- **Date :** 2026-12-04
- **Statut :** acceptée (les choix produit marqués « à confirmer » restent ouverts)
- **Étape :** 10 (paiement factice), branche `featurre/10-fake-payment`

## Contexte

CLAUDE.md §4.3 et §4.4 imposent :

- une interface `PaymentGatewayInterface` qui permette de passer plus tard à Stripe Test Mode (composant `Webhook`) **sans modifier les contrôleurs** ;
- un `FakePaymentController` qui affiche une fausse passerelle bancaire avec 3 boutons : *Simuler succès* (transition `pay`), *Simuler échec / fonds insuffisants* (« retour au checkout avec message flash »), *Simuler abandon* (vers `cancelled`) ;
- la décrémentation du stock et l'e-mail de confirmation (visible dans Mailpit) déclenchés par un `EventSubscriber` sur `workflow.order_process.completed.pay`.

L'ADR 0004 a livré le workflow complet, `OrderTransitioner::applyLocked()` (transaction, `refresh(PESSIMISTIC_WRITE)`, `can()`, `apply()`), `OrderCanceller` et `OrderVoter`. Les fixtures appliquent déjà `pay` avec le contexte `['source' => 'fixtures']`. L'audit de l'étape 9 demande : décrémentation atomique du stock dans la transaction de `pay`, test de concurrence `pay`/`cancel`, subscriber qui ignore `source=fixtures`, échappement des champs d'adresse dans l'e-mail.

Vérifications faites dans `vendor/` et la configuration (Symfony 7.4, Doctrine ORM 3) :

- `Workflow::apply()` appelle `setMarking()` **puis** déclenche les événements `entered`, `completed` et `announce` de façon synchrone. Le subscriber `completed.pay` s'exécute donc **dans** la closure de `applyLocked()`, c'est-à-dire dans la transaction. Une exception levée dans le subscriber annule toute la transaction.
- Les événements de garde (`GuardEvent`) sont construits **sans le contexte** de `apply()`. Une garde ne peut donc pas savoir si l'appel vient des fixtures.
- `EntityManager::wrapInTransaction()` **ferme l'EntityManager** en cas d'exception (puis rollback). Après un échec, on ne fait plus aucune opération ORM dans la même requête, on se contente de rediriger. L'objet `Order` en mémoire peut porter le statut `paid` alors que la base est restée en `pending_payment`.
- Messenger : `SendEmailMessage` est routé vers le transport `async`, `MESSENGER_TRANSPORT_DSN=doctrine://default?auto_setup=0`. La table `messenger_messages` existe (migration `Version20261202103639`). **Aucun worker** ne tourne dans `compose.yaml` : aujourd'hui, un e-mail reste en file et n'arrive jamais dans Mailpit.
- `MessageListener` (mailer) ne rend pas le `TemplatedEmail` dans la requête quand il est mis en file : le message sérialisé garde `html` et `text` à `null`, avec le contexte Twig (scalaires) et les noms de gabarits. Le rendu a lieu dans le **worker** (`BodyRenderer`), à la consommation.
- `MAILER_DSN` est défini comme vraie variable d'environnement dans le service `php` de `compose.yaml` : elle prime sur `.env.test`.
- `symfony/webhook` et `symfony/remote-event` ne sont pas installés.

## Décision

### 1. Passerelle de paiement

Espace de noms `App\Payment` :

```php
interface PaymentGatewayInterface
{
    /** Identifiant court : 'fake', plus tard 'stripe'. */
    public function getName(): string;

    /** Prépare le paiement de la commande et renvoie l'URL vers laquelle rediriger le client. */
    public function start(Order $order): PaymentRedirect;
}

final readonly class PaymentRedirect { public function __construct(public string $url) {} }
```

- L'interface ne couvre que le **démarrage** du paiement, seule partie commune à toutes les passerelles. La **confirmation** est propre à chaque passerelle : formulaire interne pour la passerelle factice, webhook signé pour Stripe. Les deux aboutissent au même service, indépendant de la passerelle : `App\Payment\PaymentProcessor`.
- `App\Payment\PaymentProcessor` :
  - `start(Order): PaymentRedirect` vérifie la disponibilité du stock (lecture sans verrou, pour l'affichage) et lève `InsufficientStockException` si elle manque, puis délègue à la passerelle active. On ne renvoie pas le client vers une banque pour une commande qu'on ne pourra pas servir ;
  - `confirm(Order, string $gateway, string $transactionId): PaymentOutcome` applique `pay` par `OrderTransitioner::applyLocked($order, 'pay', ['source' => 'payment', 'gateway' => …, 'transaction_id' => …])` ;
  - `abandon(Order): PaymentOutcome` délègue à `OrderCanceller::cancel()` ;
  - `fail(Order): void` ne change rien en base et journalise l'échec.
- Enum `App\Payment\PaymentOutcome` : `Paid`, `AlreadyPaid`, `OutOfStock`, `NotPayable`, `Cancelled`. `confirm()` convertit les exceptions en résultat : `InsufficientStockException` donne `OutOfStock`. Une `OrderTransitionException` donne `AlreadyPaid` si la commande relue est `paid` (idempotence), et `NotPayable` sinon.
- Implémentation factice : `App\Payment\Fake\FakePaymentGateway`. `start()` renvoie l'URL de `app_fake_payment_show`. Elle expose aussi `isActive(): bool` (la passerelle configurée vaut `fake`) et `newTransactionId(): string` (`'FAKE-'.Uuid::v7()`), utilisés seulement par `FakePaymentController`.
- Sélection par configuration : variable `PAYMENT_GATEWAY=fake` dans `.env`. L'interface porte `#[AutoconfigureTag('app.payment_gateway')]`, chaque implémentation `#[AsTaggedItem('fake')]`. `config/services.yaml` déclare l'alias de l'interface par une fabrique : `App\Payment\PaymentGatewayLocator::get('%env(PAYMENT_GATEWAY)%')`, qui utilise `#[AutowireLocator('app.payment_gateway')]`. Une valeur inconnue lève une `\LogicException` explicite.
- `FakePaymentController` répond **404** quand `FakePaymentGateway::isActive()` est faux : les boutons de simulation n'existent pas si une vraie passerelle est configurée.

**Branchement futur de Stripe (non implémenté) :** `StripePaymentGateway` (`#[AsTaggedItem('stripe')]`) crée une Checkout Session (montant `totalInCents`, devise EUR, `client_reference_id` = UUID de la commande, `success_url` = détail de la commande) et renvoie son URL. La confirmation passe par `symfony/webhook` + `symfony/remote-event` : un `RequestParser` vérifie la signature Stripe, puis un consommateur `#[AsRemoteEventConsumer('stripe')]` appelle `PaymentProcessor::confirm()`. Les rejeux de webhook sont absorbés par `AlreadyPaid`. Aucun contrôleur existant n'est modifié : il suffit de changer `PAYMENT_GATEWAY`. Il faudra alors persister la référence de transaction (colonne dédiée, migration et ADR à part) et réinitialiser l'EntityManager après un échec dans le worker (`ManagerRegistry::resetManager()`).

**Pas de changement de schéma à cette étape.** Pas d'entité `Payment` ni de colonne de transaction sur `Order` : l'identifiant factice ne sert qu'au contexte du workflow (journal `audit_trail`), au message flash et aux logs. L'idempotence vient de la machine à états (`pay` n'est possible que depuis `pending_payment`), pas d'un identifiant stocké.

### 2. Routes, pages et sécurité

| Route | Nom | Rôle |
|---|---|---|
| `POST /compte/commandes/{id}/payer` | `app_account_order_pay` | `PaymentController::start` (indépendant de la passerelle) : CSRF `order-pay`, `ORDER_PAY`, `PaymentProcessor::start()`, puis redirection vers l'URL renvoyée |
| `GET /paiement-factice/{id}` | `app_fake_payment_show` | page de la fausse passerelle |
| `POST /paiement-factice/{id}/succes` | `app_fake_payment_success` | simuler le succès |
| `POST /paiement-factice/{id}/echec` | `app_fake_payment_failure` | simuler l'échec (fonds insuffisants) |
| `POST /paiement-factice/{id}/abandon` | `app_fake_payment_abandon` | simuler l'abandon |

- `{id}` est contraint par `Requirement::UUID_V7`. La commande est chargée par `OrderRepository::findOneByIdAndCustomer()`. Si elle est introuvable ou appartient à un autre client : **404**.
- `access_control` : ajout de `^/paiement-factice` → `ROLE_USER` (en plus de `#[IsGranted('ROLE_USER')]` sur les contrôleurs).
- Nouvel attribut de voter `OrderVoter::PAY = 'ORDER_PAY'` : propriétaire, statut `pending_payment` **et** `can($order, 'pay')`. Si une action est demandée alors que `ORDER_PAY` est refusé (commande déjà payée ou annulée, double clic), on ne renvoie pas un 403 mais un message flash `info` ou `warning` et une redirection vers le détail. La propriété a déjà été vérifiée par le 404.
- CSRF : les 3 boutons de la passerelle sont des formulaires POST avec le jeton `fake-payment` ; le bouton « Payer » utilise `order-pay`. Les deux identifiants sont ajoutés à `stateless_token_ids` (`config/packages/csrf.yaml`) et vérifiés par `#[IsCsrfTokenValid(..., tokenKey: '_token')]`, comme `order-cancel`.
- **Pas de signature HMAC ni de jeton à usage unique** entre la page de la passerelle et le retour. En mode factice, la passerelle *est* l'application, et le seul acteur qui peut cliquer sur « Succès » est le propriétaire authentifié, qui en a de toute façon le droit. Un jeton supplémentaire n'apporterait aucune protection réelle. La protection réside dans l'authentification, le 404 hors propriétaire, le CSRF, `ORDER_PAY` et le verrou du workflow. C'est assumé et documenté : **en mode `fake`, tout client peut « payer » ses propres commandes sans payer**, ce qui est le but d'une sandbox. Avec Stripe, l'authenticité viendra de la signature du webhook, pas d'un jeton maison.
- Page de la passerelle (`templates/payment/fake_gateway.html.twig`) : visuellement distincte du site (bandeau « Passerelle de paiement simulée », couleurs neutres) et porteuse d'une mention permanente « Environnement de démonstration — aucun paiement réel, aucune donnée bancaire n'est demandée ». Elle affiche la référence, le montant (filtre `price`) et le marchand, mais **aucun champ de carte**. Si le stock manque déjà à l'affichage, un avertissement est affiché et le bouton « Succès » reste actif : le contrôle qui fait foi se fait à `pay`.
- `templates/account/order_show.html.twig` : l'encart « Paiement disponible prochainement » est remplacé, si `is_granted('ORDER_PAY', order)`, par un formulaire POST « Payer {{ total|price }} » vers `app_account_order_pay`. Après un échec, ce même bouton sert à « Réessayer le paiement ».

### 3. Les trois scénarios

| Bouton | Effet | Redirection et message |
|---|---|---|
| Succès | `PaymentProcessor::confirm($order, 'fake', FakePaymentGateway::newTransactionId())` | Détail de la commande. `Paid` : flash `success` « Paiement accepté (simulation). La commande CMD-… est payée, un e-mail de confirmation vous a été envoyé. » `AlreadyPaid` : flash `info`. `OutOfStock` : flash `error` qui liste les produits. `NotPayable` : flash `warning`. |
| Échec | `PaymentProcessor::fail($order)` : **aucune transition** | Détail de la commande, flash `error` « Paiement refusé (simulation) : fonds insuffisants. Votre commande reste en attente de paiement, vous pouvez réessayer. » |
| Abandon | `PaymentProcessor::abandon($order)` → `OrderCanceller::cancel()` → transition `cancel` | Détail de la commande, flash `info` « Paiement abandonné : la commande CMD-… a été annulée. » |

**« Retour au checkout » (CLAUDE.md §4.4)** : le panier a été vidé après le commit du checkout (ADR 0003 et 0004), et la page `/commande` renverrait vers un panier vide. On interprète donc le « checkout » comme le **récapitulatif de la commande** (`app_account_order_show`), qui reste en `pending_payment` avec son bouton « Payer ». Le client peut réessayer sans ressaisir son panier, et aucune commande en double n'est créée.

**Concurrence** : `pay` et `cancel` (deux onglets, double clic) passent tous deux par `applyLocked()`. La seconde requête attend le verrou de la ligne `order`, relit le statut validé par la première, et `can()` échoue. Le verrou pessimiste suffit, et un test le couvre.

### 4. Stock : décrémentation atomique

- Subscriber unique `App\EventSubscriber\OrderPaidSubscriber` (`EventSubscriberInterface`), qui écoute `workflow.order_process.completed.pay` avec deux méthodes : `decrementStock` (priorité 10) puis `sendConfirmationEmail` (priorité -10). Le stock est traité en premier, ce qui évite de rendre un e-mail pour rien.
- Les deux méthodes **ne font rien si `$event->getContext()['source'] === 'fixtures'`**. Constantes partagées dans `App\Workflow\OrderTransitionContext` (`SOURCE`, `SOURCE_FIXTURES`, `SOURCE_PAYMENT`), utilisées aussi par `OrderFactory`.
- Logique déléguée à `App\Service\StockDecrementer::decrementFor(Order)` :
  1. exige une transaction active (`Connection::isTransactionActive()`, sinon `\LogicException`). Cela garantit que `pay` n'est appliquée que par `applyLocked()` ;
  2. une ligne dont le produit a été supprimé (`product` nul) rend le paiement impossible : `InsufficientStockException` (« produit retiré de la vente ») — **à confirmer** ;
  3. regroupe les quantités par produit et **trie par identifiant binaire croissant**. Tous les paiements verrouillent les lignes `product` dans le même ordre (et toujours après la ligne `order`), ce qui évite les interblocages ;
  4. pour chaque produit, `ProductRepository::decrementStock(Uuid $id, int $quantity): bool` exécute en DBAL `UPDATE product SET stock = stock - :q WHERE id = :id AND stock >= :q` (paramètre `UuidType::NAME`) et renvoie `rowCount === 1` ;
  5. au premier échec, lève `InsufficientStockException` (avec les noms des produits, pris dans le snapshot). La transaction est annulée : statut, stocks déjà décrémentés et e-mail en file sont tous annulés.
- **Pas de garde de workflow sur le stock** : une garde ne reçoit pas le contexte et bloquerait les fixtures, dont certains produits ont un stock de 0. Elle s'exécuterait aussi à chaque `can()` (voter, templates), avec une requête par affichage, et ne remplacerait pas l'`UPDATE` conditionnel, seul contrôle sûr en cas de concurrence. La vérification préalable de `PaymentProcessor::start()` améliore le parcours, mais seul l'`UPDATE` fait foi.
- `isActive` n'est **pas** revérifié à `pay` : le client s'est engagé au checkout sur un produit actif, et seul le stock compte — **à confirmer**.
- Les entités `Product` chargées en mémoire ne sont pas rafraîchies après l'`UPDATE` DBAL. Le flush ne réécrit pas `stock`, car Doctrine n'envoie que les champs modifiés. La réponse est une redirection.

**Stock insuffisant au moment de payer — défaut à confirmer :** la commande **reste en `pending_payment`**, rien n'est décrémenté, aucun e-mail ne part et un message d'erreur nomme les produits manquants. Le client peut annuler sa commande ou attendre un réassort. Pas d'annulation automatique : elle serait irréversible pour un manque peut-être temporaire. Avec Stripe, ce cas se traitera par un remboursement (étape ultérieure).

### 5. E-mail de confirmation

- `OrderPaidSubscriber::sendConfirmationEmail` délègue à `App\Mailer\OrderConfirmationMailer::send(Order)`, qui construit un `TemplatedEmail` :
  - destinataire : l'e-mail du client ; objet « Confirmation de votre commande CMD-… » ;
  - `htmlTemplate('emails/order_confirmation.html.twig')` et `textTemplate('emails/order_confirmation.txt.twig')` ;
  - **contexte composé uniquement de scalaires et de tableaux** (référence, date `placedAt` formatée, lignes snapshot `productName`/`quantity`/`unitPriceInCents`/`lineTotalInCents`, `totalInCents`, champs d'adresse, prénom et nom du client), jamais d'entité : le contexte est sérialisé avec le message Messenger ;
  - **le rendu Twig s'exécute dans le worker, pas dans la requête** : une erreur de gabarit n'est visible que dans le worker (retries, puis transport `failed`), jamais pendant le paiement, qui n'est pas bloqué. Conséquence : après toute modification d'un gabarit d'e-mail, redémarrer le worker (`docker compose restart worker`). On ne force pas le rendu dans la requête, pour ne pas alourdir la transaction de `pay` ;
  - le gabarit HTML repose sur l'échappement automatique de Twig : **aucun filtre `|raw`**, en particulier sur l'adresse et les noms de produits. Les montants passent par le filtre `price`. Images : aucune en V1 (pas d'URL absolue fiable en CLI).
- Expéditeur : en-tête `From` global dans `config/packages/mailer.yaml` (`framework.mailer.headers.From: '%env(MAILER_FROM)%'`), avec `MAILER_FROM="Souffle & Anche <commandes@souffle-anche.test>"` dans `.env`.
- **Envoi après commit grâce à une boîte d'envoi transactionnelle (outbox)** : le mailer envoie `SendEmailMessage` sur le bus, routé vers `async` = `doctrine://default`. L'`INSERT` dans `messenger_messages` passe par la **même connexion et la même transaction** que `pay`. Si la transaction est annulée (stock insuffisant, erreur au flush), le message disparaît avec elle. Il n'est consommé qu'après le commit. Aucun code spécifique n'est nécessaire.
- Il faut un worker en développement : **nouveau service `worker` dans `compose.yaml`** (même image que `php`, `command: php bin/console messenger:consume async --time-limit=3600 --memory-limit=128M -vv`, `restart: unless-stopped`, dépendant de `database` et `mailer`). À défaut, la commande manuelle est `docker compose exec php php bin/console messenger:consume async -vv`. Les deux sont à documenter.
- En test : `when@test: framework.mailer.dsn: 'null://null'` dans `mailer.yaml` (la variable `MAILER_DSN` de `compose.yaml` prime sur `.env.test`). Le transport Messenger reste `doctrine` (base `app_test`), afin que les tests vérifient vraiment le rollback de la file.

### 6. Fixtures

- `OrderFactory` continue d'appliquer `pay` avec `['source' => 'fixtures']` (désormais par la constante). Le subscriber l'ignore : **le stock déclaré dans `AppStory` reste inchangé et aucun e-mail n'est mis en file** au chargement. C'est le comportement voulu pour une démo : le catalogue affiche les stocks prévus et Mailpit ne reçoit que les e-mails des paiements réellement simulés.
- Corollaire pour les tests : une commande créée par `OrderFactory` avec `pay` n'a ni décrémenté le stock ni envoyé d'e-mail. Les tests du subscriber partent d'une commande `['checkout']` et passent par `PaymentProcessor` ou `OrderTransitioner`.

## Alternatives écartées

- **Interface large (`start` + `confirm` + `handleWebhook`)** : la confirmation diffère trop d'une passerelle à l'autre (formulaire interne ou webhook signé). La mettre dans l'interface forcerait des méthodes vides ou un contrôleur commun qui connaîtrait les passerelles.
- **Entité `Payment` ou colonne `payment_reference` dès maintenant** : migration et code sans usage en mode factice. Elles viendront avec Stripe, quand une référence externe devra être conservée.
- **Alias statique de l'interface dans `services.yaml`** : changer de passerelle exigerait de modifier du code. La variable `PAYMENT_GATEWAY` suffit.
- **Jeton HMAC ou à usage unique entre la passerelle factice et le retour** : il imiterait un flux réel sans rien protéger (voir §2). Le vrai mécanisme sera la signature du webhook Stripe.
- **Garde `pay` sur le stock** : écartée (§4).
- **Décrémentation par l'ORM (`setStock($stock - $q)`)** : perte de mise à jour en concurrence, sauf à verrouiller chaque produit. L'`UPDATE` conditionnel est atomique et n'exige pas de lecture préalable.
- **Annulation automatique si le stock manque** : irréversible, alors que le manque peut être temporaire (à confirmer, §4).
- **Retour à `/commande` après un échec** : le panier est vide. Le recréer depuis la commande créerait une seconde commande.
- **E-mail synchrone dans le subscriber** (transport `sync`) : il partirait avant le commit, donc même si la transaction est ensuite annulée.
- **E-mail sur `kernel.terminate` ou `postFlush`** : il faudrait mémoriser les commandes à notifier, gérer les commits partiels, et cela ne marcherait pas hors HTTP (worker Stripe). Cela contournerait aussi l'exigence de CLAUDE.md d'envoyer depuis le subscriber `completed.pay`.
- **Transport `in-memory://` en test** : il n'est pas transactionnel et masquerait le comportement de rollback de la file.

## Compléments (audit et tests, 2026-12-04)

- `PAYMENT_GATEWAY` est **vide dans `.env`** (valeur chargée en prod) et vaut `fake` dans `.env.dev` et `.env.test` : une valeur vide ou inconnue n'ouvre jamais la fausse banque. `PaymentGatewayLocator` lève `PaymentGatewayUnavailableException` (sous-classe de `LogicException`).
- Les contrôleurs de paiement reçoivent `PaymentProcessor` par `#[AutowireServiceClosure]` : la passerelle active n'est résolue qu'à l'usage. `/paiement-factice/...` répond 404 si la passerelle active n'est pas `fake` (y compris vide ou inconnue) ; `POST .../payer` affiche « Le paiement est momentanément indisponible. » et redirige, sans 500.
- L'alias de `PaymentGatewayInterface` est défini avec `autoconfigure: false` : il ne se retrouve pas dans le locator par le tag `app.payment_gateway`.
- `PaymentProcessor::confirm()` retente **une fois** après une `RetryableException` (interblocage, délai de verrou), après `ManagerRegistry::resetManager()` et rechargement de la commande ; en cas de nouvel échec, résultat `PaymentOutcome::Retry` (« Le paiement n'a pas pu aboutir, veuillez réessayer. »).
- Reporté : garde-fou de production par variable dédiée (étape 13).

## Conséquences

- **Aucune migration.** Pas de modification de `database-schema.md`. La table `messenger_messages` existante sert désormais de file d'envoi transactionnelle.
- Nouveaux fichiers : `App\Payment\{PaymentGatewayInterface, PaymentRedirect, PaymentGatewayLocator, PaymentProcessor, PaymentOutcome}`, `App\Payment\Fake\FakePaymentGateway`, `App\Controller\{PaymentController, FakePaymentController}`, `App\EventSubscriber\OrderPaidSubscriber`, `App\Service\StockDecrementer`, `App\Mailer\OrderConfirmationMailer`, `App\Exception\InsufficientStockException`, `App\Workflow\OrderTransitionContext`, les gabarits `payment/fake_gateway.html.twig` et `emails/order_confirmation.{html,txt}.twig`.
- Fichiers modifiés : `OrderVoter` (`ORDER_PAY`), `ProductRepository` (`decrementStock`, lecture des stocks), `OrderFactory` (constante de contexte), `order_show.html.twig`, `csrf.yaml`, `security.yaml`, `mailer.yaml`, `services.yaml`, `.env` (`PAYMENT_GATEWAY`, `MAILER_FROM`), `compose.yaml` (service `worker`, agent `devops`).
- Après un échec de `pay` (stock), l'EntityManager est fermé pour le reste de la requête : les contrôleurs ne font que rediriger. Les tests qui enchaînent doivent réinitialiser le gestionnaire.
- En mode `fake`, payer ne coûte rien : c'est assumé et affiché sur la page de la passerelle.

## Points ouverts (choix produit, défauts à confirmer)

- Stock insuffisant au paiement : la commande reste `pending_payment` avec un message, sans annulation automatique.
- Ligne dont le produit a été supprimé : paiement refusé.
- Produit désactivé après le checkout : paiement accepté si le stock suffit.
- Interprétation de « retour au checkout » comme retour au récapitulatif de la commande (écart de formulation avec CLAUDE.md §4.4, à valider et éventuellement à reformuler dans CLAUDE.md).
- Adresse d'expéditeur de démo `commandes@souffle-anche.test`.
