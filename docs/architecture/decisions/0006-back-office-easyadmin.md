# 0006 — Back-office EasyAdmin, verrou optimiste du stock, remboursement et expiration des commandes

- **Date :** 2026-12-04
- **Statut :** acceptée, confirmée par l'utilisatrice le 2026-12-04 (avec une modification : suppression d'un produit présent dans une commande `pending_payment` interdite, voir §3)
- **Étape :** 11 (back-office EasyAdmin), branche `feature/11-easyadmin`

## Contexte

PLAN.md §11 demande un tableau de bord EasyAdmin 5 réservé à `ROLE_ADMIN`, avec des CRUD `Product` (upload Vich), `User` et `Order` (lecture seule + transitions de workflow). Les ADR 0002, 0004 et 0005 et les audits des étapes 7, 9 et 10 ont laissé à cette étape :

- l'accès : `#[IsGranted('ROLE_ADMIN')]` sur le tableau de bord en plus de l'`access_control` `^/admin` (déjà présent) ;
- le hachage du mot de passe dans le CRUD `User` ;
- le CRUD `Order` en lecture seule, transitions par `OrderTransitioner` uniquement ; l'export CSV à neutraliser s'il existe ;
- la remise en stock au `refund` et l'expiration des commandes `pending_payment` ;
- le risque d'écrasement : un formulaire admin réécrit `stock` en valeur absolue et peut annuler une décrémentation concurrente faite à `pay`.

Choix tranchés par l'utilisatrice le 2026-12-04 :

1. **Remboursement** : remise en stock **toujours** (depuis `paid` comme depuis `shipped`), dans la même transaction que la transition, pour les lignes dont le produit existe encore, par un subscriber sur `completed.refund` et un `UPDATE` relatif atomique.
2. **Expiration** : commande console (`app:orders:expire`, option `--older-than`, 24 h par défaut) qui applique `cancel` par `OrderTransitioner` ; pas de cron pour l'instant.
3. **Stock modifié dans EasyAdmin** : verrou optimiste `#[ORM\Version]` sur `Product` (migration), et les `UPDATE` atomiques existants doivent incrémenter la version.

Vérifications faites dans `vendor/` (EasyAdmin **5.10.4**, Symfony 7.4, Doctrine ORM 3) :

- `Action::renderAsForm()` produit un `<form method="POST">` **vide**, sans jeton CSRF. Seules les actions natives (`delete`, `batchDelete`, bascule de `BooleanField`) vérifient un jeton. Une action personnalisée doit apporter son propre jeton.
- `Action::setTemplatePath()` permet de rendre une action par un gabarit propre (donc un vrai formulaire avec champ caché `_token`).
- Les jetons dont l'identifiant n'est pas dans `stateless_token_ids` sont confiés au gestionnaire de jetons **en session** (repli de `SameOriginCsrfTokenManager`) ; c'est ce qu'utilise EasyAdmin pour `ea-delete-…`.
- `MoneyField::setStoredAsCents(true)` règle `divisor: 100` sur `MoneyType` mais pas l'option `input`. Sans `input: 'integer'`, le formulaire renvoie un `float`.
- EasyAdmin 5 n'a pas de `VichImageField` : on passe par `TextField::new('imageFile')->setFormType(VichImageType::class)`.
- EasyAdmin n'a **pas d'export CSV** natif.
- `AbstractCrudController::updateEntity()` ne reçoit que l'entité. Le verrou optimiste de Doctrine ne protège que si la version **lue à l'affichage du formulaire** est comparée : à la soumission, EasyAdmin recharge l'entité, donc avec la version courante.
- `EntityManager::wrapInTransaction()` ferme l'EntityManager après une exception (déjà relevé dans l'ADR 0005).
- Les fixtures appliquent **toutes** leurs transitions avec `source = fixtures`.
- `AppStory` crée déjà `admin@instruments.test` / `admin1234` avec `ROLE_ADMIN`.

## Décision

### 1. Accès et tableau de bord

- `App\Controller\Admin\DashboardController` : `#[AdminDashboard(routePath: '/admin', routeName: 'admin')]` et `#[IsGranted('ROLE_ADMIN')]`. Chaque `*CrudController` porte aussi `#[IsGranted('ROLE_ADMIN')]` (défense en profondeur, si une route admin sortait un jour de `^/admin`). L'`access_control` `^/admin` reste en place.
- Page d'accueil : trois compteurs simples, chacun lien vers la liste filtrée correspondante — commandes **à expédier** (`paid`), commandes **en attente de paiement** (`pending_payment`), produits **en rupture** (`stock = 0`, actifs). Requêtes dans les repositories (`OrderRepository::countByStatus(OrderStatus)`, `ProductRepository::countOutOfStock()`), pas dans le contrôleur.
- Menu : Tableau de bord ; Catalogue (Catégories, Produits) ; Ventes (Commandes) ; Clients (Utilisateurs) ; lien « Retour au site » ; déconnexion par le menu utilisateur d'EasyAdmin (route `app_logout`, POST + CSRF déjà configurés).
- `templates/base.html.twig` : lien « Administration » dans l'en-tête si `is_granted('ROLE_ADMIN')`.
- Titre « Souffle & Anche — Administration », locale `fr`.
- **Actions groupées (`BATCH_DELETE`) désactivées** dans tous les CRUD : simplicité, et aucune suppression en masse d'un catalogue ou de comptes.
- **Pas d'export CSV** (EasyAdmin n'en fournit pas ; on n'en écrit pas). Le risque d'injection de formules disparaît. Si un export est un jour demandé, il devra préfixer d'une apostrophe toute cellule commençant par `=`, `+`, `-`, `@`, tabulation ou retour chariot (nouvel ADR).

### 2. CRUD `Category` (simple)

- Champs : `name`, `slug` (`SlugField` lié à `name`), `description`, `position`, et sur l'index le nombre de produits.
- Suppression affichée seulement si la catégorie n'a aucun produit (`displayIf`). La clé étrangère `RESTRICT` reste le garde-fou.

### 3. CRUD `Product`, upload et verrou optimiste

- Champs :
  - `name`, `category` (`AssociationField`, obligatoire), `description` (`TextareaField`) ;
  - `priceInCents` : `MoneyField::new('priceInCents')->setCurrency('EUR')->setStoredAsCents(true)->setFormTypeOption('input', 'integer')`. La valeur du modèle reste un `int` en centimes ; l'`input: integer` évite tout `float` côté modèle ;
  - `stock` (`IntegerField`, `min: 0`) ;
  - `isActive` (`BooleanField` avec `renderAsSwitch(false)` sur l'index : pas d'écriture AJAX hors formulaire) ;
  - image : sur l'index et le détail, `ImageField::new('imageFilename')->setBasePath('uploads/products')` ; dans les formulaires, `TextField::new('imageFile')->setFormType(VichImageType::class)` avec `allow_delete: false`, `download_uri: false`, `imagine_pattern: 'product_thumb'` ;
  - `id`, `createdAt`, `updatedAt` en lecture sur le détail seulement ;
  - `expectedVersion` (voir plus bas) en `HiddenField`, seulement à l'édition.
- **Contraintes d'upload** : celles de l'entité (`Assert\Image(maxSize: '5M', mimeTypes: jpeg, png, webp)`) suffisent ; pas de SVG. Nginx (`client_max_body_size 12M`) et PHP (`upload_max_filesize 10M`) sont au-dessus. Nom de fichier par `SmartUniqueNamer` : un remplacement d'image produit un nouveau nom, donc pas de miniature Liip périmée.
- **Remplacer ou retirer une image** ne supprime jamais l'ancien fichier (`delete_on_update: false`, ADR 0002) : l'historique des commandes y fait référence. `allow_delete: false` : pour « retirer » l'image, on en téléverse une autre (choix de simplicité, **à confirmer**).
- **Suppression d'un produit** (confirmé par l'utilisatrice le 2026-12-04) :
  - **interdite si le produit figure dans au moins une commande `pending_payment`** : cette commande ne pourrait plus être payée (ADR 0005). Nouvelle méthode `OrderItemRepository::existsInPendingPaymentOrder(Product $product): bool` (jointure `order_item` → `order`, statut `pending_payment`, paramètre produit typé `UuidType::NAME`, requête `SELECT 1 … LIMIT 1`) ;
  - le bouton `DELETE` est **masqué** dans ce cas (`displayIf`, sur l'index et le détail) ;
  - le serveur **refuse aussi** la suppression (POST forgé, ou commande passée entre l'affichage et le clic) : `ProductCrudController::deleteEntity()` vérifie la même méthode et, si elle renvoie vrai, n'appelle pas `remove()` et ajoute le message flash `danger` « Suppression impossible : ce produit figure dans une commande en attente de paiement. Désactivez-le plutôt (case « Actif ») pour le retirer du catalogue. » ;
  - dans les autres statuts (`paid`, `shipped`, `cancelled`, `refunded`, `cart`), la suppression reste autorisée : `order_item.product_id` passe à `NULL` (`ON DELETE SET NULL`), le snapshot reste lisible (ADR 0002) ;
  - message d'aide sur la page d'édition : « Préférez désactiver un produit plutôt que le supprimer. »
  - Course résiduelle acceptée : un checkout validé entre la vérification et le `DELETE` n'est pas bloqué (pas de verrou) ; la commande tombe alors dans le cas « produit supprimé » déjà géré à `pay` (ADR 0005).

**Verrou optimiste.**

- `Product` gagne `#[ORM\Version] #[ORM\Column(options: ['unsigned' => true, 'default' => 1])] private int $version = 1;` et `getVersion(): int` (aucun setter). Migration : `ALTER TABLE product ADD version INT UNSIGNED DEFAULT 1 NOT NULL`. Les lignes existantes prennent `1`.
- Doctrine ajoute alors `AND version = :lue` et `version = version + 1` à chaque `UPDATE` ORM du produit, et lève `OptimisticLockException` si aucune ligne n'est touchée.
- **Les `UPDATE` DBAL atomiques incrémentent aussi la version**, sinon une vente concurrente passerait inaperçue :
  - `ProductRepository::decrementStock()` : `UPDATE product SET stock = stock - :q, version = version + 1 WHERE id = :id AND stock >= :q` ;
  - nouveau `ProductRepository::incrementStock()` : `UPDATE product SET stock = stock + :q, version = version + 1 WHERE id = :id`.
- **Version attendue portée par le formulaire.** EasyAdmin recharge le produit à la soumission : sans précaution, la version comparée serait celle du POST, pas celle du GET, et le verrou ne protégerait que les quelques millisecondes avant le `flush`. On ajoute donc à `Product` une propriété **non mappée** `private ?int $expectedVersion = null`, avec `getExpectedVersion(): int` (renvoie `$expectedVersion ?? $version`) et `setExpectedVersion(?int)`. Le formulaire d'édition l'affiche en champ caché (valeur lue au GET) et la renvoie au POST.
- `App\Service\Admin\ProductAdminUpdater::update(Product $product): void` : si `expectedVersion` est renseignée, `EntityManager::lock($product, LockMode::OPTIMISTIC, $product->getExpectedVersion())` (lève `OptimisticLockException` si la version en base a changé depuis l'affichage), puis `flush()`. Le `flush` lui-même couvre la course résiduelle.
- `ProductCrudController::updateEntity()` délègue à ce service et intercepte `OptimisticLockException` : message flash `danger` « Modification non enregistrée : ce produit a été modifié entre-temps (une vente ou un remboursement a pu changer son stock). Rouvrez la fiche pour reprendre la modification à partir des valeurs à jour. » Aucune donnée n'est écrite. L'EntityManager peut être fermé si l'exception vient du `flush` : le contrôleur ne fait plus d'opération ORM et laisse EasyAdmin rediriger.
- Conséquence assumée : une vente pendant qu'un admin corrige une description provoque aussi un conflit. C'est rare, et le message invite à recharger.
- Création (`NEW`) : version 1, pas de contrôle.

### 4. CRUD `User`

- Champs : `email`, `roles`, `createdAt` (lecture), nombre de commandes sur l'index. Le hash du mot de passe n'est **jamais** affiché.
- **Rôles en liste fermée** : `ChoiceField::new('roles')->allowMultipleChoices()->renderExpanded()` avec le seul choix `'Administrateur' => 'ROLE_ADMIN'`. `ROLE_USER` est implicite (`getRoles()`), il n'est pas stocké (décision de l'étape 7).
- **Mot de passe** : champ `plainPassword` **non mappé** (`RepeatedType` de `PasswordType`, `mapped: false`), ajouté en surchargeant `createNewFormBuilder()` et `createEditFormBuilder()`. Obligatoire à la création (`NotBlank`, `Length(min: 8, max: 4096)`), facultatif à l'édition (`Length` seulement ; vide = inchangé). Un écouteur `FormEvents::POST_SUBMIT` (formulaire valide) appelle `UserPasswordHasherInterface::hashPassword()` puis `setPassword()`. Même politique que l'inscription (8 caractères minimum).
- **Garde-fous sur soi-même**, dans un service `App\Service\Admin\UserAdminGuard` appelé par `UserCrudController::updateEntity()` et `deleteEntity()` :
  - un administrateur **ne peut pas se retirer `ROLE_ADMIN`** : à l'édition de son propre compte, le champ `roles` est désactivé, et le service lève une exception (flash `danger`, rien n'est écrit) si la soumission retire le rôle quand même ;
  - un administrateur **ne peut pas supprimer son propre compte** : action `DELETE` masquée (`displayIf`) et refusée côté serveur ;
  - ces deux règles garantissent qu'il reste toujours au moins un administrateur.
- **Suppression d'un utilisateur** : seulement s'il n'a **aucune commande** (`displayIf` + `Order.customer` en `RESTRICT`). L'anonymisation RGPD reste hors périmètre.
- Un admin qui change **son propre** mot de passe est déconnecté à la requête suivante (`User::__serialize()` compare une empreinte du hash). Comportement normal, signalé par un texte d'aide.

### 5. CRUD `Order` en lecture seule et transitions de workflow

- Actions `NEW`, `EDIT`, `DELETE` et `BATCH_DELETE` **désactivées** ; `DETAIL` ajoutée sur l'index. Aucun champ éditable, aucun setter sollicité.
- Index : `reference`, e-mail du client, `status` (libellé `OrderStatus::label()` en badge), `totalInCents` (`MoneyField` en centimes, affichage), `placedAt`. Tri par défaut `placedAt` décroissant. Recherche sur `reference` et `customer.email`. Filtres : statut (`ChoiceFilter` sur les valeurs de l'enum), `placedAt`.
- Détail : référence, client, statut, dates (`placedAt`, `createdAt`, `updatedAt`), adresse de livraison (gabarit `admin/order/_shipping_address.html.twig`), lignes (`admin/order/_items.html.twig`) lues **uniquement dans le snapshot** : `productName`, miniature de `productImage` (filtre Liip `product_thumb`), `unitPriceInCents`, `quantity`, total de ligne, et la mention « produit supprimé » si `product` est nul. Total de la commande. Aucun lien d'édition vers `OrderItem` (pas de CRUD `OrderItem`).
- **Transitions proposées à l'admin : `ship`, `cancel`, `refund`.** `pay` et `checkout` sont **exclues** : `pay` appartient à la passerelle (`PaymentProcessor::confirm()`), un « marquer payé » manuel contournerait la passerelle et l'idempotence du paiement ; `checkout` appartient au parcours client.
- Service `App\Service\Admin\OrderAdminTransitions` :
  - `public const ALLOWED = ['ship', 'cancel', 'refund']` ;
  - `available(Order): list<string>` : les transitions de `ALLOWED` pour lesquelles `WorkflowInterface::can()` est vrai (sert à l'affichage) ;
  - `apply(Order, string $transition, User $admin): void` : refuse toute transition hors liste (`\InvalidArgumentException`), puis `OrderTransitioner::applyLocked($order, $transition, [source => admin, admin => e-mail])`. Les exceptions (`OrderTransitionException`, erreurs du subscriber de remboursement) remontent.
- `OrderCrudController` : trois actions (`ship` « Marquer expédiée », `cancel` « Annuler », `refund` « Rembourser »), **sur la page de détail uniquement**, chacune affichée si `can()` est vrai (`displayIf`), rendue par le gabarit `admin/order/_workflow_action.html.twig` : un vrai `<form method="post">` avec un champ caché `_token = csrf_token('admin-order-' ~ transition)` et une confirmation JavaScript native (`onsubmit="return confirm(...)"`). Les méthodes `ship()`, `cancel()`, `refund()` du contrôleur (`#[AdminRoute(..., options: ['methods' => ['POST']])]`) sont maigres : vérification `isCsrfTokenValid('admin-order-<transition>', _token)` (sinon flash `danger` et redirection), appel du service, flash `success` ou `danger`, puis redirection vers le détail. Après une exception, plus aucune opération ORM (EntityManager fermé).
- Jetons **en session** (pas dans `stateless_token_ids`) : l'admin a toujours une session, c'est le mode d'EasyAdmin pour ses propres jetons, et les tests fonctionnels lisent le jeton dans la page. Pas de jeton dans l'URL.
- **Pas de garde de workflow** ajoutée pour l'admin : le rôle est vérifié par `#[IsGranted('ROLE_ADMIN')]`, les invariants métier restent dans le workflow (ADR 0004).
- Constantes ajoutées à `App\Workflow\OrderTransitionContext` : `SOURCE_ADMIN = 'admin'`, `SOURCE_EXPIRATION = 'expiration'`, `ADMIN = 'admin'` (clé de l'e-mail de l'admin dans le contexte, journalisé par `audit_trail`).
- `ship` n'a aucun effet de bord (pas d'e-mail d'expédition à cette étape).

### 6. Remboursement : remise en stock

- `App\EventSubscriber\OrderRefundedSubscriber`, sur `workflow.order_process.completed.refund`, délègue à `App\Service\StockRestorer::restoreFor(Order)`. Il **ignore `source = fixtures`** (cohérent avec `OrderPaidSubscriber` : les fixtures n'ont jamais décrémenté le stock).
- `StockRestorer::restoreFor()` :
  1. exige une transaction active (`\LogicException` sinon), comme `StockDecrementer` ;
  2. ignore les lignes dont `product` est nul (produit supprimé), en le journalisant (`info`) ;
  3. regroupe les quantités par produit, **trie par identifiant binaire** (même ordre que `StockDecrementer`, pas d'interblocage) ;
  4. appelle `ProductRepository::incrementStock()` pour chacun. Une ligne non trouvée (produit supprimé entre la lecture et l'`UPDATE`) est ignorée, sans erreur.
- Remise en stock **toujours**, depuis `paid` comme depuis `shipped`, et même si le produit est désactivé (le stock remonte, le produit reste invisible). Une exception annule la transition et la remise en stock.
- Aucun e-mail de remboursement à cette étape.

### 7. Expiration des commandes `pending_payment`

- Commande `App\Command\ExpirePendingOrdersCommand` (`#[AsCommand('app:orders:expire', 'Annule les commandes en attente de paiement depuis trop longtemps')]`) :
  - option `--older-than=<heures>` (entier ≥ 1, **24** par défaut) et option `--dry-run` (liste sans annuler) ;
  - horloge injectée (`Psr\Clock\ClockInterface`) ; seuil = `now - older-than` heures ;
  - `OrderRepository::findExpiredPendingPaymentIds(\DateTimeImmutable $placedBefore): list<Uuid>` : statut `pending_payment` et `placedAt < seuil` (paramètres typés, `UuidType::NAME` en retour) ;
  - pour chaque identifiant : rechargement, `OrderTransitioner::applyLocked($order, 'cancel', [source => expiration])`. Une `OrderTransitionException` (commande payée ou annulée entre-temps) est comptée comme « ignorée » ; après **toute** exception, `ManagerRegistry::resetManager()` puis on continue avec l'EntityManager neuf. `em->clear()` après chaque commande ;
  - sortie : nombre d'annulées, d'ignorées, code `Command::SUCCESS` (ou `FAILURE` si une erreur inattendue s'est produite).
- Pas de remise en stock à l'annulation : le stock n'est décrémenté qu'à `pay`.
- Pas de cron ni de Scheduler pour l'instant. Lancement manuel : `docker compose exec php php bin/console app:orders:expire`. La planification sera décidée à l'étape 13.

### 8. Données de démo

- Le compte `admin@instruments.test` / `admin1234` existe déjà (`AppStory`). Aucun ajout. Un test vérifie qu'il porte `ROLE_ADMIN` et peut ouvrir `/admin`.

### 9. Hors périmètre

- **Messages Messenger en échec** (`failed`) : pas d'écran admin. On les traite en console (`messenger:failed:show`, `messenger:failed:retry`, `messenger:failed:remove`), à documenter dans `docs/devops/docker-setup.md`. La purge planifiée reste à l'étape 13.
- Pas d'historique des statuts, pas d'e-mails d'expédition ou de remboursement, pas d'anonymisation RGPD.

## Alternatives écartées

- **Action `pay` dans l'admin** : contournerait la passerelle et `PaymentProcessor` ; un paiement se confirme par la passerelle.
- **Actions de workflow en GET ou par `renderAsForm()` seul** : GET modifiant l'état ; `renderAsForm()` ne porte aucun jeton CSRF.
- **Jeton CSRF dans l'URL** (paramètre de requête de l'action) : fuite possible dans les journaux et l'historique ; inutile puisqu'un gabarit d'action permet un champ caché.
- **Jetons stateless pour l'admin** : fonctionneraient, mais imposent de simuler `Origin`/cookie dans les tests ; l'admin a toujours une session.
- **Ajustement relatif du stock dans l'admin** (champ « ajouter / retirer N » au lieu du stock absolu) : protège le stock mais pas les autres champs, et l'utilisatrice a choisi le verrou optimiste.
- **Verrou pessimiste à l'ouverture du formulaire** : un verrou de base ne survit pas entre deux requêtes HTTP.
- **Version attendue lue dans la requête brute** (`$request->request->all('Product')`) : couplé au nom du formulaire EasyAdmin et non typé ; la propriété transitoire est explicite et testable.
- **`MoneyField` sans `input: integer`** ou `IntegerField` en centimes : le premier renvoie un `float` au modèle, le second est peu ergonomique pour l'admin.
- **Bloquer la suppression de tout produit déjà vendu** : contredit le choix `ON DELETE SET NULL` de l'ADR 0002. Seul le cas `pending_payment` est bloqué, parce qu'il rendrait une commande impayable.
- **Autoriser la suppression même avec une commande `pending_payment`** (proposition initiale) : écartée par l'utilisatrice le 2026-12-04.
- **Export CSV neutralisé** : du code et des tests pour un besoin non exprimé.
- **Cron ou Symfony Scheduler pour l'expiration** : décision de l'utilisatrice ; à revoir à l'étape 13.
- **Remise en stock à l'expiration** : rien n'a été décrémenté avant `pay`.

## Conséquences

- **Migration** : colonne `product.version INT UNSIGNED NOT NULL DEFAULT 1`. `database-schema.md` à mettre à jour (`Product.version`, verrou optimiste, `UPDATE` atomiques qui l'incrémentent).
- Nouveaux fichiers : `App\Controller\Admin\{DashboardController, CategoryCrudController, ProductCrudController, UserCrudController, OrderCrudController}`, `App\Service\Admin\{ProductAdminUpdater, UserAdminGuard, OrderAdminTransitions}`, `App\Service\StockRestorer`, `App\EventSubscriber\OrderRefundedSubscriber`, `App\Command\ExpirePendingOrdersCommand`, gabarits `templates/admin/dashboard.html.twig`, `templates/admin/order/{_items, _shipping_address, _workflow_action}.html.twig`, éventuellement une exception `App\Exception\AdminGuardException`.
- Fichiers modifiés : `Product` (version, `expectedVersion`), `ProductRepository` (`decrementStock` + version, `incrementStock`, `countOutOfStock`), `OrderRepository` (`countByStatus`, `findExpiredPendingPaymentIds`), `OrderItemRepository` (`existsInPendingPaymentOrder`), `OrderTransitionContext`, `templates/base.html.twig`.
- Toute nouvelle écriture DBAL sur `product` devra incrémenter `version`. À vérifier en revue.
- Une vente ou un remboursement pendant l'édition d'un produit fait échouer l'enregistrement admin, avec un message explicite.

## Confirmation (2026-12-04)

Confirmé par l'utilisatrice le 2026-12-04 : exclusion de `pay`/`checkout`, pas d'export CSV ni de suppression groupée, jetons CSRF en session dans un gabarit d'action, actions sur le détail uniquement, propriété non mappée `expectedVersion`, conflit de version même si seule la description change, `allow_delete: false`, suppression d'utilisateur limitée aux comptes sans commande (et déconnexion après changement de son propre mot de passe), remise en stock au `refund` des produits désactivés et lignes supprimées ignorées, `--older-than` en heures et `--dry-run`, 3 compteurs et aucun e-mail client pour `ship`/`cancel`/`refund`/expiration, messages `failed` en console.

Modifié par l'utilisatrice : la suppression d'un produit présent dans une commande `pending_payment` est **interdite** (§3).
