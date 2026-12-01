# syntax=docker/dockerfile:1
# Image PHP 8.5-fpm de DEV (Composer, console, PHPUnit). Aucun Node.js (AssetMapper).
# Image officielle multi-architecture : fonctionne en arm64 (Mac Apple Silicon) et amd64 (PC/WSL2).

FROM composer:2 AS composer

FROM php:8.5-fpm

# UID/GID de l'utilisateur non-root du conteneur. Doivent correspondre à ceux de l'utilisateur hôte
# sous Linux/WSL2 (`id -u` / `id -g`) pour que les fichiers créés par Composer/Symfony restent
# modifiables depuis l'hôte. Sous macOS (Docker Desktop), le partage gère les droits : 1000 convient.
ARG UID=1000
ARG GID=1000

# Bibliothèques système + extensions PHP.
# gd (et non imagick) : suffisant pour LiipImagine (miniatures JPEG/PNG/WebP/AVIF), livré avec PHP
# donc sans PECL (souvent en retard sur une nouvelle version de PHP) et identique sur les deux architectures.
# opcache est intégré à PHP 8.5 (aucune installation nécessaire).
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git unzip libicu-dev libzip-dev libpng-dev libjpeg-dev libwebp-dev libavif-dev libfreetype-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp --with-avif \
    && docker-php-ext-install -j"$(nproc)" intl pdo_mysql gd zip \
    && rm -rf /var/lib/apt/lists/*

# Composer (copie depuis l'image officielle, multi-stage)
COPY --from=composer /usr/bin/composer /usr/bin/composer

# Utilisateur non-root (-o : tolère un UID/GID déjà existant dans l'image)
RUN groupadd -o -g "${GID}" app \
    && useradd -o -m -u "${UID}" -g "${GID}" -s /bin/bash app \
    && mkdir -p /var/www/html /home/app/.cache/composer \
    && chown -R app:app /var/www/html /home/app

# Configuration PHP de dev et pool php-fpm
COPY docker/php/conf.d/ /usr/local/etc/php/conf.d/
# Le pool officiel force « user = www-data » : inutile (et source d'avertissements) hors root
RUN sed -i -E 's/^(user|group) = /;\1 = /' /usr/local/etc/php-fpm.d/www.conf

ENV COMPOSER_HOME=/home/app/.composer \
    COMPOSER_CACHE_DIR=/home/app/.cache/composer

WORKDIR /var/www/html
USER app

EXPOSE 9000
CMD ["php-fpm"]
