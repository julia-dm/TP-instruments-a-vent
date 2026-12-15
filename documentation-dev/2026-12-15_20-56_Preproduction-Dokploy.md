# Préparation de la préproduction sur Dokploy (https://julia.cf2m.tech)

- **Date** : 2026-12-15 20:56
- **Branche** : prepaToDev

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | inventaire de la préprod locale, orchestration, relecture de la fiche, rédaction de cette fiche |
| web-fetch | sonnet | lecture de la documentation officielle Dokploy (Compose, domaines, volumes, certificats) — résumé factuel, points non documentés signalés |
| devops | sonnet | `compose.dokploy.yaml`, cible `web-dokploy`, modèle de variables, fiche `docs/devops/dokploy-preprod.md`, test local de la stack — OK |
| verificateur | haiku | `config -q` des deux compose, linters, PHPUnit — OK |

**Échecs et reprises** : domaine saisi d'abord « juilia.cf2m.tech » (faute de frappe signalée par l'utilisatrice), corrigé en `julia.cf2m.tech` par message à `devops` en cours de mission ; aucune occurrence de « juilia » restante.

## Fichier(s) modifié(s)

- `compose.dokploy.yaml` — créé (déjà commité dans `5d09aa0`)
- `.env.dokploy.dist` — créé (déjà commité dans `5d09aa0`)
- `docker/nginx/dokploy-hsts.conf.template` — créé (déjà commité dans `5d09aa0`)
- `docker/php/Dockerfile` — modifié (déjà commité dans `5d09aa0`)
- `.dockerignore` — modifié (déjà commité dans `5d09aa0`)
- `docs/devops/dokploy-preprod.md` — créé
- `docs/devops/vps-preprod.md` — modifié
- `documentation-dev/2026-12-15_20-56_Preproduction-Dokploy.md` — créé

## Résumé des changements

- `compose.dokploy.yaml` : sans Caddy (Traefik de Dokploy, Let's Encrypt) ; `nginx` en `expose 8080` (service à déclarer dans l'onglet Domains), aucun `ports:`, pas de sous-réseau fixe ; service `migrate` ponctuel dont `php`/`worker`/`scheduler` dépendent (`service_completed_successfully`) : migrations à chaque déploiement ; `seed` en profil `demo` avec garde-fou `SEED_CONFIRM=wipe-database` ; `mailer` en `expose 8025` (second domaine optionnel) ; durcissement conservé ; volumes nommés.
- Cible Docker `web-dokploy` : gabarit `envsubst` dérivé de `preprod.conf` (`NGINX_SERVER_NAME`, `PHP_FPM_HOST`, `HSTS_MAX_AGE`), rendu dans un tmpfs (compatible `read_only` et non-root) ; HSTS posé par nginx ; alias réseau `souffle-php-fpm` pour `php`.
- Proxys de confiance : `SYMFONY_TRUSTED_PROXIES=REMOTE_ADDR` (php-fpm ne voit que nginx), nginx transmet les `X-Forwarded-*` de Traefik ; risque résiduel documenté (conteneur tiers sur `dokploy-network`).
- Fiche pas à pas `docs/devops/dokploy-preprod.md` (prérequis DNS, application Compose, variables, domaine, déploiement, premier admin ou démo, vérifications, mises à jour, sauvegardes, retour arrière, liste de contrôle, différences avec la préprod locale) ; lien ajouté dans `vps-preprod.md`.

## Raison

Déployer la préproduction de démo sur un serveur Dokploy à l'adresse https://julia.cf2m.tech, sans toucher à la préproduction locale Caddy (`compose.preprod.yaml`).

## Vérification

Verdict de `verificateur` : OK — `config -q` de `compose.dokploy.yaml` et `compose.preprod.yaml`, `lint:container`, `lint:twig`, `lint:yaml`, PHPUnit 611 tests (1991 assertions). `devops` a en plus démarré la stack Dokploy en local (`migrate` puis `php`/`nginx` sains, `/healthz` 200 avec le bon `Host` et 444 sinon, HSTS, CSP à nonces, `X-Forwarded-Proto` honoré, `X-Forwarded-Host` forgé → 400, `app:user:create --admin`, `seed` refusé sans confirmation), puis l'a supprimée. Non vérifié : déploiement réel sur Dokploy (labels Traefik, Let's Encrypt, conservation des guillemets de `SYMFONY_TRUSTED_HOSTS`), cookie `Secure`, Mailpit par second domaine, e-mail de commande de bout en bout, chemin SSH du compose cloné.

## Mémoire

`.claude/MEMORY.md` mis à jour (point de reprise, décision Préproduction Dokploy).

## Message de commit proposé

```
docs(devops): fiche de mise en préproduction sur Dokploy (julia.cf2m.tech)
```
