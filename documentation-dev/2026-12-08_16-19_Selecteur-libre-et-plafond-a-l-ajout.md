# Sélecteur de quantité libre sur les cartes, plafond appliqué à l'ajout

- **Date** : 2026-12-08 16:19
- **Branche** : feature/styles

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Cadrage (changement de comportement demandé, tests du contrat « Maximum atteint » à remplacer), rédaction de la fiche |
| dev-symfony | sonnet | Sélecteur libre de 1 à min(stock, 10), suppression de « Maximum atteint », `CartUpdate::added`, messages selon la cause, tests ; 552 tests verts |
| verificateur | haiku | cache:clear, lint:container, lint:twig, lint:yaml, PHPStan, cs-check, PHPUnit (552), contrôles statiques, aucune occurrence de « Maximum atteint » ni de `fetch(`, contrôles HTTP : OK (codes de sortie réels) |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `src/Dto/Cart/CartUpdate.php` — modifié
- `src/Service/CartService.php` — modifié
- `src/Twig/Components/AddToCartButtonComponent.php` — modifié
- `templates/components/AddToCartButtonComponent.html.twig` — modifié
- `tests/Functional/Components/AjoutRapideTest.php` — modifié
- `tests/Unit/CartServiceTest.php` — modifié
- `tests/Functional/Components/PanierComposantsTest.php` — modifié

## Résumé des changements

- Carte : le sélecteur va de 1 à `min(stock, 10)` sans tenir compte du panier. L'état « Maximum atteint » est supprimé. Seule la rupture désactive le bouton (« Rupture », sans sélecteur). Une valeur trafiquée est ramenée à la borne ; 11 reste refusé (422).
- Ajout : `CartService` plafonne toujours la ligne à `min(stock, 10)`. `CartUpdate::added` (0 par défaut) donne le nombre d'unités réellement ajoutées. Messages, affichés sans style d'erreur (LiveProp `messageIsNotice`) :
  - « Limite de 10 par article atteinte : quantité ajustée à 10 dans le panier. » ;
  - « Quantité limitée au stock disponible (n). » ;
  - « Cet article est déjà au maximum dans votre panier (n). ».
- « ✓ Ajouté » n'apparaît que si au moins une unité a été ajoutée.
- Panier : aucun changement de code. Diminution libre, augmentation plafonnée à `min(stock, 10)`, comportement vérifié par un test ajouté.
- Fiche produit inchangée.
- Code mort supprimé : `isMaxReached()`, `getRemainingQuantity()`, `getQuantityInCart()`, constructeur du composant. `CartService::getQuantityOf()` reste en place.
- Tests :
  - 4 tests de l'ancien contrat « Maximum atteint » supprimés ;
  - 7 tests du nouveau contrat dans `AjoutRapideTest` ;
  - +1 dans `CartServiceTest` (`added`) ;
  - +1 dans `PanierComposantsTest` (+ plafonné à 10, − libre).

## Raison

Demande de l'utilisatrice : ne pas bloquer le sélecteur des cartes à cause du contenu du panier, et appliquer la limite de 10 par ligne au moment de l'ajout ou de la mise à jour.

## Vérification

`verificateur` : OK, codes de sortie réels à 0. lint:container, lint:twig, lint:yaml, PHPStan niveau 8, cs-check. PHPUnit : 552 tests / 1574 assertions. Aucune occurrence de « Maximum atteint » dans `templates/` ni `src/`. `/catalogue` et une fiche produit répondent 200.

## Points ouverts

- Stock exactement égal à 10 : message « limite de 10 » (les deux causes coïncident).
- Rendu non contrôlé dans un navigateur.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » et « Décisions » mis à jour.

## Message de commit proposé

```
feat: sélecteur de quantité libre sur les cartes produit, plafond appliqué à l'ajout avec message selon la cause
```
