# Étape 1 — Stack Docker de dev

- **Date** : 2026-12-01 23:21
- **Branche** : feature/02-docker

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, contrôles Docker de substitution, rédaction de la fiche, mise à jour de `PLAN.md` et de la mémoire |
| devops | sonnet | Création de `compose.yaml` et de `docker/` ; build et démarrage réussis sur Mac arm64 |
| verificateur | haiku | Non exécutable : `bin/console` absent, aucune commande lancée (règle de l'agent) |

**Échecs et reprises** : `verificateur` a refusé de lancer les contrôles Docker faute de squelette Symfony. La session principale les a exécutés elle-même :
- `docker compose config -q` : OK.
- `database` et `mailer` : healthy ; `nginx`, `php` et `phpmyadmin` : Up.
- Extensions `gd`, `intl`, `pdo_mysql`, `zip` et `Zend OPcache` présentes.
- `id` dans `php` : `uid=1000(app)`.
- `nginx -t` et `php-fpm -t` : OK.
- HTTP 200 sur 8080 et 8025 ; 404 sur 8000, attendu sans `public/index.php`.

## Fichier(s) modifié(s)

- `compose.yaml` — créé
- `docker/php/Dockerfile` — créé
- `docker/php/conf.d/zz-dev.ini` — créé
- `docker/nginx/default.conf` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Cinq services (projet Compose `ecommerce-sandbox`) :
  - `nginx:1.28-alpine` sur le port 8000 ;
  - `php` construit depuis `php:8.5-fpm`, avec Composer 2 ;
  - `mariadb:11.4` avec volume `database_data` et healthcheck, port 3306 lié à `127.0.0.1` ;
  - `phpmyadmin:5` sur le port 8080 ;
  - `axllent/mailpit` : interface sur 8025, SMTP sur 1025.
- Extensions PHP `intl`, `pdo_mysql`, `gd` (WebP, AVIF, freetype, jpeg) et `zip` ; OPcache est intégré à PHP 8.5. `gd` a été préféré à `imagick` : il est livré avec PHP et ne passe pas par PECL.
- php-fpm tourne sous l'utilisateur non-root `app`. Son UID et son GID se règlent par les variables `DOCKER_UID` / `DOCKER_GID` (1000 par défaut).
- Nginx sert `public/` via le front controller Symfony et sert `/uploads/products/` directement ; tout autre `.php` renvoie 404.
- Le conteneur `php` reçoit déjà ces variables :
  - `DATABASE_URL=mysql://app:app@database:3306/app?serverVersion=11.4.0-MariaDB&charset=utf8mb4`
  - `MAILER_DSN=smtp://mailer:1025`

## Raison

Étape 1 de `PLAN.md`. La stack doit fonctionner à l'identique sur Mac Apple Silicon (arm64) et sur PC Windows WSL2 (amd64). D'où ces choix :
- des images officielles multi-architecture, sans `platform:` forcé ;
- un UID/GID réglable pour les droits sur le bind mount sous Linux.

## Vérification

`verificateur` : **non exécutable** (pas de squelette Symfony, attendu avant l'étape 2). Les contrôles Docker, faits par la session principale, sont OK. Le PC WSL2 (amd64) n'a pas été testé.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire », « Décisions » (UID/GID, `gd`) et « Points ouverts » (test WSL).

## Message de commit proposé

```
feat: ajouter la stack Docker de dev (nginx, php 8.5-fpm, MariaDB 11.4, phpMyAdmin, Mailpit)

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>
```
