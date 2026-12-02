# Étape 4 — Modèle de données

- **Date** : 2026-12-02 11:37
- **Branche** : feature/04-datas-model

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | Orchestration, questions à l'utilisateur (classement par entité `Category`, bois uniquement), rédaction de la fiche et du point de reprise |
| architecte | opus | Conception du schéma (5 entités + 1 enum), `docs/architecture/database-schema.md`, ADR 0001 et 0002, décisions et points ouverts dans `MEMORY.md` |
| dev-symfony | sonnet | Entités, repositories, enum `OrderStatus`, désactivation de la suppression d'images Vich ; `lint:container`, `doctrine:mapping:info`, `schema:validate --skip-sync` OK |
| migrations | sonnet | `Version20261202103639` générée, relue (index, `ON DELETE`, `UNSIGNED`, `BINARY(16)`, défauts) et appliquée ; `down()` testé ; `schema:validate` OK |
| verificateur | haiku | Verdict OK (lints, `schema:validate`, `strict_types`, aucun `float`, aucun `setStatus(`) ; PHPUnit : aucun test exécuté |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `docs/architecture/database-schema.md` — créé
- `docs/architecture/decisions/0001-categorie-instruments-bois.md` — créé
- `docs/architecture/decisions/0002-conventions-modele-donnees.md` — créé
- `src/Enum/OrderStatus.php` — créé
- `src/Entity/Category.php` — créé
- `src/Entity/Product.php` — créé
- `src/Entity/User.php` — créé
- `src/Entity/Order.php` — créé
- `src/Entity/OrderItem.php` — créé
- `src/Repository/CategoryRepository.php` — créé
- `src/Repository/ProductRepository.php` — créé
- `src/Repository/UserRepository.php` — créé
- `src/Repository/OrderRepository.php` — créé
- `src/Repository/OrderItemRepository.php` — créé
- `config/packages/vich_uploader.yaml` — modifié
- `migrations/Version20261202103639.php` — créé
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Décisions de l'utilisateur : classement par entité `Category` (liste plate), sous-famille **bois** uniquement.
- `Category` (clé `int`, slug unique), `Product`, `User` et `Order` (UUIDv7 `BINARY(16)`), `OrderItem` (clé `int`, lecture seule, snapshot via `OrderItem::snapshot()`, `product_id` nullable `ON DELETE SET NULL`).
- Montants et stock en `INT UNSIGNED` (centimes TTC) ; `Order` sans `setStatus()` public, statut initial `cart`, total recalculé par l'entité.
- Enum `App\Enum\OrderStatus` (6 cas, `label()` en français).
- Vich : `delete_on_update` et `delete_on_remove` à `false` pour ne pas effacer les images des commandes passées.
- Migration initiale appliquée ; elle crée aussi `messenger_messages` (transport Messenger Doctrine de la recette `--webapp`).

## Raison

Étape 4 de `PLAN.md` : matérialiser le modèle de données selon `CLAUDE.md` §4.1 et §4.3 avant les fixtures (étape 5).

## Vérification

`verificateur` : **OK** (`lint:container`, `lint:twig`, `lint:yaml`, `doctrine:schema:validate`). PHPUnit : aucun test exécuté, le comportement du modèle n'est pas encore couvert (tests unitaires listés par `architecte`, à confier à `testeur`).

## Mémoire

`.claude/MEMORY.md` : « Décisions » et « Points ouverts » (par `architecte`), « Point de reprise » (session principale).

## Message de commit proposé

```
feat: modèle de données (Category, Product, User, Order, OrderItem, OrderStatus) et migration initiale
```
