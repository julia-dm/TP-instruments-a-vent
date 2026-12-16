# Premier déploiement réel sur Dokploy : dépannage documenté

- **Date** : 2026-12-16 01:08
- **Branche** : fix/dokploy-env

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | analyse des journaux de déploiement transmis par l'utilisatrice (Mailpit, `migrate`, seed), consignes pas à pas, mémoire et fiche |
| redacteur-docs | haiku | fiche Dokploy enrichie : seed par SSH (§6) et nouvelle section « 13. Dépannage » |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `docs/devops/dokploy-preprod.md` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Premier déploiement réel réussi sur https://julia.cf2m.tech après la correction du Compose Path (fiche `2026-12-16_00-47_Dokploy-env-ecrase-au-build.md`).
- `No such image: axllent/mailpit:v1.34` : le tag existe sur Docker Hub ; échec de téléchargement passager, résolu par un redéploiement.
- `migrate` en `Exited (0)` : comportement normal d'un service ponctuel.
- Seed refusé (`DEMO_ADMIN_PASSWORD` vide) : le `.env` de Dokploy n'est écrit qu'au déploiement ; il faut Save puis Deploy après l'ajout des mots de passe de démo, ou les passer par `-e`.
- Ces quatre points sont désormais dans la fiche Dokploy (§6 et §13).

## Raison

Garder la trace des pièges du premier déploiement pour les suivants (demande de l'utilisatrice).

## Vérification

Sans objet (documentation uniquement).

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise.

## Message de commit proposé

```
docs: dépannage et seed par SSH de la préproduction Dokploy
```
