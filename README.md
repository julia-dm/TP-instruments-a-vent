# TP-WEB2026-Symfony-With-Claude

## Accès rapide (dev local)

Une fois la stack Docker démarrée :

| Service | URL | Remarque |
|---------|-----|----------|
| Site Symfony (Nginx) | <http://localhost:8000> | |
| phpMyAdmin | <http://localhost:8080> | connexion automatique en `root` |
| Mailpit (emails) | <http://localhost:8025> | SMTP interne : `mailer:1025` |

MariaDB est aussi exposée sur l'hôte en `127.0.0.1:3306` (port modifiable par `DB_HOST_PORT`). Tous les ports de dev (site, phpMyAdmin, Mailpit) sont publiés sur `127.0.0.1` uniquement ; `DEV_BIND_ADDRESS=0.0.0.0` les ouvre au réseau (déconseillé). Cas WSL2 : voir [docs/devops/docker-setup.md](docs/devops/docker-setup.md).

## Commandes Docker principales

```bash
# Sous WSL : aligner l'UID/GID de php-fpm sur votre utilisateur (une fois par session ou dans ~/.bashrc)
export DOCKER_UID=$(id -u) DOCKER_GID=$(id -g)

# Démarrer (et reconstruire si besoin) la stack
docker compose up -d --build

# Si le port 3306 est déjà pris (MySQL Windows…), choisir un autre port hôte
DB_HOST_PORT=33307 docker compose up -d --build

# État des services / logs (Ctrl+C pour quitter)
docker compose ps
docker compose logs -f

# Ouvrir un shell dans le conteneur php
docker compose exec php bash
```
# alias
alias dphp='docker compose exec php bash'
alias dup='docker compose up -d --build'
alias ddo='docker compose down'

Création d'un site d'e-commerce factice sur les instruments de musique pour les 2 classes de Webdev 2026.

## Worker Messenger (e-mails)

Le service `worker` consomme la file Messenger `async` (e-mail de confirmation de commande) et les envoie vers Mailpit : <http://localhost:8025>. Il démarre avec la stack (`docker compose up -d`).

```bash
docker compose logs -f worker      # suivre le worker
docker compose restart worker      # OBLIGATOIRE après modification du code des handlers ou de la config (le worker garde le code en mémoire)

# Si le worker est arrêté : consommer à la main
docker compose exec php php bin/console messenger:consume async --limit=10
```

Messages en échec (données personnelles, jamais purgés automatiquement) : `docker compose exec php php bin/console messenger:failed:show`, `messenger:failed:retry`, `messenger:failed:remove <id|--all>`. Purge planifiée à prévoir en préprod (étape 13).

Sur un poste neuf, le worker redémarre en boucle tant que `vendor/` n'existe pas : lancer `docker compose exec php composer install`. Détails : [docs/devops/docker-setup.md](docs/devops/docker-setup.md).

## Base de test (PHPUnit)

La base `app_test` est créée et accordée à l'utilisateur applicatif par `docker/database/init/01-grant-test.sh`
(montée dans `/docker-entrypoint-initdb.d/`, exécutée automatiquement à la **première** initialisation du volume).

Sur un poste dont le volume `database_data` existe déjà (ex. le PC WSL2), le script ne se relance pas :
l'exécuter une fois à la main, **sans supprimer le volume** :

```bash
docker compose exec -T database bash -s < docker/database/init/01-grant-test.sh
```

Puis préparer le schéma de test (base migrée, sans fixtures) :

```bash
docker compose exec php php bin/console doctrine:database:create --env=test --if-not-exists
docker compose exec php php bin/console doctrine:migrations:migrate -n --env=test
docker compose exec php php bin/console doctrine:schema:validate --env=test
```

## Données de démo et accès

Après les migrations, charger le catalogue et les commandes de démo (instruments à vent, sous-famille des bois) :

```bash
docker compose exec php php bin/console doctrine:fixtures:load -n
```

| Compte | E-mail | Mot de passe | Accès |
|--------|--------|--------------|-------|
| Administrateur | `admin@instruments.test` | `admin1234` | back-office <http://localhost:8000/admin> (`ROLE_ADMIN`) |
| Client | `client@instruments.test` | `motdepasse` | compte client, commandes de démo (connexion sur `/connexion`) |

    Compte     │     E-mail (login)      │           Mot de passe            │
├────────────────┼─────────────────────────┼───────────────────────────────────┤
│ Administrateur │ admin@instruments.test  │ la valeur de DEMO_ADMIN_PASSWORD  │
├────────────────┼─────────────────────────┼───────────────────────────────────┤
│ Client         │ client@instruments.test │ la valeur de DEMO_CLIENT_PASSWORD

Paiement : la passerelle `fake` est active en dev (simulation : succès, échec, abandon).

## Qualité du code

Outils de développement (dépendances `--dev`), exécutés dans le conteneur `php` :

```bash
# Analyse statique PHPStan (niveau 8, config : phpstan.dist.neon ; nécessite le cache dev : var/cache/dev)
docker compose exec php composer phpstan

# Vérifier le style (PHP-CS-Fixer, @Symfony + @Symfony:risky + strict_types ; config : .php-cs-fixer.dist.php)
docker compose exec php composer cs-check

# Corriger automatiquement le style
docker compose exec php composer cs-fix
```

Si PHPStan se plaint d'un conteneur introuvable, réchauffer le cache : `docker compose exec php php bin/console cache:warmup`.
PHP-CS-Fixer affiche un avertissement sur PHP 8.5 (la contrainte `php` de `composer.json` est `>=8.2`) : sans conséquence.
À lancer avant chaque commit, avec `docker compose exec php php bin/phpunit`.

## Documentation

- Architecture et parcours de commande : [docs/architecture/overview.md](docs/architecture/overview.md)
- Schéma de la base de données : [docs/architecture/database-schema.md](docs/architecture/database-schema.md)
- Décisions d'architecture (ADR 0001 à 0006) : [docs/architecture/decisions/](docs/architecture/decisions/)
- Stack Docker de dev : [docs/devops/docker-setup.md](docs/devops/docker-setup.md)
- GitHub Actions et déploiement VPS de préproduction : à rédiger (étape 13)

## Projet instruments de musique

Choix de la famille ou des sortes d'instruments :

Les instruments à vent 

## Liste des commandes claudes

- [Complètes](https://github.com/WebDevCF2m2026/Cours-Claude-Code-novembre-2026/blob/main/README.md)
- [Résumé](RESUME.md)

## Prérequis à installer

[Prérequis à installer pour le projet](PREREQUIS.md)

## Plan pour bien débuter

[Plan pour débuter](PLAN.md)

# E-Commerce Sandbox (Symfony 7.4 LTS)

**Objectif** : Présentation d'une famille d'instruments de musique : les instruments à vent. Ce dépôt contient une plateforme e-commerce factice (sandbox / démonstrateur technique) construite avec **Symfony 7.4 LTS**.
L'objectif est de produire un code de qualité production (architecture propre, typage strict, transactions ACID) tout en simulant les processus externes lourds (paiement, expédition, emails).

**Public cible** : Passionnés de musique, musiciens professionnels et amateurs curieux.

**Langue du projet** : Ce projet se fait entièrement en français : code (commentaires, messages de validation, noms de commits), documentation, et échanges. Par contre, il sera dans un second temps mis dans des langues étrangères (anglais).

**Stack** : Symfony 7.4 LTS --webapp | PHP 8.5 | MariaDB 11.4 | Docker en development | ImportMap | AssetMapper | Symfony UX.

**Stack Docker de dev** : 

En `WSL` sous Windows 11, utilisation d'images Docker

6 services : `nginx`, `php` (8.5-fpm), `worker` (Messenger), `database` (MariaDB 11.4), `phpmyadmin`, `mailer` (Mailpit). 
- **Langage :** PHP 8.5+ (`declare(strict_types=1);` obligatoire en haut de chaque fichier PHP).
- **ORM :** Doctrine ORM 3.x (Migrations obligatoires, aucun `doctrine:schema:update --force`).
- **Front-end :** Twig + **AssetMapper** (zéro Node.js / Webpack) + **Symfony UX** (`ux-twig-component`, `ux-live-component`, `ux-turbo`).
- **Gestion des Images :** `VichUploaderBundle` + `LiipImagineBundle` pour la génération de miniatures, stockées dans `public/uploads/products/`.
- **Back-office :** `EasyAdminBundle` 5.

**Environnements** : dev (Docker local) → préproduction (GitHub CI) | La production se fera dans un second temps.
