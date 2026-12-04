# Étape 11 — Back-office EasyAdmin

- **Date** : 2026-12-04 13:57
- **Branche** : feature/11-easyadmin

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration ; 6 choix produit recueillis auprès de l'utilisatrice (remise en stock au refund, expiration en console, verrou optimiste, validation de l'ADR, interdiction de supprimer un produit présent dans une commande `pending_payment`, refus en cas de conflit de version) ; contrôle dans `vendor/` du chemin ajax d'EasyAdmin ; rechargement des fixtures ; rédaction de la fiche, mise à jour de la mémoire et de `PLAN.md` |
| architecte | opus | ADR 0006 et plan d'implémentation ; puis prise en compte des confirmations (point 8 modifié) |
| admin-crud | haiku | `CategoryCrudController` (suppression protégée si la catégorie contient des produits) |
| dev-symfony | sonnet | Phase A : verrou `#[ORM\Version]` + migration, `incrementStock`/`decrementStock` qui incrémentent `version`, `StockRestorer` + `OrderRefundedSubscriber`, `app:orders:expire`, services `Admin/` (transitions, mise à jour produit, garde-fous utilisateur), requêtes de repository |
| dev-symfony | sonnet | Phase B : Dashboard (3 compteurs), CRUD Product (Vich, verrou), User (hachage, garde-fous), Order (lecture seule, actions ship/cancel/refund en POST + CSRF de session), gabarits admin, lien « Administration » |
| testeur | sonnet | Tests de la phase A (54) et réparation de `OrderWorkflowTest` (refund sans `source=fixtures`) |
| testeur | sonnet | 64 tests fonctionnels du back-office |
| auditeur-securite | opus | Audit : 0 critique, 0 haute, 6 basses, 8 infos |
| dev-symfony | sonnet | Reprise : B1 (flash échappés via `AdminFlashTrait`), B2 (version attendue obligatoire, y compris en PATCH), B3 (`refresh` après refus), B4 (bornes prix et stock), B5 (dimensions d'image), B6 partiel (journal du CRUD User, dernier administrateur), I5 (expiration robuste) |
| testeur | sonnet | 20 tests complémentaires après l'audit |
| verificateur | haiku | PHPUnit OK (465 tests, 1344 assertions) ; lints conteneur, Twig et YAML, schéma et migrations OK ; `strict_types` présent partout : verdict OK |

**Échecs et reprises** :
- `OrderWorkflowTest` a cassé comme prévu (le refund exige maintenant une transaction) ; `testeur` l'a réparé.
- Reprise de `dev-symfony`, puis de `testeur`, après l'audit.
- Les essais manuels de la phase B avaient modifié les données de dev ; la session principale a rechargé les fixtures.

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0006-back-office-easyadmin.md` — créé
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié
- `migrations/Version20261204123903.php` — créé
- `src/Entity/Product.php` — modifié
- `src/Repository/OrderItemRepository.php` — modifié
- `src/Repository/OrderRepository.php` — modifié
- `src/Repository/ProductRepository.php` — modifié
- `src/Repository/UserRepository.php` — modifié
- `src/Workflow/OrderTransitionContext.php` — modifié
- `src/Command/ExpirePendingOrdersCommand.php` — créé
- `src/Controller/Admin/AdminFlashTrait.php` — créé
- `src/Controller/Admin/CategoryCrudController.php` — créé
- `src/Controller/Admin/DashboardController.php` — créé
- `src/Controller/Admin/OrderCrudController.php` — créé
- `src/Controller/Admin/ProductCrudController.php` — créé
- `src/Controller/Admin/UserCrudController.php` — créé
- `src/EventSubscriber/OrderRefundedSubscriber.php` — créé
- `src/Exception/AdminGuardException.php` — créé
- `src/Service/Admin/OrderAdminTransitions.php` — créé
- `src/Service/Admin/ProductAdminUpdater.php` — créé
- `src/Service/Admin/UserAdminGuard.php` — créé
- `src/Service/StockRestorer.php` — créé
- `templates/base.html.twig` — modifié
- `templates/admin/dashboard.html.twig` — créé
- `templates/admin/order/_items.html.twig` — créé
- `templates/admin/order/_shipping_address.html.twig` — créé
- `templates/admin/order/_workflow_action.html.twig` — créé
- `tests/Integration/AppStoryTest.php` — modifié
- `tests/Integration/OrderWorkflowTest.php` — modifié
- `tests/Integration/ExpirePendingOrdersCommandTest.php` — créé
- `tests/Integration/OrderItemRepositoryTest.php` — créé
- `tests/Integration/OrderRepositoryAdminTest.php` — créé
- `tests/Integration/ProductStockVersionTest.php` — créé
- `tests/Integration/StockRestorerTest.php` — créé
- `tests/Integration/Admin/OrderAdminTransitionsTest.php` — créé
- `tests/Integration/Admin/ProductAdminUpdaterTest.php` — créé
- `tests/Integration/Admin/UserAdminGuardTest.php` — créé
- `tests/Functional/Admin/AccesAdminTest.php` — créé
- `tests/Functional/Admin/CategoriesAdminTest.php` — créé
- `tests/Functional/Admin/CommandesAdminTest.php` — créé
- `tests/Functional/Admin/ProduitsAdminTest.php` — créé
- `tests/Functional/Admin/UtilisateursAdminTest.php` — créé
- `tests/Support/AdminTrait.php` — créé
- `tests/Unit/AdminFlashTraitTest.php` — créé

## Résumé des changements

- Back-office `/admin`, réservé à `ROLE_ADMIN` (règle `access_control` et `#[IsGranted]`), avec un tableau de bord à 3 compteurs : commandes à expédier, commandes en attente de paiement, produits en rupture.
- Produits :
  - le prix se saisit en euros et reste stocké en centimes entiers ;
  - l'image se téléverse via Vich (JPEG, PNG ou WebP, 5 Mo et 6000 px au maximum) ;
  - un verrou optimiste (`version`) refuse l'enregistrement si une vente a changé la fiche entre-temps ;
  - un produit présent dans une commande `pending_payment` ne peut pas être supprimé.
- Utilisateurs :
  - le mot de passe est haché ;
  - le seul rôle attribuable est `ROLE_ADMIN` ;
  - on ne peut ni se retirer ce rôle, ni supprimer son propre compte, ni retirer le dernier administrateur ;
  - un compte qui a des commandes ne peut pas être supprimé ;
  - les créations, modifications et suppressions sont journalisées.
- Commandes : consultation seule, avec les actions `ship`, `cancel` et `refund` (POST + jeton CSRF de session) qui passent par `OrderTransitioner`.
- Catégories : une catégorie qui contient des produits ne peut pas être supprimée.
- Un `refund` remet toujours les quantités en stock, dans la transaction de la transition.
- La commande `app:orders:expire --older-than=24 [--dry-run]` annule les commandes `pending_payment` trop anciennes.
- Durcissements après l'audit : messages flash échappés, version attendue obligatoire, bornes sur le prix et le stock.

## Raison

Étape 11 de `PLAN.md`. Elle règle aussi les points ouverts que les audits des étapes 7, 9 et 10 renvoyaient à cette étape : `IsGranted` sur le tableau de bord, hachage dans le CRUD User, CRUD `Order` en lecture seule, export CSV (abandonné), verrou du stock, remise en stock au refund, expiration des commandes.

## Vérification

`verificateur` : **OK**. PHPUnit 465 tests, 1344 assertions ; `lint:container`, `lint:twig`, `lint:yaml`, `doctrine:schema:validate` et `migrations:status` OK.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » ; « Décisions » (ligne de l’ADR 0006 écrite par `architecte`, complétée par la session principale avec le durcissement) ; « Points ouverts » (points réglés barrés, points reportés ajoutés).

## Message de commit proposé

```
feat: back-office EasyAdmin (produits, utilisateurs, commandes, catégories), verrou optimiste du stock, remise en stock au remboursement et expiration des commandes
```
