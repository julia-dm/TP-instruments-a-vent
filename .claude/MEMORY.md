# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-02** — Branche `feature/05-data-demo` (non commité). Étape 5 de `PLAN.md` terminée, `verificateur` OK : factories Foundry (`src/Factory/`), `AppStory` (6 catégories, 36 produits, 7 utilisateurs, 6 commandes), `AppFixtures` réduit à `AppStory::load()` (nécessaire pour `doctrine:fixtures:load`), 6 images de substitution dans `public/uploads/products/` (script `bin/generer-images-demo.php`). Comptes de démo : `admin@instruments.test` / `admin1234`, `client@instruments.test` / `motdepasse`. Aucun test PHPUnit encore : tests unitaires des entités (plan d'`architecte`) à confier à `testeur`. Prochaine étape : étape 6 (catalogue public).

## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops` (2026-12-01)
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony` (2026-12-02)
- [x] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry) — agent `dev-symfony` (2026-12-02)
- [ ] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- Fixtures de démo : `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (2026-11-26).
- Poste de dev : PHP 8.4 minimum, Composer et Symfony CLI aussi installés dans WSL pour l'outillage local ; le projet s'exécute toujours dans Docker (commandes via `docker compose exec php`, pas de `symfony serve`) (2026-11-27).
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).
- Famille d'instruments : **les instruments à vent** — catalogue, fixtures et textes de démo porteront uniquement sur cette famille (2026-12-01).
- Public cible : **passionnés de musique, musiciens professionnels et amateurs curieux** (2026-12-01).
- Langue étrangère de la future traduction : **anglais** (le français reste la langue principale) (2026-12-01).

- Docker multi-poste (Mac arm64 + PC WSL2 amd64) : images officielles multi-architecture, sans `platform:` forcé. php-fpm tourne sous l'utilisateur non-root `app`, dont l'UID/GID se règle par `DOCKER_UID`/`DOCKER_GID` (1000 par défaut). Sous WSL, faire `export DOCKER_UID=$(id -u) DOCKER_GID=$(id -g)` puis reconstruire `php`. Choix de `gd` plutôt qu'`imagick` pour Liip (2026-12-01).

- Port hôte de MariaDB paramétrable par `DB_HOST_PORT` (3306 par défaut). Sur le PC WSL2, les ports 3306 (MySQL Windows) et 3307 sont pris : lancer `DB_HOST_PORT=33307 docker compose ...`. Le port interne `database:3306` ne change pas (2026-12-02).
- `strict_types` : exception acceptée pour `config/bundles.php` et `config/reference.php`, que Flex et Symfony réécrivent (2026-12-02).
- Classement : entité `Category` (liste plate, clé `int`, slug unique, gérable dans EasyAdmin), en ManyToOne obligatoire depuis `Product`. Sous-famille couverte : **les bois uniquement**. 6 types proposés : flûtes traversières, flûtes à bec, clarinettes, hautbois, bassons, saxophones (ADR 0001, 2026-12-02).
- Modèle de données (ADR 0002, 2026-12-02) : UUIDv7 affecté dans le constructeur (`BINARY(16)` sur MariaDB, paramètres typés `UuidType::NAME`). Clés `int` pour `Category` et `OrderItem`. Montants `INT UNSIGNED` en centimes, prix TTC. `OrderItem` en lecture seule, créé par `OrderItem::snapshot()`, avec `product_id` nullable `ON DELETE SET NULL`. Suppression des images Vich désactivée pour préserver l'historique. `Order` sans `setStatus()` public (marking store dédié à l'étape 9). Schéma : `docs/architecture/database-schema.md`.

- Faker en locale `fr_FR` pour les données de démo (`config/packages/zenstruck_foundry.yaml`) (2026-12-02).

## Points ouverts

- Stack Docker validée sur le PC WSL2 amd64 le 2026-12-02 (5 services Up, `php` en `uid=1000(app)`). `DB_HOST_PORT` documenté dans le README (2026-12-02) ; à reprendre dans `docs/devops/docker-setup.md`.

- ~~Sous-familles à couvrir et éventuelle entité catégorie~~ : tranché le 2026-12-02 (bois uniquement, entité `Category`, ADR 0001).
- Achat sans compte (invité) : non retenu par défaut (`Order.customer` obligatoire). Si l'utilisateur le veut, il faudra rendre `customer` nullable et copier l'email dans la commande : choix produit à confirmer avant l'étape 9.
- Frais de port, TVA détaillée, adresse de livraison : non modélisés (prix TTC, `Order.totalInCents` seul). Choix produit à faire avant l'étape 9.
- Commandes de démo toutes à l'état `cart` et datées du jour (pas de setter de statut ni de date) : ajouter des commandes `paid`/`shipped`/`cancelled` via le workflow à l'étape 9.
- Base de test `app_test` : l'utilisateur MariaDB `app` n'a des droits que sur `app`. Il faut un `GRANT` (script d'init dans `docker/`, agent `devops`) avant les tests d'intégration Doctrine.
