# Catalogue filtrable et page d'adresse de livraison en deux colonnes

- **Date** : 2026-12-08 15:09
- **Branche** : feature/styles

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Cadrage (pas de carnet d'adresses : ADR 0004 ; bois uniquement : ADR 0001), relecture du compte rendu, renvoi pour l'UX min > max, fiche |
| dev-symfony | sonnet | Filtres du catalogue (DTO, repository, gabarit, 30 tests), page de commande en deux colonnes ; 531 tests verts |
| dev-symfony | sonnet | Reprise : min > max affiche un message et l'état vide (200) au lieu d'une 404 ; 532 tests verts |
| verificateur | haiku | cache:clear, lint:container, lint:twig (25), lint:yaml, PHPStan, cs-check, PHPUnit, contrôles HTTP, codes de sortie réels : OK |

**Échecs et reprises** : une reprise. Dans la première version, une fourchette de prix inversée saisie dans le formulaire aboutissait à une 404 ; elle est désormais traitée comme une saisie utilisateur (message et état vide).

## Fichier(s) modifié(s)

- `src/Dto/CatalogueQuery.php` — modifié
- `src/Repository/ProductRepository.php` — modifié
- `src/Controller/CatalogueController.php` — modifié
- `templates/catalogue/index.html.twig` — modifié
- `templates/checkout/index.html.twig` — modifié
- `assets/styles/app.css` — modifié
- `tests/Functional/CatalogueFiltresTest.php` — créé
- `tests/Integration/ProductRepositoryFiltresTest.php` — créé

## Résumé des changements

- **Adresse de livraison** (gabarit uniquement : noms de champs, validation, CSRF et `data-*` inchangés) :
  - à gauche, une carte blanche avec les groupes « Destinataire » et « Adresse » (code postal et ville côte à côte), une aide sous chaque champ et le bouton en laiton ;
  - à droite, un récapitulatif collant à partir de 900 px (`.cart-table` et « Livraison gratuite » conservés) avec un badge « Livraison offerte » ;
  - une colonne sur mobile.
- **Catalogue filtrable** (paramètres GET validés dans `CatalogueQuery`) :
  - `prix_min` et `prix_max` en euros entiers, convertis en centimes `int`, entre 0 et 100 000 € ;
  - `dispo=1` pour « en stock uniquement » ;
  - `tri` : `pertinence`, `prix_asc`, `prix_desc` ou `nouveautes`, avec départage par id ;
  - la catégorie reste portée par la route `/catalogue/{slug}`.
- Interface du catalogue :
  - pastilles de catégorie qui conservent les filtres ;
  - formulaire GET sans JavaScript, repliable sur mobile en CSS pur ;
  - compteur de résultats ;
  - puces de filtres actifs retirables une à une ;
  - « Réinitialiser les filtres » ;
  - état vide « Aucun instrument ne correspond à ces critères. » avec bouton de réinitialisation ;
  - pagination qui conserve les filtres.
- Gestion des erreurs : une URL trafiquée (non numérique, décimal, négatif, tableau, valeur au-delà de la borne, tri inconnu) répond 404, comme `page`. min > max répond 200 avec le message « Le prix minimum est supérieur au prix maximum. » et l'état vide. Les champs de prix portent `type="number" min="0" max="100000" step="1"`.
- Repository : QueryBuilder à paramètres liés, produits actifs seulement, signature `findActivePaginated()` rétrocompatible.

## Raison

Demande de l'utilisatrice : une page d'adresse de livraison lisible, et un catalogue filtrable plutôt qu'un affichage de tous les produits.

## Vérification

`verificateur` : OK, avec les codes de sortie réels. cache:clear, lint:container, lint:twig (25), lint:yaml, cache:warmup, PHPStan niveau 8 (sans erreur) et cs-check (0/151) sortent à 0. PHPUnit : 532 tests / 1520 assertions.

Contrôles HTTP : filtres 200 ; état vide 200 ; min > max 200 avec message ; `tri=xxx` 404 ; `/commande` non connecté 302 vers la connexion.

## Points ouverts

- Pas de compteur par catégorie sur les pastilles.
- Rendu (repli mobile, récapitulatif collant) non contrôlé dans un navigateur.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » et « Décisions » mis à jour.

## Message de commit proposé

```
feat: catalogue filtrable (prix, disponibilité, tri) et page de commande en deux colonnes
```
