# Étape 6 — Catalogue public

- **Date** : 2026-12-02 12:03
- **Branche** : feature/06-catalogue

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, rédaction de la fiche, mise à jour de la mémoire |
| dev-symfony | sonnet | Layout, catalogue paginé, filtre par catégorie, fiche produit, filtre Twig `price`, miniatures Liip ; pages testées par curl |
| verificateur | haiku | Lints conteneur, Twig et YAML OK ; PHPUnit exit 0 mais aucun test : verdict OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `templates/base.html.twig` — modifié
- `assets/styles/app.css` — modifié
- `assets/images/placeholder.svg` — créé
- `assets/controllers/hello_controller.js` — supprimé
- `src/Controller/CatalogueController.php` — créé
- `src/Dto/CatalogueQuery.php` — créé
- `src/Twig/PriceExtension.php` — créé
- `src/Twig/NavigationExtension.php` — créé
- `src/Repository/ProductRepository.php` — modifié
- `src/Repository/CategoryRepository.php` — modifié
- `templates/catalogue/index.html.twig` — créé
- `templates/catalogue/_card.html.twig` — créé
- `templates/catalogue/show.html.twig` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Layout Twig (AssetMapper, CSS maison responsive) : en-tête « Souffle & Anche », navigation des catégories (`nav_categories()`), messages flash, pied de page.
- `/` redirige (302) vers `/catalogue`. Le catalogue liste les produits actifs, 12 par page. La page est lue par `#[MapQueryString]` dans le DTO `CatalogueQuery`. Une page hors bornes renvoie 404.
- `/catalogue/{slug}` filtre par catégorie (`#[MapEntity]` sur le slug).
- `/produit/{id}` : requirement UUID et `#[MapEntity]`. Un produit inactif ou introuvable renvoie 404. Emplacement commenté pour le futur bouton panier.
- Requêtes dans les repositories (`findActivePaginated` avec jointure sur la catégorie, `findAllOrdered`). Le contrôleur ne contient aucun DQL.
- Le filtre Twig `price` affiche les centimes en euros (1999 → « 19,99 € ») en arithmétique entière.
- Miniatures Liip `product_thumb` et `product_detail` générées (200 image/jpeg), avec une image de substitution quand le produit n'a pas d'image.

## Raison

Étape 6 de `PLAN.md` : vitrine publique du catalogue, préalable au panier (étape 8).

## Vérification

Verdict de `verificateur` : **OK**. Lints conteneur, Twig et YAML OK. PHPUnit ne trouve encore aucun test : la vérification reste statique, complétée par les tests curl de `dev-symfony` (200, 302 et 404 attendus sur toutes les routes).

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » mis à jour. `PLAN.md` : cases de l’étape 6 cochées.

## Message de commit proposé

```
feat: catalogue public (liste paginée, filtre par catégorie, fiche produit, filtre price)
```
