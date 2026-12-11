# Faux positif gitleaks dans la CI

- **Date** : 2026-12-11 11:58
- **Branche** : feature/13-ci-preprod

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (claude-opus-5-5) | Reproduction locale du job « Détection de secrets (gitleaks) » avec l'image épinglée de la CI, correction, rédaction de la fiche |
| verificateur | haiku (claude-haiku-5-5) | OK — 611 tests (1963 assertions), cs-check, PHPStan, lints container/Twig/YAML |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `.gitleaksignore` — créé
- `tests/Unit/AppSecretGuardSubscriberTest.php` — modifié

## Résumé des changements

- Le job `secrets` de `.github/workflows/ci.yml` échouait (push et pull request) : 1 fuite `generic-api-key` dans `tests/Unit/AppSecretGuardSubscriberTest.php` ligne 22, commit `62065e3`.
- Il s'agit de la constante `BON_SECRET`, valeur factice de test (`0123456789abcdef` × 4) : faux positif.
- `.gitleaksignore` : empreinte de ce résultat dans l'historique (commit `62065e3`, non réécrit).
- Commentaire `// gitleaks:allow` sur la ligne, pour les analyses suivantes.

## Raison

Faire passer la CI de l'étape 13 sans désactiver la détection de secrets ni réécrire l'historique.

## Vérification

`verificateur` : **OK**. gitleaks relancé en local (même image) : `no leaks found`.

## Mémoire

Inchangé.

## Message de commit proposé

```
fix(ci): faux positif gitleaks sur le secret factice du test AppSecretGuardSubscriber
```
