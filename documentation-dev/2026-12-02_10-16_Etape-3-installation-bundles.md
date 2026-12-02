# Étape 3 — Installation des bundles

- **Date** : 2026-12-02 10:16
- **Branche** : feature/03-bundles

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | Orchestration, diagnostic de la branche, rédaction de la fiche, mise à jour de `PLAN.md` et de la mémoire |
| dev-symfony | sonnet | 1ʳᵉ tentative : arrêt avant toute installation, car la branche ne contenait pas le squelette Symfony |
| dev-symfony | sonnet | Reprise après correction de la branche : bundles installés et configuration minimale en place — OK |
| verificateur | haiku | Lints, PHPUnit et `cache:clear` (dev et test) — OK |

**Échecs et reprises** :
- `feature/03-bundles` avait été créée avant le commit du squelette sur `main` (`bdf2425`). Le seul commit de la branche, « Step 3 », ne contenait que des fichiers `assets/vendor/`.
- L'utilisatrice a recréé la branche à partir de `main`, puis `dev-symfony` a été relancé avec le même périmètre.

## Fichier(s) modifié(s)

- `composer.json` — modifié
- `composer.lock` — modifié
- `symfony.lock` — modifié
- `config/bundles.php` — modifié (Vich et Liip ajoutés à la main, car leurs recettes contrib ont été ignorées)
- `config/reference.php` — modifié (réécrit par Flex)
- `importmap.php` — modifié (recette ux-live-component)
- `assets/controllers.json` — modifié (recette ux-live-component)
- `phpunit.dist.xml` — modifié (extension Foundry)
- `.gitignore` — modifié (`/public/uploads/*` sauf `.gitkeep`, `/public/media/cache/`)
- `config/packages/vich_uploader.yaml` — créé
- `config/packages/liip_imagine.yaml` — créé
- `config/packages/twig_component.yaml` — créé (recette)
- `config/packages/workflow.yaml` — créé (recette, vide)
- `config/packages/zenstruck_foundry.yaml` — créé (recette)
- `config/routes/liip_imagine.yaml` — créé
- `config/routes/easyadmin.yaml` — créé (recette)
- `config/routes/ux_live_component.yaml` — créé (recette)
- `public/uploads/products/.gitkeep` — créé
- `src/DataFixtures/AppFixtures.php` — créé (recette, exemple ; `strict_types` ajouté)
- `src/Story/AppStory.php` — créé (recette, exemple ; `strict_types` ajouté)
- `PLAN.md` — modifié (étape 3 cochée)
- `.claude/MEMORY.md` — modifié

## Résumé des changements

Versions installées :

| Paquet | Version |
|---|---|
| vich/uploader-bundle | v3.0.0 |
| liip/imagine-bundle | 2.19.0 |
| easycorp/easyadmin-bundle | v5.10.4 |
| symfony/ux-twig-component | v3.8.0 |
| symfony/ux-live-component | v3.8.1 |
| symfony/ux-turbo | v3.8.0 (déjà présent avec `webapp`) |
| symfony/workflow | v7.4.24 |
| doctrine/doctrine-fixtures-bundle (dev) | 4.3.1 |
| zenstruck/foundry (dev) | v2.17.1 |

- **Vich** : driver ORM et mapping `products` :
  - `upload_destination` : `public/uploads/products` ;
  - `uri_prefix` : `/uploads/products` ;
  - namer : `SmartUniqueNamer`.
- **Liip** : driver `gd`, avec deux filter sets :
  - `product_thumb` : 300×300, outbound ;
  - `product_detail` : 800×800, inset.
  - Les routes `liip_imagine_filter` sont importées.
- Les recettes de Vich et Liip (recipes-contrib) n'ont pas été appliquées. Leur configuration est donc maintenue à la main.
- Hors périmètre, rien n'a été créé :
  - entités : étape 4 ;
  - factories : étape 5 ;
  - `order_process` : étape 9, `workflow.yaml` reste vide ;
  - Dashboard EasyAdmin : étape 11.
- `extra.symfony.docker=false` est conservé et `compose.yaml` n'a pas été modifié.

## Raison

Étape 3 de `PLAN.md` : mettre en place la stack applicative (upload, miniatures, back-office, Symfony UX, workflow, données de démo) avant le modèle de données de l'étape 4.

## Vérification

Verdict de `verificateur` : **OK**.
- `lint:container`, `lint:twig` (1 fichier) et `lint:yaml` (32 fichiers) passent.
- `cache:clear` passe en env dev et en env test.
- PHPUnit 13.4.8 répond « No tests executed », car il n'y a encore aucun test.
- `http://localhost:8000` renvoie 404, ce qui est attendu tant qu'il n'y a aucune route.

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise, À faire.

## Message de commit proposé

```
feat: installer les bundles Vich, Liip, EasyAdmin 5, Symfony UX, Workflow, Fixtures et Foundry

- Vich : mapping products vers public/uploads/products (SmartUniqueNamer)
- Liip : driver gd, filter sets product_thumb et product_detail
- Recettes contrib Vich/Liip non appliquées : configuration écrite à la main
- .gitignore : uploads et cache des miniatures ignorés

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>
```
