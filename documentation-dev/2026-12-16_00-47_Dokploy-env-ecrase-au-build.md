# Dokploy : le .env de l'orchestrateur écrasait celui de Symfony au build

- **Date** : 2026-12-16 00:47
- **Branche** : fix/dokploy-env

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | diagnostic du journal de build Dokploy, orchestration, rédaction de la fiche et de la mémoire |
| devops | sonnet | vérification dans le code source de Dokploy, déplacement du compose, garde-fou dans le Dockerfile, documentation, simulation locale du piège |
| verificateur | haiku | PHPUnit (611 tests, 1991 assertions), lint conteneur/Twig/YAML, `config -q` des composes Dokploy et préprod : OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `compose.dokploy.yaml` — supprimé (déplacé)
- `deploy/dokploy/compose.yaml` — créé
- `docker/php/Dockerfile` — modifié
- `.dockerignore` — modifié
- `.env.dokploy.dist` — modifié
- `docs/devops/dokploy-preprod.md` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Compose Dokploy déplacé dans `deploy/dokploy/compose.yaml` (`context: ../..`) ; `deploy` exclu du contexte de build.
- Garde-fou dans l'étape `build` du Dockerfile, avant `composer dump-env prod` : échec explicite si le `.env` du contexte n'a pas `DATABASE_URL=` ou si `APP_SECRET` n'y est pas vide.
- Fiche Dokploy : nouveau Compose Path `./deploy/dokploy/compose.yaml`, commande `seed` avec `--env-file deploy/dokploy/.env`, encadré sur le piège.

## Raison

Premier déploiement Dokploy en échec : `cache:warmup` → `Environment variable not found: "DATABASE_URL"`. Dokploy écrit les variables de l'onglet Environment dans `dirname(composePath)/.env` (vérifié dans `packages/server/src/utils/builders/compose.ts`). Avec le compose à la racine, ce fichier remplaçait le `.env` versionné de Symfony, était copié par `COPY . .`, et `composer dump-env prod` aurait figé `APP_SECRET` et `DB_PASSWORD` dans l'image.

## Vérification

`verificateur` : OK (611 tests, lint conteneur/Twig/YAML, `config -q` des composes Dokploy et préprod). Simulation locale par `devops` : build réussi avec le `.env` Dokploy dans `deploy/dokploy/`, échec propre du garde-fou avec un `.env` Dokploy à la racine. Non vérifié : déploiement réel sur Dokploy.

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise, Décisions (Préproduction Dokploy).

## Message de commit proposé

```
fix: déplacer le compose Dokploy dans deploy/dokploy/ et refuser un .env écrasé au build
```
