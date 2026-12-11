# Stack Docker de développement

Orchestration : `compose.yaml` (projet `ecommerce-sandbox`), commandes via `docker compose`. La préproduction locale a sa propre stack, autonome : [vps-preprod.md](vps-preprod.md) (`compose.preprod.yaml`, projet `ecommerce-preprod`). Les fichiers de configuration des images sont dans `docker/` (`docker/php/Dockerfile`, `docker/php/conf.d/`, `docker/nginx/default.conf`, `docker/database/init/`). Les secrets restent dans `.env.local` ou les variables d'environnement, jamais commités : les identifiants de `compose.yaml` sont des valeurs de dev non sensibles.

## Services

| Service | Image | Port hôte | Rôle |
|---------|-------|-----------|------|
| `nginx` | `nginx:1.28-alpine` | 8000 | Serveur HTTP (`http://localhost:8000`), sert directement `public/` dont `public/uploads/products/`, transmet le PHP à `php:9000` |
| `php` | build `docker/php/Dockerfile` (PHP 8.5-fpm) | aucun | Runtime PHP-FPM ; on y exécute Composer, la console et PHPUnit (`docker compose exec php ...`) |
| `worker` | même image que `php` | aucun | Consommateur Symfony Messenger (transport `async`) : envoie les e-mails vers Mailpit |
| `database` | `mariadb:11.4` | 127.0.0.1:3306 (`DB_HOST_PORT`) | Base de données |
| `phpmyadmin` | `phpmyadmin:5` | 8080 | Administration SQL (connexion automatique en `root`) |
| `mailer` | `axllent/mailpit` | 8025 (web), 1025 (SMTP) | Capture des e-mails (`http://localhost:8025`) |

Aucun Node.js dans l'image (AssetMapper). Séparation stricte : nginx ne contient pas PHP, php-fpm ne sert pas de HTTP. php-fpm et le worker tournent sous l'utilisateur non-root `app` (UID/GID `DOCKER_UID`/`DOCKER_GID`).

## Premier démarrage

```bash
docker compose up -d --build                                   # construit php et worker, démarre la stack
docker compose exec php php bin/console doctrine:migrations:migrate -n
docker compose exec php php bin/console doctrine:fixtures:load -n   # données de démo (catalogue, comptes, commandes)
```

Comptes de démo (voir `src/Story/AppStory.php`) : `admin@instruments.test` / `admin1234` (back-office `http://localhost:8000/admin`, rôle `ROLE_ADMIN`) et `client@instruments.test` / `motdepasse`.

Variables Symfony utiles en dev : `PAYMENT_GATEWAY=fake` (`.env.dev` et `.env.test`), `MESSENGER_TRANSPORT_DSN=doctrine://default?auto_setup=0` (`.env`). `PAYMENT_GATEWAY` est vide dans `.env` : aucune passerelle n'est alors active (choix explicite par environnement, ADR 0005).

## Volumes

- Bind mount `.:/var/www/html` pour `php` et `worker` (lecture/écriture), en lecture seule (`:ro`) pour `nginx`.
- `database_data` : données MariaDB (volume nommé).
- `composer_cache` : cache Composer de l'utilisateur `app`.
- `./docker/database/init` monté en `:ro` dans `/docker-entrypoint-initdb.d`.

## Variables

| Variable | Défaut | Effet |
|----------|--------|-------|
| `DOCKER_UID` / `DOCKER_GID` | 1000 / 1000 | UID/GID de l'utilisateur non-root `app` de php-fpm (arguments de build) |
| `DB_HOST_PORT` | 3306 | Port publié par MariaDB sur l'hôte (le port interne `database:3306` ne change pas) |
| `DEV_BIND_ADDRESS` | `127.0.0.1` | Adresse d'écoute des ports publiés par nginx (8000), phpMyAdmin (8080) et Mailpit (8025, 1025). `0.0.0.0` les expose sur le réseau local : à éviter (phpMyAdmin est connecté en root, Mailpit contient des adresses postales) |
| `DB_NAME`, `DB_USER`, `DB_PASSWORD` | `app` | Base et utilisateur applicatifs |
| `DB_ROOT_PASSWORD` | `root` | Mot de passe root (MariaDB, phpMyAdmin) |

`DATABASE_URL` et `MAILER_DSN` sont injectées dans `php` et `worker` par `compose.yaml` (bloc commun `x-php-common`) et prennent le pas sur `.env`.

## Dockerfile multi-étapes et cible `dev`

`docker/php/Dockerfile` contient plusieurs cibles. `compose.yaml` utilise **`target: dev`** : c'est l'ancienne image de dev, inchangée (PHP 8.5-fpm, extensions `intl pdo_mysql gd zip`, Composer, git, `docker/php/conf.d/zz-dev.ini`, utilisateur `app`, code en bind mount).

| Cible | Usage | Contenu |
|-------|-------|---------|
| `dev` | `compose.yaml` | Composer, git, réglages de dev ; aucun code dans l'image |
| `prod` | `compose.preprod.yaml` (php, worker, scheduler, migrate) | Code et `vendor` sans dev, assets compilés, cache chauffé, `php.ini-production` + `zz-prod.ini`, pas de Composer |
| `seed` | `compose.preprod.yaml` (profil `demo`) | Code + dépendances de dev, pour `doctrine:fixtures:load` ; jamais en service permanent |
| `web` | `compose.preprod.yaml` (nginx) | `nginxinc/nginx-unprivileged` + `public/` de l'étape de build |

`.dockerignore` exclut `.git`, `vendor/`, `var/`, `tests/`, les secrets (`.env.local`, `.env.*.local`) et les dossiers d'outillage ; seules les photos de démo `public/uploads/products/*.jpg` sont conservées (les fixtures ne copient aucun fichier, elles ne stockent que les noms). Dev et `compose.preprod.yaml` peuvent tourner en même temps (ports et volumes distincts).

Optionnel en dev : le service `scheduler` (profil, désactivé par défaut car il annulerait les commandes `pending_payment` de démo de plus de 24 h) : `docker compose --profile scheduler up -d scheduler`.

## Particularités par poste

- **Mac Apple Silicon (arm64) et PC WSL2 (amd64)** : images officielles multi-architecture, aucun `platform:` forcé.
- **WSL2** : cloner le projet dans le système de fichiers Linux (`/home/<user>/...`), jamais dans `/mnt/c/...`. Aligner l'UID/GID avant de construire :
  ```bash
  export DOCKER_UID=$(id -u) DOCKER_GID=$(id -g)
  docker compose up -d --build
  ```
- **Ports 3306/3307 pris** (MySQL Windows) : `DB_HOST_PORT=33307 docker compose up -d`.
- **Exposition réseau (audit M1)** : tous les ports de dev sont publiés sur `127.0.0.1` uniquement, donc invisibles pour un voisin du même réseau. Les URL `http://localhost:8000`, `:8080`, `:8025` restent valables sur la machine locale. Vérifié sur Mac (Docker Desktop) : ports en `127.0.0.1:` et réponses HTTP 200/302. Non vérifié sur WSL2 : avec Docker Desktop (intégration WSL) ou Docker Engine dans WSL2 en mode NAT par défaut, `localhost` côté Windows est en principe relayé vers WSL2 ; si ce n'est pas le cas (notamment avec `networkingMode=mirrored`), tester `http://127.0.0.1:8000`, sinon utiliser l'IP de WSL2 (`hostname -I`) et ne passer à `DEV_BIND_ADDRESS=0.0.0.0` qu'en dernier recours, sur un réseau de confiance : `DEV_BIND_ADDRESS=0.0.0.0 docker compose up -d`.
- `gd` (et non `imagick`) est utilisé pour les miniatures LiipImagine.

## Base de test et script d'init

`docker/database/init/01-grant-test.sh` crée la base `<base>_test` et accorde à l'utilisateur applicatif les droits sur `<base>\_test%` (compatible ParaTest). L'image MariaDB ne l'exécute qu'à la **première** initialisation du volume.

Sur un volume existant, l'exécuter à la main, **sans supprimer le volume** :

```bash
docker compose exec -T database bash -s < docker/database/init/01-grant-test.sh
docker compose exec php php bin/console doctrine:database:create --env=test --if-not-exists
docker compose exec php php bin/console doctrine:migrations:migrate -n --env=test
```

## Worker Messenger

Rôle : l'e-mail de confirmation de commande est envoyé de façon asynchrone (transport `async` = `doctrine://default`, table `messenger_messages`, créée par la migration initiale ; `auto_setup=0`). Sans consommateur, rien n'arrive dans Mailpit.

Commande du service : `php bin/console messenger:consume async --time-limit=3600 --memory-limit=128M -vv`, avec `restart: unless-stopped`. Le worker s'arrête volontairement au bout d'une heure ou à 128 Mo, Docker le relance (ce qui libère aussi la mémoire).

Points d'attention :
- **Code en mémoire** : le worker charge le code au démarrage. Il ne voit donc **pas** les modifications des gabarits d'e-mail (`templates/emails/`), des handlers, des services ou de la configuration (`mailer`, `messenger`). Après un tel changement : `docker compose restart worker` (ou `docker compose exec php php bin/console messenger:stop-workers`, Docker relance le conteneur).
- **Poste neuf** : tant que `vendor/` n'existe pas, le worker échoue et redémarre en boucle. C'est sans gravité : il se stabilise après `docker compose exec php composer install`. Pour éviter le bruit, on peut démarrer d'abord le reste (`docker compose up -d nginx php database phpmyadmin mailer`), installer les dépendances, puis `docker compose up -d worker`.
- **Un seul build** : `php` et `worker` partagent le tag `ecommerce-sandbox-php` ; `docker compose build php` suffit, puis `docker compose up -d` recrée les deux.
- Logs : `docker compose logs -f worker`. Messages en échec : voir ci-dessous.
- Si le worker est arrêté, consommer à la main : `docker compose exec php php bin/console messenger:consume async --limit=10`.
- Vérification : les e-mails apparaissent sur `http://localhost:8025`.

### Messages en échec (audit B1)

Les messages qui échouent après les tentatives sont conservés dans le transport `failed` (table `messenger_messages`). Rien ne les consomme ni ne les purge, et ils contiennent des données personnelles (e-mail de confirmation : nom, adresse). Commandes :

```bash
docker compose exec php php bin/console messenger:failed:show              # lister (-vv pour le détail)
docker compose exec php php bin/console messenger:failed:retry             # rejouer
docker compose exec php php bin/console messenger:failed:remove <id>       # supprimer un message (--all pour tous)
```

Consigne d'exploitation : examiner puis purger régulièrement (`messenger:failed:remove --all` après analyse) afin de ne pas conserver ces données sans limite. En préproduction, la purge est planifiée par `Schedule` (`app:messenger:purge-failed`, service `scheduler` de la préproduction, voir [vps-preprod.md](vps-preprod.md)). En dev, purger avant de partager une base.

## Expiration des commandes en attente de paiement

Commande `app:orders:expire` (`src/Command/ExpirePendingOrdersCommand.php`) : annule (transition `cancel`, contexte `source=expiration`) les commandes `pending_payment` plus anciennes que le délai. Chaque annulation passe par `OrderTransitioner` ; une erreur sur une commande est comptée (« en échec ») sans interrompre le lot.

```bash
docker compose exec php php bin/console app:orders:expire --dry-run                 # lister sans annuler (délai : 24 h par défaut)
docker compose exec php php bin/console app:orders:expire --older-than=24           # annuler
```

Option `--older-than` : entier d'heures ≥ 1. En dev, aucune planification par défaut (service `scheduler` optionnel, voir plus haut) ; en préproduction, le service `scheduler` la lance toutes les heures.

## Commandes destructrices

`docker compose down -v` supprime le volume `database_data` (toutes les données) : ne l'utiliser qu'en connaissance de cause, puis recharger migrations et fixtures.
