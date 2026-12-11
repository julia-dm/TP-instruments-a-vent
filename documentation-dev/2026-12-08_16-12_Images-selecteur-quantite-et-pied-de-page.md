# Vérification des images, sélecteur de quantité sur les cartes et pied de page en 4 rangées

- **Date** : 2026-12-08 16:12
- **Branche** : feature/styles

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Vérification des images des 36 produits (fichiers, miniatures Liip, `<img>` de l'accueil et des 3 pages du catalogue) : aucune image cassée. Contrôle du nombre de sélecteurs, fiche |
| dev-symfony | sonnet | Sélecteur « − n + » sur les cartes (LiveActions `increment`/`decrement`, `getRemainingQuantity()`), pied de page responsive, 10 tests ; 548 tests verts |
| verificateur | haiku | cache:clear, lint:container, lint:twig (25), lint:yaml (33), PHPStan, cs-check, PHPUnit (548), contrôles statiques, absence de `fetch(`, contrôles HTTP : OK (codes de sortie réels) |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `src/Twig/Components/AddToCartButtonComponent.php` — modifié
- `templates/components/AddToCartButtonComponent.html.twig` — modifié
- `assets/styles/app.css` — modifié
- `tests/Functional/Components/AjoutRapideTest.php` — modifié

## Résumé des changements

- **Images** : vérification seulement, sans changement.
  - Les 36 produits ont chacun une image distincte, présente dans `public/uploads/products/`.
  - Les miniatures `product_thumb` et `product_detail` sont servies en `200 image/jpeg`.
  - Les 37 `<img>` de l'accueil et du catalogue (35 produits actifs et 2 photos d'accueil) répondent 200, sans visuel de substitution.
  - Le repli `assets/images/placeholder.svg` est bien déclaré dans AssetMapper.
- **Sélecteur de quantité** (variante compacte uniquement) :
  - un groupe « − [n] + » (`role="group"`, `<output aria-live="polite">`) à côté du bouton « Ajouter », sur une ligne de 2,5 rem ;
  - bornes de 1 à `getRemainingQuantity()` = `max(0, min(stock, 10) − quantité au panier)` ;
  - `add()` ramène la quantité dans ces bornes ; `Range(1, 10)` refuse toujours les valeurs supérieures à 10 (422) ;
  - le sélecteur est masqué en « Rupture » et en « Maximum atteint » ;
  - les boutons aux bornes portent `aria-disabled`, sans `disabled`, pour respecter une assertion existante ; le serveur borne de toute façon la valeur ;
  - passage sur deux lignes sous 300 px de large.
- **Pied de page** : 4 colonnes à partir de 900 px. En dessous, 4 rangées pleine largeur séparées par un filet. CSS seul.
- Fiche produit inchangée.

## Raison

Demande de l'utilisatrice : images fiables sur toutes les cartes, quantité réglable depuis la carte et pied de page lisible sur mobile.

## Vérification

`verificateur` : OK, codes de sortie réels à 0. lint:container ; lint:twig (25) ; lint:yaml (33) ; PHPStan niveau 8 (sans erreur) ; cs-check (0/152). PHPUnit : 548 tests / 1557 assertions.

Contrôles HTTP : 12 sélecteurs sur les 12 cartes de `/catalogue`. La fiche produit n'a pas de sélecteur compact et garde « Ajouter au panier » et son champ quantité.

## Points ouverts

- Rendu non contrôlé dans un navigateur (hauteur des cartes, mobile, pied de page).

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » mis à jour.

## Message de commit proposé

```
feat: sélecteur de quantité sur les cartes produit et pied de page responsive en 4 rangées
```
