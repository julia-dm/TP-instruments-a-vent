# Ajout rapide au panier sur les cartes produit

- **Date** : 2026-12-08 15:51
- **Branche** : feature/styles

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Constat : les cartes n'avaient aucun contrôle d'ajout, le seul « + » est le pas à pas du panier. Cadrage (variante compacte du LiveComponent existant), rédaction de la fiche |
| dev-symfony | sonnet | Variante compacte d'`AddToCartButtonComponent`, `CartService::getQuantityOf()`, CSS, pas à pas du panier restylé, 6 tests ; 538 tests verts |
| verificateur | haiku | cache:clear, lint:container, lint:twig (25), lint:yaml (33), PHPStan, cs-check, PHPUnit (538), contrôles statiques, absence de `fetch(`, contrôles HTTP : OK (codes de sortie réels) |

**Échecs et reprises** : aucun. Une URL erronée dans un test de l'agent a été corrigée avant l'exécution finale.

## Fichier(s) modifié(s)

- `src/Service/CartService.php` — modifié
- `src/Twig/Components/AddToCartButtonComponent.php` — modifié
- `templates/components/AddToCartButtonComponent.html.twig` — modifié
- `templates/catalogue/_card.html.twig` — modifié
- `templates/components/CartLiveComponent.html.twig` — modifié
- `assets/styles/app.css` — modifié
- `tests/Functional/Components/AjoutRapideTest.php` — créé

## Résumé des changements

- Variante compacte du LiveComponent (`:compact="true"`) placée dans un pied de carte aligné en bas (`margin-top: auto`), sur le catalogue et l'accueil. La fiche produit garde la variante complète (champ quantité, « Ajouter au panier »).
- Le bouton fait 2,5 rem, avec une icône de sac en SVG inline, le libellé « Ajouter » et un `aria-label` explicite. Il a un contour obsidienne et un fond laiton au survol, un `:focus-visible` laiton, et `data-loading="addAttribute(disabled)"`.
- Confirmation « ✓ Ajouté » pendant 3 s, sans JS. La LiveProp `addedCount` alterne les classes `is-added-a` et `is-added-b` pour relancer l'animation CSS. Avec `prefers-reduced-motion`, il n'y a pas d'animation.
- États désactivés :
  - « Rupture » : produit inactif ou stock ≤ 0 ;
  - « Maximum atteint » : la ligne du panier vaut `min(stock, 10)`, lu par `CartService::getQuantityOf()` depuis la session, sans SQL.
- Messages `Capped` et `Unavailable` affichés en petit sous le bouton. « Ajouté au panier. » est annoncé aux lecteurs d'écran.
- Le badge de stock de la carte est conservé.
- Pas à pas « − / + » du panier : boutons carrés fins (classe `qty-step`), textes et attributs inchangés.
- Ni `fetch()`, ni contrôleur Stimulus, ni dépendance ajoutés.

## Raison

Demande de l'utilisatrice : un ajout rapide raffiné sur les cartes produit.

## Vérification

`verificateur` : OK, codes de sortie réels à 0. lint:container ; lint:twig (25) ; lint:yaml (33) ; PHPStan niveau 8 (sans erreur) ; cs-check (0/152). PHPUnit : 538 tests / 1539 assertions.

Contrôles HTTP : `/`, `/catalogue` (cartes avec `btn-quick`) et une fiche produit (champ quantité et « Ajouter au panier » présents, pas de variante compacte) répondent 200.

## Points ouverts

- Animation et rendu non contrôlés dans un navigateur.
- La variante complète de la fiche produit n'affiche pas l'état « Maximum atteint ».

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » mis à jour.

## Message de commit proposé

```
feat: ajout rapide au panier sur les cartes produit (variante compacte du composant Live) et restyle du pas à pas de quantité
```
