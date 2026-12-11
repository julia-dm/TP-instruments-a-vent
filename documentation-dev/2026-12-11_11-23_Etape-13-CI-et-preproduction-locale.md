# Étape 13 — CI GitHub Actions et préproduction simulée en local

- **Date** : 2026-12-11 11:23
- **Branche** : feature/styles

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration ; exemption `asset-map:` dans `AppSecretGuardSubscriber` et retrait du secret jetable du `Dockerfile` ; rédaction de la fiche et de la mémoire |
| auditeur-securite | opus | Audit avant préproduction (lecture seule) : 1 critique, 5 hautes, 6 moyennes, 7 basses ; `composer audit` sans vulnérabilité |
| dev-symfony | sonnet | Durcissement Symfony (9 points de l'audit) ; 611 tests OK, PHPStan, cs-check, lints OK |
| devops | sonnet | `Dockerfile` multi-étapes, `.dockerignore`, `compose.preprod.yaml` (Caddy TLS local), nginx de préprod, CI GitHub Actions, Dependabot, documentation ; préprod testée de bout en bout puis arrêtée |
| verificateur | haiku | OK : 611 tests, lints, PHPStan, cs-check, `composer validate --strict`, build de l'image `prod`, garde-fou `APP_SECRET` |

**Échecs et reprises** : aucun. Corrections en cours de route par `devops` (droits du volume `media/cache` dans l'image `web`) et par `dev-symfony` (`SYMFONY_TRUSTED_HOSTS` par défaut dans `.env` provoquait des 400 en dev, retiré). Remarque du `verificateur` sur des mots de passe de démo dans `.env` : faux positif (valeurs vides dans `.env`, présentes seulement dans `.env.dev`).

## Fichier(s) modifié(s)

- `.env` — modifié
- `.env.dev` — modifié
- `.env.test` — modifié
- `.env.preprod.dist` — créé
- `.gitignore` — modifié
- `.dockerignore` — créé
- `composer.json` — modifié
- `composer.lock` — modifié
- `symfony.lock` — modifié
- `compose.yaml` — modifié
- `compose.preprod.yaml` — créé
- `config/bundles.php` — modifié
- `config/reference.php` — modifié
- `config/services.yaml` — modifié
- `config/packages/framework.yaml` — modifié
- `config/packages/monolog.yaml` — modifié
- `config/packages/nelmio_security.yaml` — créé
- `config/routes/liip_imagine.yaml` — modifié
- `docker/php/Dockerfile` — modifié
- `docker/php/prod/zz-prod.ini` — créé
- `docker/php/prod/zz-prod-pool.conf` — créé
- `docker/nginx/preprod.conf` — créé
- `docker/nginx/security-headers.conf` — créé
- `docker/caddy/Caddyfile` — créé
- `.github/workflows/ci.yml` — créé
- `.github/dependabot.yml` — créé
- `docs/devops/docker-setup.md` — modifié
- `docs/devops/vps-preprod.md` — créé
- `docs/devops/github-actions.md` — créé
- `src/EventSubscriber/AppSecretGuardSubscriber.php` — créé
- `src/Payment/Fake/FakePaymentGateway.php` — modifié
- `src/Twig/PaymentExtension.php` — créé
- `src/Story/AppStory.php` — modifié
- `src/Command/CreateUserCommand.php` — créé
- `src/Command/PurgeFailedMessagesCommand.php` — créé
- `src/Schedule.php` — créé
- `src/Controller/Admin/UserCrudController.php` — modifié
- `templates/base.html.twig` — modifié
- `templates/payment/fake_gateway.html.twig` — modifié
- `assets/styles/app.css` — modifié
- `tests/Unit/AppSecretGuardSubscriberTest.php` — créé
- `tests/Unit/ScheduleTest.php` — créé
- `tests/Unit/FakePaymentGatewayTest.php` — modifié
- `tests/Integration/CreateUserCommandTest.php` — créé
- `tests/Integration/PurgeFailedMessagesCommandTest.php` — créé
- `tests/Integration/AppStoryMotsDePasseTest.php` — modifié
- `tests/Functional/ContentSecurityPolicyTest.php` — créé
- `tests/Functional/BandeauPaiementSimuleTest.php` — créé
- `tests/Functional/PasserelleInactiveTest.php` — modifié
- `documentation-dev/2026-12-11_11-23_Etape-13-CI-et-preproduction-locale.md` — créé
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié

## Résumé des changements

- **Secret** : `APP_SECRET` vide dans `.env` ; `AppSecretGuardSubscriber` bloque en `prod` toute requête et commande (hors outillage de build : `cache:`, `assets:`, `asset-map:`, `importmap:`, `lint:`, `debug:`, `about`…) si le secret est vide, < 32 caractères ou connu.
- **Proxys et hôtes** (`when@prod`) : `SYMFONY_TRUSTED_PROXIES`, en-têtes `X-Forwarded-*`, `SYMFONY_TRUSTED_HOSTS` (absent ⇒ tout hôte refusé), cookie de session `Secure`/`lax`.
- **Faux paiement** : `PAYMENT_FAKE_ALLOWED` (0 par défaut, 1 en dev/test) ; bandeau « Paiement simulé — boutique de démonstration ».
- **Comptes** : `AppStory` exige `DEMO_*` partout sauf en test (valeurs de démo dans `.env.dev`) ; commande `app:user:create <email> [--admin]` (mot de passe par `APP_USER_PASSWORD` ou question cachée).
- **CSP** : NelmioSecurityBundle, nonces sur l'importmap et le script de thème, bloquante en prod/test, Report-Only en dev. Limite connue : `onchange` inline du widget Vich d'EasyAdmin (affichage du nom de fichier perdu, envoi OK).
- **Planification** : `symfony/scheduler` (transport `scheduler_default`) : `app:orders:expire --older-than=24` toutes les heures, `app:messenger:purge-failed --older-than=30` chaque jour à 03:15.
- **Journaux prod** : niveau `info`, canaux `event`/`deprecation` exclus, ID au lieu de l'e-mail dans le CRUD User. Services Foundry/fixtures exclus du conteneur prod. PHP ≥ 8.5 (plateforme 8.5.0), regex de route Liip corrigée.
- **Docker** : `Dockerfile` multi-étapes (`dev` inchangé pour la stack de dev, `prod` sans Composer avec code en lecture seule, `seed`, `web` nginx non privilégié embarquant `public/`), `.dockerignore`.
- **Préproduction locale** (`compose.preprod.yaml`, projet `ecommerce-preprod`) : Caddy `tls internal` sur `https://souffle-anche.localhost` (HSTS 300 s), nginx non publié avec en-têtes de sécurité, uploads en liste blanche, `default_server` 444 ; php, worker, scheduler, MariaDB sans port publié, Mailpit protégé (127.0.0.1:8026) ; tâches `migrate` et `seed` ; secrets dans `.env.preprod.local` (non versionné, modèle `.env.preprod.dist`).
- **CI** (`.github/workflows/ci.yml`) : jobs `qualite` (validate, audit, lints, migrations + `schema:validate`, PHPStan, cs-check, PHPUnit sur MariaDB 11.4), `secrets` (gitleaks) et `image-prod` (build + smoke tests) ; actions épinglées par SHA ; Dependabot hebdomadaire.

## Raison

Étape 13 de `PLAN.md`, sans VPS réel à la demande de l'utilisatrice : traduire en code et en infrastructure les points de sécurité reportés à l'étape 13, simuler la préproduction en local et automatiser les contrôles qualité en CI.

## Vérification

`verificateur` : **OK** — 611 tests (1963 assertions), `lint:container`, `lint:twig`, `lint:yaml`, PHPStan niveau 8, cs-check, `composer validate --strict`, build de la cible `prod` sans secret, `about` OK en prod, `doctrine:migrations:status` refusé sans `APP_SECRET` (attendu), `.env.preprod.local` ignoré par git.
Préproduction testée de bout en bout par `devops` (HTTPS, en-têtes, refus d'hôtes et de fichiers sensibles, miniatures Liip, connexion HTTPS avec cookie `Secure`, page 404 sans trace).
Non vérifié : exécution réelle sur GitHub Actions (seulement `actionlint`), build sur PC WSL2 amd64, envoi réel d'un e-mail de commande en préprod, déclenchement effectif des tâches du scheduler, import du certificat Caddy dans un navigateur.

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise, À faire, Décisions, Points ouverts.

## Message de commit proposé

```
feat: étape 13 — CI GitHub Actions, image de production multi-étapes et préproduction locale (Caddy TLS), garde-fou APP_SECRET, proxys et hôtes de confiance, CSP à nonces, paiement factice conditionné, app:user:create et tâches planifiées
```
