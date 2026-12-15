# Préproduction (simulée en local, sans VPS)

Il n'y a pas de VPS : la préproduction est **simulée en local** avec `compose.preprod.yaml` (projet `ecommerce-preprod`), au plus près de ce que serait un VPS : images de production (`prod`, `web`), TLS, en-têtes de sécurité, secrets hors dépôt, aucun bind mount du code. Elle est **autonome** et coexiste avec la stack de dev (ports et volumes distincts). Pour un déploiement sur un serveur réel avec Dokploy (Traefik, Let's Encrypt), voir `dokploy-preprod.md`. Tout déploiement réel sur un VPS n'intervient qu'après un passage d'`auditeur-securite`.

```
navigateur --HTTPS--> proxy (Caddy, TLS interne, HSTS 300 s) --HTTP--> nginx (8080, non publié) --FastCGI--> php (9000)
                                                          worker / scheduler (Messenger) --> database (MariaDB) / mailer (Mailpit)
```

| Service | Image | Port hôte | Remarque |
|---------|-------|-----------|----------|
| `proxy` | `caddy:2.10-alpine` | `127.0.0.1:443`, `127.0.0.1:80` (redirige vers HTTPS) | Seul point d'entrée, `tls internal`, `read_only`, `cap_drop ALL` + `NET_BIND_SERVICE` |
| `nginx` | cible `web` (`nginx-unprivileged`) | aucun | `public/` embarqué, `read_only`, utilisateur non-root |
| `php` | cible `prod` | aucun | php-fpm non-root, code `root:root` (lecture seule pour `app`) |
| `worker` | cible `prod` | aucun | `messenger:consume async --time-limit=3600 --memory-limit=128M` |
| `scheduler` | cible `prod` | aucun | `messenger:consume scheduler_default` : expiration des commandes (1 h), purge des messages en échec (quotidienne) |
| `database` | `mariadb:11.4` | aucun | Identifiants obligatoires (`${VAR:?}`) |
| `mailer` | `axllent/mailpit:v1.34` | `127.0.0.1:8026` | Interface protégée par mot de passe (`MP_UI_AUTH`) ; aucun e-mail ne sort |
| `migrate` (profil `tools`) | cible `prod` | aucun | Migrations, à la demande |
| `seed` (profil `demo`) | cible `seed` | aucun | Données de démo, à la demande |

Pas de phpMyAdmin. Seuls `var/`, `public/uploads/products/` et `public/media/cache/` sont inscriptibles par `app` dans l'image `prod`. Le système de fichiers de `php`/`worker`/`scheduler` n'est pas en `read_only` (le cache Symfony chauffé au build vit dans `var/` de l'image) ; `nginx`, `proxy` et `mailer` le sont.

## Prérequis

- Docker (Desktop sur Mac, ou Docker Engine / Docker Desktop sur WSL2) avec Compose v2 ; Mac arm64 et PC WSL2 amd64 supportés (images officielles multi-architecture, aucun `platform:` forcé).
- Ports hôte libres : 443, 80 et 8026 (modifiables : `PREPROD_HTTPS_PORT`, `PREPROD_HTTP_PORT`, `PREPROD_MAILPIT_PORT`). Sur WSL2 comme sur Mac, 127.0.0.1 est utilisé ; `PREPROD_BIND_ADDRESS` permet de changer l'adresse (à éviter).
- Sous-réseau compose `172.31.240.0/24` libre (`PREPROD_SUBNET` pour en changer). Ce sous-réseau est aussi la valeur de `SYMFONY_TRUSTED_PROXIES` : Symfony ne croit les en-têtes `X-Forwarded-*` que s'ils viennent de lui.
- Résolution du nom : les domaines `*.localhost` pointent vers `127.0.0.1` dans les navigateurs ; pour `curl`, utiliser `--resolve` (voir plus bas).

## Secrets : `.env.preprod.local`

`.env.preprod.dist` (versionné) contient des placeholders `CHANGE_ME` ; `.env.preprod.local` (ignoré par git et par `.dockerignore`) contient les vraies valeurs.

```bash
cp .env.preprod.dist .env.preprod.local
# Remplacer chaque CHANGE_ME par une valeur aléatoire : openssl rand -hex 32
#   APP_SECRET, DB_PASSWORD, DB_ROOT_PASSWORD, DEMO_ADMIN_PASSWORD, DEMO_CLIENT_PASSWORD
#   MAILPIT_UI_AUTH=preprod:<mot de passe>
```

`APP_SECRET` doit faire au moins 32 caractères et ne pas être une valeur connue du dépôt : sinon l'application refuse de servir (garde-fou `AppSecretGuardSubscriber`). Chaque service ne reçoit que les variables qui le concernent (`environment:` explicite, pas d'`env_file` global). Autres variables de la préproduction de démo : `PAYMENT_GATEWAY=fake` **et** `PAYMENT_FAKE_ALLOWED=1` (le faux paiement n'est accepté en prod que si les deux sont posés), `SYMFONY_TRUSTED_HOSTS='^souffle-anche\.localhost$'`, `DEFAULT_URI=https://souffle-anche.localhost`.

## Commandes

Toutes passent par le fichier compose et le fichier de variables (l'interpolation `${VAR:?}` en a besoin). Raccourci :

```bash
alias preprod='docker compose -f compose.preprod.yaml --env-file .env.preprod.local'

preprod build                       # construit prod, web (et seed si --profile demo)
preprod up -d database mailer       # base et mailer d'abord
preprod run --rm migrate            # migrations (doctrine:migrations:migrate -n)
preprod up -d                       # proxy, nginx, php, worker, scheduler
preprod ps                          # tous les services Up (nginx/database/mailer : healthy)
preprod logs -f php worker scheduler
preprod down                        # arrêt, volumes CONSERVÉS
```

Données de démo (**réservé à la préproduction de démo : `doctrine:fixtures:load` VIDE toutes les tables** avant de les remplir ; ne jamais l'exécuter sur une préproduction qui contient des données à garder) :

```bash
preprod --profile demo build seed        # première fois, ou après un changement de code
preprod run --rm seed                    # comptes admin@instruments.test / client@instruments.test (mots de passe DEMO_* du fichier de variables), catalogue, commandes
```

Premier administrateur sans les fixtures (mot de passe lu dans `APP_USER_PASSWORD`, jamais en argument) :

```bash
preprod exec -e APP_USER_PASSWORD='<mot de passe>' php php bin/console app:user:create ops@exemple.test --admin
```

Contrôle de l'environnement : `preprod exec php php bin/console about` (Environment `prod`, Debug `false`).

**Destructeur** : `preprod down -v` supprime aussi les volumes (base, uploads, miniatures, certificat Caddy). Ne l'utiliser qu'en connaissance de cause.

## Accès

- Site : `https://souffle-anche.localhost` (admin : `/admin`).
- Mailpit : `http://127.0.0.1:8026` (identifiants `MAILPIT_UI_AUTH`).
- Le certificat est émis par l'autorité **interne** de Caddy : le navigateur affiche un avertissement tant que son certificat racine n'est pas approuvé. Soit accepter l'exception, soit approuver la racine : `preprod cp proxy:/data/caddy/pki/authorities/local/root.crt ./caddy-root.crt` puis l'importer dans le trousseau du système (Mac : Trousseau d'accès > Toujours approuver ; Windows : « Autorités de certification racines de confiance »), et ne pas versionner ce fichier. En ligne de commande : `curl -k`.
- Si 443/80 sont remplacés par d'autres ports, l'URL devient `https://souffle-anche.localhost:<port>` ; adapter `DEFAULT_URI`.

Exemple `curl` :

```bash
curl -sk --resolve souffle-anche.localhost:443:127.0.0.1 -D - -o /dev/null https://souffle-anche.localhost/
```

## Sécurité en place

- `APP_ENV=prod`, `APP_DEBUG=0` ; `display_errors` désactivé (page d'erreur générique, aucune trace) ; journaux JSON sur stderr (`docker compose logs`).
- nginx : `server_tokens off`, hôte inconnu = connexion coupée (444), `X-Content-Type-Options`, `X-Frame-Options SAMEORIGIN`, `Referrer-Policy strict-origin-when-cross-origin`, `Permissions-Policy`, `X-Robots-Tag noindex` ; uploads et miniatures en liste blanche `jpe?g|png|webp` (le reste 404), fichiers cachés refusés, seul `index.php` exécutable. CSP : Symfony (NelmioSecurityBundle).
- Caddy : HSTS `max-age=300` (sans `includeSubDomains` ni `preload`), `Server` retiré, HTTP/3 désactivé (UDP non publié).
- `trusted_hosts` (`SYMFONY_TRUSTED_HOSTS`), `trusted_proxies` (sous-réseau compose), cookie de session `Secure; HttpOnly; SameSite=Lax`.
- `no-new-privileges` partout ; `cap_drop: [ALL]` sur php, worker, scheduler, nginx, proxy, mailer, seed.

## Volumes

`database_data` (MariaDB), `uploads` et `media_cache` (partagés php inscriptible / nginx lecture seule), `caddy_data` et `caddy_config` (autorité de certification : à garder pour ne pas devoir ré-approuver le certificat). `uploads` est initialisé **une seule fois** (volume neuf) avec les photos de démo de l'image ; une mise à jour des photos dans l'image n'écrase pas un volume existant.

## Mise à jour du code

```bash
git pull && preprod build && preprod run --rm migrate && preprod up -d
```
Le worker et le scheduler sont recréés avec l'image (leur code est en mémoire).

## Ce qui changera sur un vrai VPS

- **DNS et domaine** : un vrai nom (A/AAAA), `SYMFONY_TRUSTED_HOSTS` et `DEFAULT_URI` en conséquence, `server_name` de `docker/nginx/preprod.conf` et adresse du site dans `docker/caddy/Caddyfile` ; plus de `tls internal` : certificat **ACME** (Let's Encrypt) automatique par Caddy (ports 80/443 ouverts au public, pare-feu).
- **HSTS** : passer de 300 s à une durée longue (par paliers : 1 semaine, 1 mois, 1 an) une fois HTTPS stable ; `includeSubDomains`/`preload` seulement si c'est voulu pour tout le domaine.
- **Secrets** : gérés hors du dépôt sur le serveur (fichier `.env.preprod.local` en 0600, ou gestionnaire de secrets) ; rotation de `APP_SECRET`.
- **Données de démo** : pas de `seed` ; `app:user:create --admin` pour le premier compte ; revoir `PAYMENT_GATEWAY` / `PAYMENT_FAKE_ALLOWED` (passerelle réelle ou faux paiement assumé pour une démo publique) et le SMTP réel à la place de Mailpit.
- **Registre d'images** : construire en CI et publier des images versionnées (le serveur ne construit pas), `docker compose pull` au déploiement.
- **Supervision** : journaux centralisés, alertes (disponibilité, disque, `messenger:failed:show`), sondes sur php-fpm (ajouter un healthcheck), surveillance du worker et du scheduler.
- **Sauvegardes** : `mariadb-dump` planifié et testé en restauration, sauvegarde du volume `uploads`.
- **Durcissement** : pare-feu hôte, mises à jour système et d'images (Dependabot propose les images de base), éventuel `read_only` du système de fichiers php avec un volume `var` dédié, pas de partage du réseau entre `mailer`/`database` et le chemin de confiance du proxy (deux réseaux distincts, `SYMFONY_TRUSTED_PROXIES` = réseau du proxy), `X-Forwarded-*` jamais acceptés d'un autre réseau.
- **Audit** : passage d'`auditeur-securite` avant toute ouverture.

## Points à connaître

- `asset-map:compile` n'est pas dans la liste des commandes exemptées du garde-fou `APP_SECRET` (préfixe `assets:` seulement) : le Dockerfile lui fournit, pour cette seule instruction, un secret aléatoire jetable (non conservé dans l'image). Ajouter le préfixe `asset-map:` aux exemptions permettrait de s'en passer.
- Le cache Symfony et les sessions vivent dans la couche inscriptible du conteneur : ils sont perdus à la recréation du conteneur (les utilisateurs doivent se reconnecter après une mise à jour).
- Une seule instance php : le pool `cache.rate_limiter` (limitation de tentatives de connexion) n'est pas partagé entre instances.
