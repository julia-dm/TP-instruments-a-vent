# GitHub Actions (CI = préproduction)

Fichier : `.github/workflows/ci.yml`. Déclencheurs : `push` et `pull_request`. Droits : `contents: read` uniquement. Un seul run actif par branche (`concurrency`, les anciens sont annulés). **Aucun déploiement** : il n'y a pas de VPS (voir [vps-preprod.md](vps-preprod.md)).

Toutes les actions sont épinglées par **SHA de commit**, la version figurant en commentaire (récupérée avec `git ls-remote` sur les dépôts d'origine) : `actions/checkout` v7.0.1, `shivammathur/setup-php` 2.40.0, `actions/cache` v6.1.0, `docker/setup-buildx-action` v4.4.1, `docker/build-push-action` v7.4.0. Gitleaks tourne par son image officielle `ghcr.io/gitleaks/gitleaks` v8.30.1, épinglée par empreinte (`sha256`). Dependabot propose les mises à jour (voir plus bas).

## Jobs

### `qualite` (lint, qualité, migrations, tests)
Service MariaDB 11.4 éphémère (healthcheck, identifiants jetables `root` / `ci-root`) et PHP 8.5 (`intl`, `pdo_mysql`, `gd`, `zip`, `opcache`). Étapes dans l'ordre :

1. `composer validate --strict`, puis `composer install` (cache Composer clé = `composer.lock`) ;
2. `composer audit` (échoue sur un avis de sécurité connu) ;
3. `lint:container`, `lint:twig templates/`, `lint:yaml config/` ;
4. base de test : en `APP_ENV=test`, `doctrine.yaml` ajoute le suffixe `_test` au nom de la base de `DATABASE_URL` : la base est donc `app_test` ; `doctrine:database:create --if-not-exists`, `doctrine:migrations:migrate -n`, `doctrine:schema:validate` ;
5. PHPStan niveau 8 : `cache:warmup` en `APP_ENV=dev` d'abord (PHPStan lit `var/cache/dev/App_KernelDevDebugContainer.xml`), puis `composer phpstan` ;
6. `composer cs-check` (PHP-CS-Fixer en dry-run) ;
7. `php bin/phpunit` en `APP_ENV=test`.

### `secrets`
Gitleaks sur tout l'historique git (`fetch-depth: 0`), valeurs masquées (`--redact`). Un échec signale un secret commité : le retirer **et** le révoquer (la suppression dans un commit suivant ne l'efface pas de l'historique).

### `image-prod`
Construit les cibles `prod` et `web` du `docker/php/Dockerfile` (Buildx, cache `gha`), puis :
- `php bin/console about` et `lint:container` avec un `APP_SECRET` aléatoire généré dans le job (masqué dans les journaux, jamais écrit dans l'image) ;
- vérifie que **sans** `APP_SECRET` une commande qui touche aux données est refusée (garde-fou `AppSecretGuardSubscriber`) ;
- vérifie que l'image ne contient ni Composer ni `.env.dev` / `.env.test`.

## Lire un échec

Onglet **Actions** > run > job en rouge > étape en rouge (les journaux de chaque étape se déplient). Reproduire en local :

| Étape en échec | Commande locale |
|----------------|-----------------|
| lint | `docker compose exec php php bin/console lint:container` (ou `lint:twig templates/`, `lint:yaml config/`) |
| migrations / schéma | `docker compose exec php php bin/console doctrine:migrations:migrate -n --env=test` puis `doctrine:schema:validate --env=test` |
| PHPStan | `docker compose exec php php bin/console cache:warmup && docker compose exec php composer phpstan` |
| cs-check | `docker compose exec php composer cs-fix` puis recommiter |
| tests | `docker compose exec php php bin/phpunit` |
| image-prod | `docker build -f docker/php/Dockerfile --target prod -t test-prod .` |

Un échec de `composer audit` demande une mise à jour de la dépendance (ou, après analyse, une exception documentée), pas un contournement de la CI. Si `importmap:install` ou le build de l'image échoue sur un téléchargement, relancer le job (réseau).

## Dependabot

`.github/dependabot.yml` : mises à jour **hebdomadaires** de `composer`, de `github-actions` (les SHA épinglés sont remis à jour avec leur commentaire de version) et des images de base du Dockerfile (`docker/php`). Chaque proposition est une pull request qui passe par la même CI. Les mises à jour majeures de Symfony (série 7.4 LTS) et de PHP restent des décisions à prendre à la main.

## Limites connues

- Cache Buildx `gha` : premier run lent (le build complet télécharge Composer et les paquets JS).
- La CI ne publie aucune image et ne se connecte à aucun serveur.
