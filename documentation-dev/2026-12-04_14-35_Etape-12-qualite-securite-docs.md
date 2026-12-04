# Étape 12 — Qualité, sécurité et documentation

- **Date** : 2026-12-04 14:35
- **Branche** : feature/12-quality-docs

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration (3 agents en parallèle puis enchaînement) ; choix recueilli auprès de l'utilisatrice : PHPStan + PHP-CS-Fixer ; plafond de commande fixé à 4 000 000 000 centimes ; rédaction de la fiche, mise à jour de `PLAN.md` et de la mémoire |
| auditeur-securite | opus | Audit transverse : 0 critique, 0 haute, 2 moyennes (M1 comptes de démo publics, M2 `APP_SECRET` connu → route runtime Liip falsifiable), 7 basses (B1 à B7), 1 note (DNS rebinding sur phpMyAdmin/Mailpit en dev) ; `composer audit` sans vulnérabilité |
| testeur | sonnet | Aucun driver de couverture (pcov/xdebug) dans l'image : analyse des trous par lecture ; +20 tests de cas limites (465 → 485) ; signale l'erreur 500 au-delà d'`INT UNSIGNED` (= B2) |
| redacteur-docs | haiku | `docs/architecture/overview.md` créé ; `docker-setup.md`, `database-schema.md` et README mis à jour |
| dev-symfony | sonnet | Corrections de l'audit : B1 (page ≤ 10 000), B2 (`OrderTotalTooHighException`, plafond avant transaction), B3 (`turbo-cache-control` + `no-store`), M1 (`DEMO_ADMIN_PASSWORD`/`DEMO_CLIENT_PASSWORD` hors dev/test), M2 (seule la route `liip_imagine_filter`), B4 (16 Mpx), B5 (gabarit flash EasyAdmin échappé) ; +11 tests (496) |
| dev-symfony | sonnet | PHPStan niveau 8 (0 erreur, sans baseline, 3 exclusions ciblées) et PHP-CS-Fixer (@Symfony + risky + strict_types, 29 fichiers reformatés) ; typage du code et des tests, scripts Composer, section README |
| verificateur | haiku | PHPUnit OK (496 tests, 1427 assertions) ; lints conteneur, Twig, YAML OK ; PHPStan OK ; cs-check 0 fichier ; route runtime Liip absente ; `strict_types` partout : verdict OK |

**Échecs et reprises** : aucun. Le test dynamique des actions admin désactivées (POST de suppression) a été bloqué par le système de permissions pendant l'audit ; vérifié dans le code d'EasyAdmin.

## Fichier(s) modifié(s)

- `.env` — modifié
- `.gitignore` — modifié
- `PLAN.md` — modifié
- `README.md` — modifié
- `composer.json` — modifié
- `composer.lock` — modifié
- `config/routes/liip_imagine.yaml` — modifié
- `docs/architecture/database-schema.md` — modifié
- `docs/devops/docker-setup.md` — modifié
- `src/Controller/AccountOrderController.php` — modifié
- `src/Controller/Admin/AdminFlashTrait.php` — modifié
- `src/Controller/Admin/CategoryCrudController.php` — modifié
- `src/Controller/Admin/OrderCrudController.php` — modifié
- `src/Controller/Admin/ProductCrudController.php` — modifié
- `src/Controller/Admin/UserCrudController.php` — modifié
- `src/Controller/CatalogueController.php` — modifié
- `src/Controller/CheckoutController.php` — modifié
- `src/Controller/FakePaymentController.php` — modifié
- `src/Controller/PaymentController.php` — modifié
- `src/Controller/RegistrationController.php` — modifié
- `src/Controller/SecurityController.php` — modifié
- `src/Dto/CatalogueQuery.php` — modifié
- `src/Entity/Order.php` — modifié
- `src/Entity/Product.php` — modifié
- `src/Form/CheckoutType.php` — modifié
- `src/Form/RegistrationFormType.php` — modifié
- `src/Form/ShippingAddressType.php` — modifié
- `src/Payment/PaymentGatewayLocator.php` — modifié
- `src/Repository/OrderRepository.php` — modifié
- `src/Service/Admin/OrderAdminTransitions.php` — modifié
- `src/Service/OrderPlacer.php` — modifié
- `src/Story/AppStory.php` — modifié
- `src/Twig/PriceExtension.php` — modifié
- `src/Workflow/OrderStatusMarkingStore.php` — modifié
- `symfony.lock` — modifié
- `templates/base.html.twig` — modifié
- `tests/Functional/Admin/AccesAdminTest.php` — modifié
- `tests/Functional/Admin/CommandesAdminTest.php` — modifié
- `tests/Functional/Admin/ProduitsAdminTest.php` — modifié
- `tests/Functional/Admin/UtilisateursAdminTest.php` — modifié
- `tests/Functional/AuthentificationTest.php` — modifié
- `tests/Functional/CatalogueTest.php` — modifié
- `tests/Functional/CommandeTest.php` — modifié
- `tests/Functional/Components/PanierComposantsTest.php` — modifié
- `tests/Functional/EspaceCommandesTest.php` — modifié
- `tests/Functional/InscriptionTest.php` — modifié
- `tests/Functional/PaiementFactifTest.php` — modifié
- `tests/Functional/PanierTest.php` — modifié
- `tests/Functional/PasserelleInactiveTest.php` — modifié
- `tests/Functional/ProductRepositoryTest.php` — modifié
- `tests/Integration/Admin/ProductAdminUpdaterTest.php` — modifié
- `tests/Integration/Admin/UserAdminGuardTest.php` — modifié
- `tests/Integration/AdresseLivraisonFormulaireTest.php` — modifié
- `tests/Integration/OrderCancellerTest.php` — modifié
- `tests/Integration/OrderPlacerTest.php` — modifié
- `tests/Integration/OrderRepositoryTest.php` — modifié
- `tests/Integration/PaymentProcessorIntegrationTest.php` — modifié
- `tests/Integration/StockDecrementerTest.php` — modifié
- `tests/Integration/StockRestorerTest.php` — modifié
- `tests/Support/AdminTrait.php` — modifié
- `tests/Support/PaiementTrait.php` — modifié
- `tests/Unit/AdminFlashTraitTest.php` — modifié
- `tests/Unit/CartServiceTest.php` — modifié
- `tests/Unit/OrderItemsTest.php` — modifié
- `tests/Unit/OrderTest.php` — modifié
- `tests/Unit/PaymentProcessorTest.php` — modifié
- `tests/Unit/ShippingAddressDataTest.php` — modifié
- `.php-cs-fixer.dist.php` — créé
- `docs/architecture/overview.md` — créé
- `documentation-dev/2026-12-04_14-35_Etape-12-qualite-securite-docs.md` — créé
- `phpstan.dist.neon` — créé
- `src/Exception/OrderTotalTooHighException.php` — créé
- `templates/bundles/EasyAdminBundle/flash_messages.html.twig` — créé
- `tests/Functional/Components/PanierComposantsCasLimitesTest.php` — créé
- `tests/Functional/SecuriteDurcissementTest.php` — créé
- `tests/Integration/AppStoryMotsDePasseTest.php` — créé
- `tests/Integration/FlashAdminEchappeTest.php` — créé
- `tests/Integration/OrderPlacerCasLimitesTest.php` — créé
- `tests/Integration/StockEtPaiementCasLimitesTest.php` — créé
- `tests/object-manager.php` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-04_14-35_Etape-12-qualite-securite-docs.md` — créé

## Résumé des changements

- **Tests** : +31 tests au total (465 → 496) sur le panier, le passage de commande, le stock, le paiement factice et le durcissement. Couverture non mesurable faute de driver.
- **Sécurité** : pagination bornée (plus de 500), plafond de commande à 4 000 000 000 centimes avec message au client et panier conservé, pages sensibles non mises en cache (Turbo + `Cache-Control: no-store`), mots de passe de démo imposés par variable hors dev/test, route runtime Liip retirée, images limitées à 16 Mpx, flash EasyAdmin échappés par un gabarit surchargé (`addSafeFlash` ne pré-échappe plus).
- **Qualité** : PHPStan niveau 8 sans baseline, PHP-CS-Fixer appliqué, scripts `composer phpstan`, `composer cs-check`, `composer cs-fix`.
- **Documentation** : vue d'ensemble de l'architecture (diagramme Mermaid du workflow), doc Docker, schéma de base et README à jour.

## Raison

Étape 12 de `PLAN.md` : consolider la qualité, la sécurité et la documentation avant la CI et la préproduction (étape 13).

## Vérification

`verificateur` : **OK** (496 tests, 1427 assertions ; lints ; PHPStan niveau 8 ; cs-check).

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise, À faire, Décisions (outils qualité, durcissement), Points ouverts (reports à l'étape 13).

## Message de commit proposé

```
chore: étape 12 — tests des cas limites, durcissement issu de l'audit, PHPStan niveau 8 et PHP-CS-Fixer, documentation d'architecture

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>
```
