# Correction : la CSP bloquait tout le JavaScript (ajout au panier impossible)

- **Date** : 2026-12-15 20:41
- **Branche** : prepaToDev

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | vidage du cache, diagnostic (aucun POST vers `/_components`, importmap contenant des URL `data:`, en-tête CSP bloquant émis en dev), orchestration, rédaction de la fiche |
| dev-symfony | sonnet | CSS chargées par `<link>`, `enforce` déplacé dans `when@prod` / `when@test`, assertions ajoutées au test CSP — OK |
| verificateur | haiku | tests, linters, PHPStan, cs-check — OK |

**Échecs et reprises** : `dev-symfony` a tronqué `nelmio_security.yaml` avec un premier script, puis l'a réécrit en entier (contenu relu par la session principale et vérifié par `debug:config` dans les trois environnements).

## Fichier(s) modifié(s)

- `assets/app.js` — modifié
- `assets/controllers.json` — modifié
- `templates/base.html.twig` — modifié
- `config/packages/nelmio_security.yaml` — modifié
- `tests/Functional/ContentSecurityPolicyTest.php` — modifié
- `documentation-dev/2026-12-15_20-41_CSP-bloquait-le-JavaScript-panier.md` — créé

## Résumé des changements

- Plus aucune feuille CSS importée depuis le JS : `import './styles/app.css'` retiré de `app.js`, autoimport de `live.min.css` passé à `false` ; les deux feuilles sont chargées par des `<link rel="stylesheet">` dans `base.html.twig`.
- Politique bloquante (`enforce`) sortie de la configuration de base et définie dans `when@prod` et `when@test` ; `when@dev` ne garde que `report` (seul l'en-tête `Content-Security-Policy-Report-Only` en dev).
- `ContentSecurityPolicyTest` : échoue si le HTML rendu contient une URL `data:application/javascript` (entrée d'importmap).

## Raison

AssetMapper rend chaque CSS importée depuis le JS comme une entrée d'importmap `data:application/javascript,`. La CSP (`script-src 'self'` + nonce, depuis l'étape 13) bloque ces URL, ce qui fait échouer tout le graphe de modules : Stimulus, composants Live (ajout au panier), Turbo et bascule de thème étaient inopérants, en dev comme en préprod/prod. En dev, `enforce: ~` dans `when@dev` ne vidait pas le nœud fusionné : la politique bloquante s'appliquait en plus du Report-Only voulu. La correction garde une CSP stricte (ni `data:` ni `'unsafe-inline'` dans `script-src`).

## Vérification

Verdict de `verificateur` : OK — PHPUnit 611 tests (1991 assertions), `lint:container`, `lint:twig` (27 fichiers), `lint:yaml` (34 fichiers), PHPStan niveau 8 sans erreur, cs-check 0 fichier à corriger. Ajout au panier constaté en navigateur par l'utilisatrice (commit `ef7319f`). Non vérifié : en-tête CSP en préprod en marche.

## Mémoire

`.claude/MEMORY.md` mis à jour (décision Préproduction : règle CSS/CSP ; point de reprise).

## Message de commit proposé

```
fix: CSS chargées par <link> (plus d'URL data: dans l'importmap) et CSP dev en Report-Only seul
```
