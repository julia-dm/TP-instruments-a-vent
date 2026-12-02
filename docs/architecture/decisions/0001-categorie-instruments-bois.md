# 0001 — Classement des produits par une entité `Category` (instruments à vent de la famille des bois)

- **Date :** 2026-12-02
- **Statut :** acceptée
- **Étape :** 4 (modèle de données), branche `feature/04-datas-model`

## Contexte

Le catalogue porte sur les instruments à vent (décision du 2026-12-01). Il fallait décider :

1. comment classer les produits (rien, une enum PHP, une entité, une arborescence, des étiquettes) ;
2. quelles sous-familles couvrir (bois, cuivres, autres).

L'utilisateur a tranché le 2026-12-02 :

- classement par une **entité `Category`**, gérable dans EasyAdmin, reliée à `Product` en ManyToOne ;
- sous-famille couverte : **les bois uniquement**. Pas de cuivres, pas d'accessoires.

## Décision

- Entité `App\Entity\Category`, **liste plate** (pas de catégorie parente), une catégorie = un **type d'instrument** de la famille des bois.
- `Product.category` : ManyToOne **obligatoire** (`nullable: false`), `ON DELETE RESTRICT` : on ne peut pas supprimer une catégorie qui contient encore des produits.
- Clé primaire **entière auto-incrémentée** (`INT UNSIGNED`). Ce n'est pas un UUIDv7 : la catégorie n'apparaît jamais par son identifiant dans une URL, mais par son **slug** (unique). CLAUDE.md §4.1 n'impose l'UUIDv7 qu'à `Product`, `Order` et `User`.
- Champs : `name` (unique), `slug` (unique, `^[a-z0-9]+(?:-[a-z0-9]+)*$`), `description` (facultative), `position` (ordre d'affichage dans les menus, du plus aigu au plus grave plutôt que l'ordre alphabétique).
- Le slug est saisi, pas calculé par un écouteur Doctrine. Il est rempli par le `SlugField` d'EasyAdmin (étape 11) et par les factories Foundry (étape 5).
- Les catégories sont des **données** (fixtures de l'étape 5, puis EasyAdmin), pas du code. Granularité proposée pour les données de démo (6 catégories) :

| position | name | slug | contenu indicatif |
|---|---|---|---|
| 10 | Flûtes traversières | `flutes-traversieres` | flûtes en ut, piccolos, flûtes alto et basse |
| 20 | Flûtes à bec | `flutes-a-bec` | sopranino à basse |
| 30 | Clarinettes | `clarinettes` | si bémol, la, mi bémol, clarinette basse |
| 40 | Hautbois | `hautbois` | hautbois, hautbois d'amour, cor anglais |
| 50 | Bassons | `bassons` | bassons, contrebassons |
| 60 | Saxophones | `saxophones` | soprano, alto, ténor, baryton |

Le saxophone a un corps en laiton mais produit le son par une anche : il est classé parmi les bois, ce qui est l'usage courant.

## Alternatives écartées

- **Enum PHP `InstrumentType`** : impossible à gérer dans EasyAdmin sans déploiement, et pas de description ni de slug éditables.
- **Arborescence (catégorie parente, auto-référence)** : inutile pour 6 types de la même sous-famille. Elle compliquerait les requêtes, les menus et EasyAdmin. On pourra l'ajouter par une migration si les cuivres arrivent un jour (colonne `parent_id` nullable).
- **Étiquettes en ManyToMany** : un instrument a un seul type. Plusieurs catégories brouilleraient la navigation.
- **UUIDv7 comme clé de `Category`** : rien à protéger (le slug est déjà public), et une clé entière est plus lisible en base et dans EasyAdmin.

## Conséquences

- Le catalogue (étape 6) filtre par `/catalogue/{slug}` (à confirmer à l'étape 6). Le slug est unique et indexé.
- Supprimer une catégorie demande d'abord de réaffecter ses produits (erreur SQL d'intégrité, à traduire en message lisible dans EasyAdmin à l'étape 11).
- Les factories et fixtures de l'étape 5 ne créent **que** ces types de bois : aucun cuivre, aucun accessoire.
- Ajouter une sous-famille plus tard (cuivres, par exemple) serait une nouvelle décision produit, qui ferait sans doute revoir cet ADR (arborescence).
