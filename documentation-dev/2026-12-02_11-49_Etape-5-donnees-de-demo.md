# Étape 5 — Données de démo (Foundry)

- **Date** : 2026-12-02 11:49
- **Branche** : feature/05-data-demo

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, brief des agents, rédaction de la fiche et mise à jour de la mémoire |
| testeur | sonnet | Factories Foundry, story de démo, images de substitution, chargement des fixtures — terminé |
| verificateur | haiku | Lints, PHPUnit, `schema:validate`, rechargement des fixtures, comptes en base — OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `src/Factory/CategoryFactory.php` — créé
- `src/Factory/ProductFactory.php` — créé
- `src/Factory/UserFactory.php` — créé
- `src/Factory/OrderFactory.php` — créé
- `src/Factory/OrderItemFactory.php` — créé
- `src/Story/AppStory.php` — modifié
- `src/DataFixtures/AppFixtures.php` — modifié
- `bin/generer-images-demo.php` — créé
- `public/uploads/products/flute-traversiere.jpg` — créé
- `public/uploads/products/flute-a-bec.jpg` — créé
- `public/uploads/products/clarinette.jpg` — créé
- `public/uploads/products/hautbois.jpg` — créé
- `public/uploads/products/basson.jpg` — créé
- `public/uploads/products/saxophone.jpg` — créé
- `.gitignore` — modifié
- `PLAN.md` — modifié (cases des étapes 4 et 5 cochées, ajout a posteriori)

## Résumé des changements

- Factories Foundry pour les 5 entités, toutes via `instantiateWith()` : constructeurs et UUIDv7 respectés, `OrderItem` créé uniquement par `OrderItem::snapshot()`, aucun setter ajouté, aucun `float`.
- `AppStory` (`#[AsFixture(name: 'main')]`) : 6 catégories de l'ADR 0001, 36 produits (6 par catégorie, prix réalistes en centimes), 2 comptes connus, 5 clients aléatoires, 6 commandes (15 lignes snapshot, totaux cohérents).
- Cas de démo pour le back-office : une clarinette en la à stock 0, un hautbois (Fox 333) inactif.
- Comptes de démo : `admin@instruments.test` / `admin1234` (`ROLE_ADMIN`) ; `client@instruments.test` / `motdepasse` ; clients aléatoires en `@example.com` / `motdepasse`.
- 6 visuels de substitution 800×600 (un par catégorie) générés par GD (police intégrée, aucune police TrueType dans le conteneur) ; régénération : `docker compose exec php php bin/generer-images-demo.php`.
- `.gitignore` : 6 exceptions nominatives pour versionner les images de démo sans versionner les vrais uploads.

## Raison

- Étape 5 de `PLAN.md` : disposer d'un catalogue de démo réaliste (instruments à vent, bois) pour les étapes suivantes.
- `AppFixtures` conservé et réduit à `AppStory::load()` : sans classe `Fixture`, `doctrine:fixtures:load` ne trouve rien à charger ; la commande de `CLAUDE.md` reste valable et la story est l'unique source.
- Toutes les commandes sont à l'état `cart`, datées du jour : `Order` n'expose ni `setStatus()` ni setter de date ; les autres états viendront avec le workflow (étape 9).

## Vérification

Verdict de `verificateur` : **OK** — `lint:container`, `lint:twig`, `lint:yaml`, `doctrine:schema:validate`, `doctrine:fixtures:load -n` passent ; PHPUnit sans test (aucun test encore) ; `strict_types` et `php -l` OK sur les 8 fichiers PHP ; comptes en base 6/36/7/6/15 conformes ; images non ignorées par git.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « Points ouverts » (commandes de démo à enrichir à l'étape 9, locale Faker).

## Message de commit proposé

```
feat: données de démo (factories Foundry, story bois, images de substitution)
```
