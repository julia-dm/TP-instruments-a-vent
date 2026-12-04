# Étape 9 — Commande et workflow `order_process`

- **Date** : 2026-12-04 12:03
- **Branche** : feature/09-fake-payment

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, recueil de 5 choix produit (2 avant conception, 3 après), contrôle de l'état des fichiers, rédaction de la fiche, mise à jour de la mémoire et de `PLAN.md` |
| architecte | opus | ADR 0004 (workflow à 5 transitions, marking store sans setter public, embeddable d'adresse, checkout transactionnel, espace client, fixtures par transitions, frontière avec l'étape 10), mise à jour de `database-schema.md`, ligne « Décisions » de MEMORY |
| dev-symfony | sonnet | Implémentation complète de l'ADR (workflow, marking store, garde, `OrderPlacer`, `OrderCanceller`, voter, checkout, espace commandes, fixtures) ; lints et `workflow:dump` OK |
| migrations | sonnet | Migration additive `Version20261204105052`, appliquée en dev et en test ; fixtures rechargées (15 commandes, 3 par état) ; 90 tests OK |
| testeur | sonnet | 138 tests (unitaires, intégration, fonctionnels) ; correction d'un défaut de `OrderFactory` (closure non évaluée par Foundry) |
| auditeur-securite | opus | Audit en lecture seule avec essais HTTP : 0 critique, 0 haute, 2 moyennes, 4 basses |
| dev-symfony | sonnet | Reprise après l'audit : M1 (`OrderTransitioner` avec verrou pessimiste), B1, B3, B4 |
| testeur | sonnet | Tests de non-régression des corrections (`OrderTransitionerTest`, `OrderItemsTest`, compléments de `ShippingAddressDataTest` et `CommandeTest`) |
| verificateur | haiku | PHPUnit OK deux fois (247 tests, 756 assertions), lints, schémas, migrations, workflow et contrôles statiques OK : verdict OK |

**Échecs et reprises** :
- Reprise de `dev-symfony` après l'audit (corrections de sécurité, pas un échec de vérification).
- `testeur` a corrigé `src/Factory/OrderFactory.php` : une adresse par défaut sous forme de closure provoquait un `TypeError`.
- L'audit a créé 2 commandes de test en base de dev, supprimées au rechargement des fixtures.
- Le dernier compte rendu de `testeur` n'a pas pu être remis, car sa tâche de fond était encore en cours. La session principale a vérifié directement les fichiers de test créés, puis s'est appuyée sur le verdict de `verificateur`.

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0004-commande-workflow.md` — créé
- `docs/architecture/database-schema.md` — modifié
- `migrations/Version20261204105052.php` — créé
- `config/packages/workflow.yaml` — modifié
- `config/packages/security.yaml` — modifié
- `config/packages/csrf.yaml` — modifié
- `config/packages/rate_limiter.yaml` — modifié
- `src/Enum/ShippingCountry.php` — créé
- `src/Entity/Embeddable/ShippingAddress.php` — créé
- `src/Entity/Order.php` — modifié
- `src/Workflow/OrderStatusMarkingStore.php` — créé
- `src/Workflow/OrderCheckoutGuard.php` — créé
- `src/Dto/Cart/CartSummary.php` — modifié
- `src/Dto/Checkout/ShippingAddressData.php` — créé
- `src/Dto/Checkout/CheckoutData.php` — créé
- `src/Form/ShippingAddressType.php` — créé
- `src/Form/CheckoutType.php` — créé
- `src/Exception/EmptyCartException.php` — créé
- `src/Exception/CartChangedException.php` — créé
- `src/Exception/OrderTransitionException.php` — créé
- `src/Service/OrderPlacer.php` — créé
- `src/Service/OrderCanceller.php` — créé
- `src/Service/OrderTransitioner.php` — créé
- `src/Repository/OrderRepository.php` — modifié
- `src/Security/Voter/OrderVoter.php` — créé
- `src/Controller/CheckoutController.php` — créé
- `src/Controller/AccountOrderController.php` — créé
- `src/Factory/OrderFactory.php` — modifié
- `src/Story/AppStory.php` — modifié
- `templates/checkout/index.html.twig` — créé
- `templates/checkout/too_many_requests.html.twig` — créé
- `templates/account/orders.html.twig` — créé
- `templates/account/order_show.html.twig` — créé
- `templates/account/index.html.twig` — modifié
- `templates/components/CartLiveComponent.html.twig` — modifié
- `tests/Unit/OrderStatusMarkingStoreTest.php` — créé
- `tests/Unit/OrderTest.php` — créé
- `tests/Unit/OrderItemsTest.php` — créé
- `tests/Unit/ShippingAddressDataTest.php` — créé
- `tests/Unit/CartSummaryFingerprintTest.php` — créé
- `tests/Integration/OrderWorkflowTest.php` — créé
- `tests/Integration/AdresseLivraisonFormulaireTest.php` — créé
- `tests/Integration/OrderVoterTest.php` — créé
- `tests/Integration/OrderPlacerTest.php` — créé
- `tests/Integration/OrderCancellerTest.php` — créé
- `tests/Integration/OrderTransitionerTest.php` — créé
- `tests/Integration/OrderRepositoryTest.php` — créé
- `tests/Integration/AppStoryTest.php` — créé
- `tests/Functional/CommandeTest.php` — créé
- `tests/Functional/EspaceCommandesTest.php` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- **Choix produit confirmés par l'utilisatrice :**
  - compte obligatoire pour commander ;
  - adresse de livraison copiée dans la commande, livraison gratuite, prix TTC sans ventilation ;
  - pays FR, BE, LU et CH ;
  - annulation par le client d'une commande `pending_payment` ;
  - pas de téléphone.
- **Workflow `order_process`** (`state_machine`, places issues de `OrderStatus::*`) :
  - transitions `checkout` (cart → pending_payment), `pay` (→ paid, étape 10), `ship` (paid → shipped), `cancel` (cart|pending_payment → cancelled) et `refund` (paid|shipped → refunded) ;
  - le statut n'est écrit que par `OrderStatusMarkingStore`, qui appelle la méthode privée `Order::changeStatus()` : aucun setter public ;
  - une garde `checkout` bloque une commande vide, à 0 € ou sans adresse.
- **Données :**
  - embeddable `ShippingAddress` (colonnes `shipping_*`) et `placedAt` ;
  - migration additive (7 colonnes nullables et un index).
- **Checkout `/commande` (ROLE_USER) :**
  - `OrderPlacer` revérifie le panier, compare son empreinte sha256 (prix compris) et travaille dans une transaction (snapshot des `OrderItem`, total recalculé côté serveur, transition `checkout`) ;
  - le panier n'est vidé qu'après le commit ;
  - le formulaire est pré-rempli avec la dernière adresse ;
  - un visiteur anonyme est renvoyé vers `/commande` après sa connexion, avec son panier conservé.
- **Espace client :**
  - `/compte/commandes` (liste) et `/compte/commandes/{id}` (détail lu depuis le snapshot) ;
  - la commande d'un autre client renvoie 404, et `OrderVoter` sert de défense en profondeur ;
  - annulation en POST, protégée par CSRF.
- **Corrections après audit :**
  - M1 : `OrderTransitioner::applyLocked()` (transaction, relecture avec `PESSIMISTIC_WRITE`, `can()`) pour les transitions hors checkout ;
  - B1 : caractères de contrôle et de direction refusés dans l'adresse ;
  - B3 : checkout limité à 10 POST par heure et par utilisateur (429) ;
  - B4 : `Order::getItems()` renvoie une `list` non modifiable.
- **Fixtures :** 15 commandes passées par le workflow (3 par état, aucune en `cart`), datées sur environ deux mois avec `MockClock`. Le client de démo a une commande dans chaque état.

## Raison

Étape 9 de `PLAN.md` : cycle de vie de la commande conforme à CLAUDE.md §4.1 et §4.3 (workflow obligatoire, snapshot, transaction). Elle prépare le paiement factice de l'étape 10 : l'encart « Paiement disponible prochainement » est en place, ainsi que `OrderTransitioner` pour `pay` et le contexte `source=fixtures` pour le futur subscriber.

## Vérification

Verdict de `verificateur` : **OK**.
- PHPUnit lancé deux fois : 247 tests, 756 assertions, 0 échec, 0 test incomplet.
- Lints conteneur, Twig (16 fichiers) et YAML (33 fichiers) OK.
- `doctrine:schema:validate` OK en dev et en test ; aucune migration en attente.
- `workflow:dump order_process` conforme (6 places, 5 transitions).
- Contrôles statiques : `changeStatus()` appelée uniquement par le marking store, aucun `setStatus`, aucun `float`, aucun `fetch()`, aucun `|raw`.
- Base de dev : 36 produits, 15 commandes.

À reprendre à l'étape 10 (audit) :
- décrémentation atomique du stock dans la transaction de `pay` (risque de survente, M2) ;
- `pay` à appliquer par `OrderTransitioner` ;
- test de concurrence entre `pay` et `cancel`.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » mis à jour, ligne « Décisions » de l'ADR 0004 ajoutée par `architecte`, choix produit et points ouverts mis à jour. `PLAN.md` : cases de l'étape 9 cochées.

## Message de commit proposé

```
feat: commande, workflow order_process, checkout et espace commandes client

ADR 0004, marking store sans setter public, OrderPlacer transactionnel avec
empreinte du panier, adresse de livraison (migration additive), annulation
client, fixtures par transitions ; durcissement après audit (verrou
pessimiste, caractères de contrôle, limitation du checkout, items en lecture
seule) ; 157 tests.
```
