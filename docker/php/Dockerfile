# syntax=docker/dockerfile:1
# Images PHP 8.5-fpm du projet. Aucun Node.js (AssetMapper). Images officielles multi-architecture :
# fonctionne en arm64 (Mac Apple Silicon) et amd64 (PC/WSL2).
#
# Cibles (`docker build --target <cible>`) :
#   dev   : image de DÉVELOPPEMENT (Composer, git, réglages de dev). Le code est monté en bind mount par
#           compose.yaml, rien n'est copié dans l'image. C'est la cible de compose.yaml.
#   prod  : image de PRÉPRODUCTION/PRODUCTION : code et vendor (sans dev) embarqués, assets compilés, cache
#           chauffé, pas de Composer, code en lecture seule pour `app`. C'est la cible de compose.preprod.yaml.
#   seed  : image JETABLE de la préproduction de démo : code + dépendances de dev (fixtures, Foundry),
#           pour `doctrine:fixtures:load`. Ne jamais la déployer comme service permanent.
#   web   : nginx (sans PHP) qui embarque public/ et les assets compilés de l'étape `build`.
#   web-dokploy : `web` + hôte/HSTS paramétrables par variables (deploy/dokploy/compose.yaml).
# Cibles intermédiaires : base, builder-base, vendor-prod, build.

FROM composer:2 AS composer

# ---------------------------------------------------------------------------------------------------------
# base : PHP-FPM + extensions + utilisateur non-root (commun à toutes les cibles)
# ---------------------------------------------------------------------------------------------------------
FROM php:8.5-fpm AS base

# UID/GID de l'utilisateur non-root du conteneur. Doivent correspondre à ceux de l'utilisateur hôte
# sous Linux/WSL2 (`id -u` / `id -g`) pour que les fichiers créés par Composer/Symfony restent
# modifiables depuis l'hôte (cible dev). Sous macOS (Docker Desktop), 1000 convient.
ARG UID=1000
ARG GID=1000

# Bibliothèques système + extensions PHP.
# gd (et non imagick) : suffisant pour LiipImagine (miniatures JPEG/PNG/WebP/AVIF), livré avec PHP
# donc sans PECL (souvent en retard sur une nouvelle version de PHP) et identique sur les deux architectures.
# opcache est intégré à PHP 8.5 (aucune installation nécessaire).
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libicu-dev libzip-dev libpng-dev libjpeg-dev libwebp-dev libavif-dev libfreetype-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp --with-avif \
    && docker-php-ext-install -j"$(nproc)" intl pdo_mysql gd zip \
    && rm -rf /var/lib/apt/lists/*

# Utilisateur non-root (-o : tolère un UID/GID déjà existant dans l'image)
RUN groupadd -o -g "${GID}" app \
    && useradd -o -m -u "${UID}" -g "${GID}" -s /bin/bash app \
    && mkdir -p /var/www/html \
    && chown app:app /var/www/html

# Le pool officiel force « user = www-data » : inutile (et source d'avertissements) hors root
RUN sed -i -E 's/^(user|group) = /;\1 = /' /usr/local/etc/php-fpm.d/www.conf

WORKDIR /var/www/html
EXPOSE 9000
CMD ["php-fpm"]

# ---------------------------------------------------------------------------------------------------------
# dev : comportement inchangé (Composer, git, unzip, zz-dev.ini ; code en bind mount)
# ---------------------------------------------------------------------------------------------------------
FROM base AS dev

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer /usr/bin/composer /usr/bin/composer

RUN mkdir -p /home/app/.cache/composer && chown -R app:app /home/app

# Configuration PHP de dev
COPY docker/php/conf.d/ /usr/local/etc/php/conf.d/

ENV COMPOSER_HOME=/home/app/.composer \
    COMPOSER_CACHE_DIR=/home/app/.cache/composer

USER app

# ---------------------------------------------------------------------------------------------------------
# builder-base : Composer + manifestes (root, éphémère : n'arrive jamais dans l'image finale)
# ---------------------------------------------------------------------------------------------------------
FROM base AS builder-base

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer /usr/bin/composer /usr/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_NO_INTERACTION=1 \
    COMPOSER_CACHE_DIR=/tmp/composer-cache

COPY composer.json composer.lock symfony.lock ./

# ---------------------------------------------------------------------------------------------------------
# vendor-prod : dépendances de production seulement (couche mise en cache tant que composer.lock ne change pas)
# ---------------------------------------------------------------------------------------------------------
FROM builder-base AS vendor-prod
RUN --mount=type=cache,target=/tmp/composer-cache \
    composer install --no-dev --no-scripts --no-autoloader --prefer-dist

# ---------------------------------------------------------------------------------------------------------
# build : application complète, autoload optimisé, variables figées, assets compilés, cache chauffé
# ---------------------------------------------------------------------------------------------------------
FROM vendor-prod AS build

COPY . .

# Garde-fou : `composer dump-env prod` fige le `.env` du contexte dans `.env.local.php`, donc dans l'image. Ce `.env`
# doit être celui, versionné et sans secret, de Symfony. Un orchestrateur (Dokploy : onglet Environment) qui écrit
# SON `.env` à la racine du dépôt l'écraserait : on refuse alors de construire plutôt que de figer des secrets.
RUN set -eu; \
    if ! grep -q '^DATABASE_URL=' .env || ! grep -Eq '^APP_SECRET=("")?$' .env; then \
        echo "ERREUR : le .env du contexte de build n'est pas le .env versionné de Symfony (DATABASE_URL absent ou APP_SECRET non vide)." >&2; \
        echo "Un fichier .env écrit par l'orchestrateur a probablement écrasé celui du dépôt : placer le compose dans un sous-dossier (deploy/dokploy/)." >&2; \
        exit 1; \
    fi

# Les fichiers d'environnement de dev/test (secrets publics de dev) n'ont rien à faire dans l'image.
RUN rm -rf .env.dev .env.test docker \
    && mkdir -p var public/uploads/products public/media/cache \
    && composer dump-autoload --no-dev --classmap-authoritative \
    # Fige .env en .env.local.php (valeurs par défaut non secrètes : APP_SECRET et mots de passe de démo sont
    # VIDES dans .env) ; les variables d'environnement réelles du conteneur restent prioritaires.
    && composer dump-env prod \
    && php bin/console importmap:install --env=prod \
    && php bin/console assets:install public --env=prod --no-interaction

# asset-map:compile et cache:warmup sont exemptés par AppSecretGuardSubscriber : aucun secret au build.
RUN APP_ENV=prod APP_DEBUG=0 php bin/console asset-map:compile --no-interaction \
    && APP_ENV=prod APP_DEBUG=0 php bin/console cache:warmup --no-interaction

# ---------------------------------------------------------------------------------------------------------
# prod : image d'exécution. Pas de Composer, git ni unzip ; code root:root (lecture seule pour `app`) ;
# seuls var/, public/uploads/products/ et public/media/cache/ appartiennent à `app`.
# ---------------------------------------------------------------------------------------------------------
FROM base AS prod

ENV APP_ENV=prod \
    APP_DEBUG=0

RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php/prod/zz-prod.ini /usr/local/etc/php/conf.d/zz-prod.ini
COPY docker/php/prod/zz-prod-pool.conf /usr/local/etc/php-fpm.d/zz-prod-pool.conf

COPY --from=build /var/www/html /var/www/html
RUN chown -R app:app /var/www/html/var /var/www/html/public/uploads/products /var/www/html/public/media/cache \
    && chown root:root /var/www/html \
    && chmod 755 /var/www/html

USER app

# ---------------------------------------------------------------------------------------------------------
# seed : code + dépendances de dev, pour charger les données de démo (APP_ENV=dev, lancé à la main)
# ---------------------------------------------------------------------------------------------------------
FROM builder-base AS seed

RUN --mount=type=cache,target=/tmp/composer-cache \
    composer install --no-scripts --no-autoloader --prefer-dist
COPY . .
RUN mkdir -p var public/media/cache public/uploads/products \
    && composer dump-autoload \
    && chown -R app:app var public/uploads/products public/media/cache \
    && rm -f /usr/bin/composer

ENV APP_ENV=dev \
    APP_DEBUG=0
COPY docker/php/prod/zz-prod.ini /usr/local/etc/php/conf.d/zz-prod.ini
USER app

# ---------------------------------------------------------------------------------------------------------
# web : nginx sans privilèges (port 8080), sans PHP. Embarque public/ (assets compilés, bundles, photos de démo)
# ---------------------------------------------------------------------------------------------------------
FROM nginxinc/nginx-unprivileged:1.28-alpine AS web

COPY docker/nginx/preprod.conf /etc/nginx/conf.d/default.conf
COPY docker/nginx/security-headers.conf /etc/nginx/snippets/security-headers.conf
COPY --from=build /var/www/html/public /var/www/html/public

# Les dossiers montés en volumes partagés avec php (uploads, miniatures) doivent avoir le MÊME propriétaire que dans
# l'image `prod` (UID/GID de `app`), quel que soit le conteneur qui initialise le volume en premier.
ARG UID=1000
ARG GID=1000
USER root
RUN mkdir -p /var/www/html/public/uploads/products /var/www/html/public/media/cache \
    && chown "${UID}:${GID}" /var/www/html/public/uploads/products /var/www/html/public/media/cache
USER 101

# ---------------------------------------------------------------------------------------------------------
# web-dokploy : `web` + hôte et HSTS paramétrables (déploiement Dokploy, deploy/dokploy/compose.yaml).
# Le script d'entrée de l'image nginx officielle rend /etc/nginx/templates/*.template (envsubst, seules les
# variables d'environnement DÉFINIES sont substituées : $uri, $host... restent intacts) vers /etc/nginx/conf.d/.
# deploy/dokploy/compose.yaml monte un tmpfs sur conf.d (système de fichiers en lecture seule). La conf de `web` reste
# la source unique : le gabarit en est dérivé par sed, aucune duplication.
#   NGINX_SERVER_NAME : nom d'hôte servi (tout autre Host reçoit 444) ; PHP_FPM_HOST : hôte de php-fpm ;
#   HSTS_MAX_AGE : durée HSTS en secondes (en-tête posé ici, Traefik n'en pose pas).
# ---------------------------------------------------------------------------------------------------------
FROM web AS web-dokploy

USER root
COPY docker/nginx/dokploy-hsts.conf.template /etc/nginx/templates/00-hsts.conf.template
RUN sed -e 's/server_name souffle-anche\.localhost;/server_name ${NGINX_SERVER_NAME};/' \
        -e 's/fastcgi_pass php:9000;/fastcgi_pass ${PHP_FPM_HOST}:9000;/' \
        /etc/nginx/conf.d/default.conf > /etc/nginx/templates/10-site.conf.template \
    && grep -q 'NGINX_SERVER_NAME' /etc/nginx/templates/10-site.conf.template \
    && grep -q 'PHP_FPM_HOST' /etc/nginx/templates/10-site.conf.template \
    && rm /etc/nginx/conf.d/default.conf \
    && echo 'add_header Strict-Transport-Security $hsts_value always;' >> /etc/nginx/snippets/security-headers.conf
ENV NGINX_SERVER_NAME=localhost \
    PHP_FPM_HOST=php \
    HSTS_MAX_AGE=300
USER 101
