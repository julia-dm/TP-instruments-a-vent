# Préproduction sur Dokploy (https://julia.cf2m.tech)

Cette fiche décrit le déploiement de la préproduction avec **Dokploy** (Traefik intégré, certificat Let's Encrypt). Elle complète `vps-preprod.md` (préproduction locale avec Caddy, inchangée). Fichiers concernés : `deploy/dokploy/compose.yaml`, `.env.dokploy.dist`, cible Docker `web-dokploy` (`docker/php/Dockerfile`), `docker/nginx/dokploy-hsts.conf.template`.

Rappel : le déploiement sur un serveur réel n'intervient qu'après un passage d'`auditeur-securite`.

```
navigateur --HTTPS--> Traefik (Dokploy, Let's Encrypt) --HTTP--> nginx (8080) --FastCGI--> php (9000)
                       worker / scheduler / migrate (même image php) --> database (MariaDB) / mailer (Mailpit)
```

Seul `nginx` est relié au réseau `dokploy-network` (par Dokploy). Tous les autres services restent sur le réseau privé de la stack. Aucun `ports:` n'est publié.

## 1. Prérequis

- Un serveur avec Dokploy installé et fonctionnel (Traefik écoute sur les ports 80 et 443, ouverts au public).
- DNS : un enregistrement **A** (et **AAAA** si IPv6) `julia.cf2m.tech` vers l'IP du serveur Dokploy. Vérifier : `dig +short julia.cf2m.tech`. Let's Encrypt échoue tant que le DNS n'est pas propagé.
- Le dépôt Git accessible depuis Dokploy (GitHub connecté, ou clé de déploiement), avec la branche à déployer contenant `deploy/dokploy/compose.yaml`.
- Le serveur construit les images (le build prend plusieurs minutes la première fois) : prévoir 2 Go de RAM libres et quelques Go de disque.

## 2. Créer le projet et l'application

1. Dokploy : **Projects** -> **Create Project** (ex. `souffle-anche`).
2. Dans le projet : **Create Service** -> **Compose**.
3. Type de compose : **Docker Compose** (pas « Stack » : le build sur le serveur n'est géré qu'en mode Compose).
4. Onglet **General**, source **Git** : dépôt, **branche** (celle à déployer), **Compose Path** : `./deploy/dokploy/compose.yaml` (et non à la racine : voir l'encadré ci-dessous). Enregistrer.
5. Laisser **Isolated Deployments** désactivé (réglage par défaut), c'est la configuration testée ici.

## 3. Variables d'environnement

Onglet **Environment** : coller le contenu de `.env.dokploy.dist` et remplacer chaque `CHANGE_ME`. Ces valeurs sont écrites par Dokploy dans un `.env` placé **dans le dossier du fichier compose** (`/etc/dokploy/compose/<app>/code/deploy/dokploy/.env`) ; elles ne sont **jamais** à committer.

> **Piège évité : le `.env` de Dokploy écrasait celui de Symfony.** Dokploy écrit l'onglet Environment dans `dirname(Compose Path)/.env` (code source : `getCreateEnvFileCommand`, `packages/server/src/utils/builders/compose.ts`) et lance `docker compose --env-file <ce .env>`. Avec un compose à la racine, ce fichier remplaçait le `.env` versionné (qui définit `DATABASE_URL` et les valeurs par défaut non secrètes). `COPY . .` l'embarquait dans l'image : `cache:warmup` échouait (`DATABASE_URL` introuvable) et, pire, `composer dump-env prod` aurait figé `APP_SECRET` et le mot de passe de la base dans `.env.local.php`, donc dans l'image. Le compose vit donc dans `deploy/dokploy/` (le dossier `deploy` est exclu du contexte de build par `.dockerignore`), et l'étape `build` du Dockerfile refuse de construire si le `.env` du contexte n'a pas de `DATABASE_URL` ou si `APP_SECRET` n'est pas vide. Ne jamais remettre le Compose Path à la racine.

```bash
# À lancer sur votre poste, une fois par secret (hexadécimal : rien à protéger)
openssl rand -hex 32     # APP_SECRET
openssl rand -hex 32     # DB_PASSWORD
openssl rand -hex 32     # DB_ROOT_PASSWORD
openssl rand -hex 32     # mot de passe de MAILPIT_UI_AUTH (format preprod:<mot_de_passe>)
```

| Variable | Valeur | Rôle |
|----------|--------|------|
| `APP_HOST` | `julia.cf2m.tech` | `server_name` de nginx et sonde de santé. Doit être identique au domaine saisi dans Dokploy. |
| `SYMFONY_TRUSTED_HOSTS` | `'^julia\.cf2m\.tech$'` | Hôtes acceptés par Symfony (autre `Host` : 400). Garder les guillemets simples. |
| `DEFAULT_URI` | `https://julia.cf2m.tech` | URL absolue hors requête (e-mails, console). |
| `HSTS_MAX_AGE` | `300` | Durée HSTS en secondes (voir la liste de contrôle). |
| `APP_SECRET`, `DB_*`, `MAILPIT_UI_AUTH` | secrets générés | Obligatoires : le déploiement échoue s'ils manquent (`${VAR:?}`). |
| `PAYMENT_GATEWAY=fake`, `PAYMENT_FAKE_ALLOWED=1` | démo | Faux paiement assumé pour la démo ; ailleurs vide et `0`. |

Changer le nom de domaine = modifier ensemble `APP_HOST`, `SYMFONY_TRUSTED_HOSTS`, `DEFAULT_URI`, `MAILER_FROM` et le domaine Dokploy, puis redéployer.

Si Dokploy ne conserve pas les guillemets simples autour de `SYMFONY_TRUSTED_HOSTS`, la valeur doit rester `^julia\.cf2m\.tech$` (le `$` final est conservé tel quel).

## 4. Domaine

Onglet **Domains** -> **Add Domain** :

- **Host** : `julia.cf2m.tech`
- **Service Name** : `nginx`
- **Container Port** : `8080`
- **HTTPS** : activé, **Certificate** : `Let's Encrypt`
- Path `/` (par défaut).

Dokploy ajoute les labels Traefik et rattache `nginx` à `dokploy-network`. Tout changement de domaine exige un **redéploiement**.

## 5. Premier déploiement

Cliquer **Deploy** et suivre l'onglet **Deployments**. Ordre d'exécution : `database` (sain) -> `migrate` (migrations Doctrine, service ponctuel qui se termine) -> `php`, `worker`, `scheduler` -> `nginx`. Les migrations sont donc **appliquées automatiquement à chaque déploiement** ; un échec de migration bloque le démarrage de `php`/`worker`/`scheduler` (consulter les journaux du service `migrate`).

Le conteneur `migrate` terminé (`Exited (0)`) est normal.

## 6. Premier compte ou données de démo

Les commandes se lancent dans le **terminal du conteneur** `php` (onglet Docker/Terminal de l'application dans Dokploy).

**Option A (recommandée) : un premier administrateur, sans données de démo.**

```bash
APP_USER_PASSWORD='<mot de passe long, >= 8 caractères>' php bin/console app:user:create admin@exemple.fr --admin
```

Le mot de passe passe par la variable d'environnement de la commande (il ne figure pas dans l'historique de Dokploy ni dans les variables de l'application). Se connecter ensuite sur `/connexion`, puis `/admin`.

**Option B : catalogue de démo (36 produits, comptes de démo).** DESTRUCTIF : `doctrine:fixtures:load` **vide toutes les tables**. À réserver à une base vide ou jetable.

Le service `seed` est dans le profil `demo` et refuse de tourner sans `SEED_CONFIRM=wipe-database`. Le terminal Dokploy ne sait pas lancer un service absent (il n'est pas démarré). Deux voies :

- Via SSH sur le serveur, dans le dossier du compose cloné par Dokploy (`/etc/dokploy/compose/<nom-de-l-application>/code`) : `docker compose -p <nom-du-projet-compose> -f deploy/dokploy/compose.yaml --env-file deploy/dokploy/.env --profile demo run --rm -e SEED_CONFIRM=wipe-database seed`. Le `.env` de Dokploy doit contenir `DEMO_ADMIN_PASSWORD` et `DEMO_CLIENT_PASSWORD`.
  - Ce `.env` n'est écrit qu'**au déploiement** : après avoir ajouté ces deux variables dans l'onglet Environment, faire **Save puis Deploy** avant de lancer le seed. Sinon le service `seed` (qui tourne en `APP_ENV=dev`) échoue : `Fixtures de démo refusées en environnement « dev » : la variable DEMO_ADMIN_PASSWORD doit être définie (non vide).`
  - Contrôle sans afficher les secrets (seuls le nom et le premier caractère de chaque valeur apparaissent) : `grep -o '^DEMO_[A-Z_]*=.' deploy/dokploy/.env` (deux lignes attendues).
  - Exemple : `ls /etc/dokploy/compose/` donne le nom du dossier de l'application ; le nom du projet compose (`-p`) est le préfixe des noms de conteneurs, par exemple `julia-souffleanche-zcibuz` (conteneur `julia-souffleanche-zcibuz-migrate-1`).
  - Alternative sans redéploiement : ajouter `-e DEMO_ADMIN_PASSWORD='…' -e DEMO_CLIENT_PASSWORD='…'` à `docker compose ... run`. Le mot de passe reste alors dans l'historique du shell (un espace initial est souvent ignoré par l'historique, mais ce n'est pas garanti).
- Ou, dans l'onglet Environment, ajouter temporairement `COMPOSE_PROFILES=demo`, `SEED_CONFIRM=wipe-database` et les deux mots de passe de démo, déployer, puis **retirer immédiatement** `COMPOSE_PROFILES` et `SEED_CONFIRM` avant tout autre déploiement (sinon chaque déploiement viderait la base).

Comptes de démo : `admin@instruments.test` et `client@instruments.test`, avec les mots de passe saisis (jamais ceux d'un compte réel).

## 7. Vérifications après déploiement

Depuis votre poste :

```bash
curl -sI https://julia.cf2m.tech/catalogue | grep -iE '^(HTTP|strict-transport|content-security|x-robots|x-frame|x-content|referrer)'
curl -sI http://julia.cf2m.tech/ | head -3                      # redirection vers HTTPS (Traefik)
```

Attendu : `200`, `Strict-Transport-Security: max-age=300`, `Content-Security-Policy` avec des nonces (`script-src 'self' 'nonce-...'`, sans `unsafe-inline`), `X-Robots-Tag: noindex, nofollow`, `X-Frame-Options`, `X-Content-Type-Options: nosniff`. Cookie de session : `curl -sI https://julia.cf2m.tech/connexion` ne doit afficher un `Set-Cookie: ...` qu'avec `secure; httponly; samesite=lax`.

Dans le navigateur : le certificat est émis par Let's Encrypt, ajouter un produit au panier (le compteur de l'en-tête change, console sans erreur CSP), passer une commande avec le faux paiement.

Dans le terminal du conteneur `php` :

```bash
php bin/console about | grep -iE 'environment|debug'     # Environment prod, Debug false
php bin/console doctrine:migrations:status | tail -8
```

E-mail de commande : consulter Mailpit. L'interface n'est pas publiée. **Option** : ajouter un second domaine Dokploy (par exemple `mail.julia.cf2m.tech`, service `mailer`, port `8025`, HTTPS + Let's Encrypt, avec son enregistrement DNS). L'interface est alors protégée par le couple `MAILPIT_UI_AUTH`, et rien d'autre. Sans second domaine, vérifier la file : `docker compose ... logs worker` (le worker doit afficher l'envoi sans erreur).

## 8. Proxys de confiance (`SYMFONY_TRUSTED_PROXIES`)

La chaîne est Traefik -> nginx -> php-fpm. Pour php-fpm, l'homologue direct (`REMOTE_ADDR`) est toujours **nginx**, quelle que soit la plage IP de `dokploy-network`. `SYMFONY_TRUSTED_PROXIES` vaut donc `REMOTE_ADDR` (mot-clé Symfony : « fais confiance à l'adresse qui se connecte »), sans plage à connaître. nginx ne réécrit pas `X-Forwarded-*` : il les transmet tels que reçus de Traefik (vérifié : `X-Forwarded-Proto: https` donne des URL absolues en `https`, son absence des URL en `http`). Traefik envoie par défaut `X-Forwarded-For`, `-Proto`, `-Host`, `-Port`.

Risque résiduel : tout autre conteneur présent sur `dokploy-network` peut joindre `nginx:8080` avec le bon `Host` et forger ces en-têtes (fausse IP cliente : contournement du plafonnement des tentatives de connexion par IP ; faux schéma). Il n'obtient aucun autre accès (`php`, `database` et `mailer` ne sont pas sur ce réseau). Mesure : ne pas héberger sur ce Dokploy d'application non fiable ; le risque est acceptable en préproduction de démo. Par ailleurs `nginx` joint php-fpm par l'alias `souffle-php-fpm` (et non `php`) pour éviter qu'un service nommé `php` d'une autre application sur `dokploy-network` ne soit résolu à la place.

## 9. Mises à jour

- Manuelle : onglet **General** -> **Deploy** (reclone, reconstruit, relance les migrations, recrée `php`/`worker`/`scheduler`/`nginx`).
- Automatique : onglet **Deployments**, activer **Auto Deploy** et déclarer le webhook donné par Dokploy dans le dépôt GitHub (Settings -> Webhooks, événement `push`). Déployer de préférence une branche protégée dont la CI est verte.
- Les sessions (dans le conteneur) sont perdues à chaque redéploiement : les utilisateurs se reconnectent.

## 10. Sauvegardes et volumes

Volumes nommés (persistants entre déploiements, jamais supprimés par un simple redéploiement) : `database_data` (MariaDB), `uploads` (images produits téléversées), `media_cache` (miniatures, régénérables). Ne jamais lancer `docker compose down -v` ni supprimer ces volumes depuis Dokploy sans sauvegarde.

- Dokploy : onglet **Volume Backups** (destination S3 à configurer) pour `database_data` et `uploads`.
- Ou, avant une opération risquée : `docker compose ... exec database sh -c 'mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --single-transaction "$MARIADB_DATABASE"' > sauvegarde.sql`. Tester une restauration au moins une fois.

## 11. Retour arrière

1. Code : redéployer un commit/une branche antérieur (changer la branche ou revenir en arrière dans Git, puis **Deploy**). Les images sont reconstruites.
2. Base : les migrations ne se défont pas automatiquement. Si une migration est en cause, restaurer la sauvegarde faite avant le déploiement, ou exécuter `php bin/console doctrine:migrations:migrate prev` si la migration est réversible. Faire une sauvegarde avant tout déploiement contenant une migration.

## 12. Liste de contrôle avant ouverture

- [ ] Passage d'`auditeur-securite` sur cette préproduction en marche.
- [ ] Secrets générés avec `openssl rand -hex 32`, jamais ceux d'un fichier du dépôt ; aucun mot de passe de démo réutilisé.
- [ ] Pas de `seed` sur une base contenant de vraies données ; `COMPOSE_PROFILES` et `SEED_CONFIRM` absents de l'environnement.
- [ ] HSTS court (300 s) au début ; augmenter `HSTS_MAX_AGE` par paliers (une semaine, un mois, un an) une fois HTTPS stable, puis redéployer. `includeSubDomains`/`preload` seulement si c'est voulu pour tout `cf2m.tech`.
- [ ] `X-Robots-Tag: noindex, nofollow` conservé (la préproduction ne doit pas être indexée).
- [ ] Faux paiement : assumé pour la démo, ou `PAYMENT_GATEWAY` vide et `PAYMENT_FAKE_ALLOWED=0`.
- [ ] Interface Mailpit non exposée, ou exposée seulement avec un mot de passe fort.
- [ ] Sauvegarde de `database_data` et `uploads` configurée et restauration testée.
- [ ] Pare-feu du serveur : 80, 443 (et SSH) seulement ; MariaDB et php-fpm ne sont jamais publiés.

## 13. Dépannage

- **`migrate` en `Exited (0)`** : normal. C'est un service ponctuel (`restart: "no"`) relancé à chaque déploiement. Un code de sortie différent de 0 signale un échec : `docker logs <projet>-migrate-1`.
- **`Error response from daemon: No such image: axllent/mailpit:v1.34`** à la création du conteneur : le tag existe, c'est un échec de téléchargement (réseau instable ou limite de pulls anonymes de Docker Hub). Relancer le déploiement. Si l'erreur revient, `docker pull axllent/mailpit:v1.34` en SSH affiche la cause ; `toomanyrequests` se règle par `docker login` sur le serveur, ou par des identifiants Docker Hub renseignés dans Dokploy. Constaté une fois, résolu par un redéploiement.
- **`Environment variable not found: "DATABASE_URL"`** au build : le Compose Path est resté à la racine. Voir l'encadré « Piège évité » (section 3).

## Différences avec `vps-preprod.md` (préproduction locale Caddy)

| Sujet | Local (`compose.preprod.yaml`) | Dokploy (`deploy/dokploy/compose.yaml`) |
|-------|--------------------------------|----------------------------------|
| TLS / routage | Caddy, `tls internal` | Traefik, Let's Encrypt, domaine saisi dans Dokploy |
| Ports hôte | 443/80/8026 publiés sur 127.0.0.1 | aucun `ports:` (`expose` seulement) |
| Réseau | sous-réseau fixe `172.31.240.0/24` | réseau `default` géré par Docker + `dokploy-network` pour `nginx` |
| Proxys de confiance | plage du réseau | `REMOTE_ADDR` (nginx) |
| Image nginx | cible `web`, hôte `souffle-anche.localhost` en dur | cible `web-dokploy`, hôte par `APP_HOST` (gabarit `envsubst`), HSTS par `HSTS_MAX_AGE` |
| HSTS | posé par Caddy | posé par nginx |
| Migrations | manuelles (`run --rm migrate`) | automatiques à chaque déploiement (service `migrate`) |
| Données de démo | `run --rm seed` | profil `demo` + garde-fou `SEED_CONFIRM=wipe-database` |
| Secrets | `.env.preprod.local` | onglet Environment de Dokploy |
| Mailpit | `127.0.0.1:8026` | non publié (second domaine optionnel) |

Limite connue : la CSP et le widget d'envoi d'image d'EasyAdmin (`onchange` en ligne) sont décrits dans `.claude/MEMORY.md` (points ouverts) ; ils ne dépendent pas de Dokploy.
