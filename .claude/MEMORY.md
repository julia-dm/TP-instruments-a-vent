# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-02** — Branche `feature/03-bundles` (non commité). Étape 3 de `PLAN.md` terminée, `verificateur` OK. Paquets installés : Vich 3.0, Liip 2.19 (driver `gd`, filter sets `product_thumb` / `product_detail`), EasyAdmin 5.10, UX Twig/Live/Turbo 3.8, Workflow 7.4, fixtures + Foundry en dev. Les recettes contrib de Vich et Liip n'ont pas été appliquées : leur configuration est maintenue à la main (`config/packages/vich_uploader.yaml`, `liip_imagine.yaml`, `config/routes/liip_imagine.yaml`, `config/bundles.php`). `src/DataFixtures/AppFixtures.php` et `src/Story/AppStory.php` sont des exemples de recette, à remplacer à l'étape 5. Prochaine étape : étape 4 (modèle de données, `architecte` d'abord).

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

## Points ouverts

- Stack Docker validée sur le PC WSL2 amd64 le 2026-12-02 (5 services Up, `php` en `uid=1000(app)`). `DB_HOST_PORT` documenté dans le README (2026-12-02) ; à reprendre dans `docs/devops/docker-setup.md`.

- Sous-familles à couvrir (bois, cuivres, autres…) et éventuelle entité catégorie / type d'instrument : à trancher à l'étape 4 avec `architecte` — ne pas inventer.
