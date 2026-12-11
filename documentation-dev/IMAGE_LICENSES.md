# Licences des images (vérification de conformité)

Liste complète des photographies utilisées par la boutique, avec leur source exacte et la licence **vérifiée en direct** auprès de l'API Wikimedia Commons.

- **Date de vérification** : 2026-12-08
- **Méthode** :
  - requête `action=query&prop=imageinfo&iiprop=url|extmetadata` sur `https://commons.wikimedia.org/w/api.php` pour les 38 fichiers ;
  - lecture de `LicenseShortName`, `License`, `LicenseUrl` et `Restrictions` ;
  - contrôle croisé avec le disque : chaque fichier listé existe, et aucun fichier présent n'est absent de la liste.
- **Résultat** : 38 fichiers, dont **37 en CC0 1.0** (dédicace au domaine public) et **1 dans le domaine public** (œuvre du gouvernement fédéral américain). **Aucune restriction** déclarée par Commons, **aucun filigrane** ni texte incrusté : chaque image a été regardée lors de son intégration, et `saxophone-5.jpg` et `basson-5.jpg` ont été revues le 2026-12-08. Les seules inscriptions visibles sont les marques gravées par le facteur sur l'instrument lui-même (pavillons de saxophone, estampilles de basson), qui font partie de l'objet photographié.
- **Attribution** : non requise (CC0 et domaine public). Crédit de courtoisie : The Metropolitan Museum of Art (Open Access), et William J. Clinton Presidential Library pour `saxophone-5.jpg`.
- **Transformations** : redimensionnement, marges prolongeant le fond, réencodage JPEG avec suppression des EXIF (détail dans `docs/credits-images.md`).
- **Emplacements** :
  - produits : `public/uploads/products/` (mapping Vich `products`, miniatures Liip `product_thumb` et `product_detail`), affectés dans `src/Story/AppStory.php` ;
  - accueil : `assets/images/home/` (AssetMapper).
- Aucune image issue de Pexels ou d'Unsplash n'est utilisée.

## Audit par instrument (2026-12-08)

Contrôle exhaustif des 36 instruments :

- **Fixtures et base** : correspondance exacte entre `AppStory::CATALOGUE` et la table `product` (noms et images).
- **Valeurs** : aucune image `NULL`, aucune image partagée.
- **Fichiers** : fichier présent et JPEG valide pour chaque instrument.
- **Miniatures** : `product_thumb` et `product_detail` en `200 image/jpeg`.
- **Fiches produit** : 35 fiches actives en 200, chacune affichant sa photo.
- **Lignes de commande** : les 23 images figées dans les lignes de commande (`order_item.product_image`) existent toutes.
- **Filigranes** : contrôle visuel des 36 photos sur une planche contact, sans filigrane, texte incrusté ni personne.

Résultat : **36/36 instruments avec une photo valide**, aucune photo à ajouter ni à remplacer.
Le périmètre du catalogue est limité aux bois (ADR 0001) : aucun cuivre (trompette, cor, trombone, tuba) n'existe en base ni dans les fixtures.

| Famille | Instrument | Image | Dimensions | Fiche | Statut |
|---|---|---|---|---|---|
| Flûtes traversières | Miyazawa PA-102 | `flute-traversiere-4.jpg` | 1600x1200 | fiche 200 | OK |
| Flûtes traversières | Pearl PF-505E | `flute-traversiere-6.jpg` | 1600x1200 | fiche 200 | OK |
| Flûtes traversières | Powell Sonare 801 | `flute-traversiere-3.jpg` | 1600x1600 | fiche 200 | OK |
| Flûtes traversières | Trevor James 10X | `flute-traversiere-5.jpg` | 1600x1200 | fiche 200 | OK |
| Flûtes traversières | Yamaha YFL-222 | `flute-traversiere.jpg` | 1600x1200 | fiche 200 | OK |
| Flûtes traversières | Yamaha YFL-372 | `flute-traversiere-2.jpg` | 1600x1200 | fiche 200 | OK |
| Flûtes à bec | Küng Studio alto | `flute-a-bec-4.jpg` | 1600x1600 | fiche 200 | OK |
| Flûtes à bec | Moeck Rondo alto | `flute-a-bec-3.jpg` | 1600x1600 | fiche 200 | OK |
| Flûtes à bec | Moeck Rottenburgh ténor | `flute-a-bec-6.jpg` | 1600x1200 | fiche 200 | OK |
| Flûtes à bec | Mollenhauer Denner ténor | `flute-a-bec-5.jpg` | 1600x1600 | fiche 200 | OK |
| Flûtes à bec | Mollenhauer Prima alto | `flute-a-bec.jpg` | 1600x1600 | fiche 200 | OK |
| Flûtes à bec | Yamaha YRS-24B soprano | `flute-a-bec-2.jpg` | 1600x1600 | fiche 200 | OK |
| Clarinettes | Buffet Crampon E11 | `clarinette-2.jpg` | 1600x1600 | fiche 200 | OK |
| Clarinettes | Buffet Crampon R13 en la | `clarinette-4.jpg` | 1600x1600 | fiche 200 | OK |
| Clarinettes | Buffet Crampon Tosca | `clarinette-3.jpg` | 1600x1600 | fiche 200 | OK |
| Clarinettes | Selmer Paris Signature | `clarinette.jpg` | 1600x1200 | fiche 200 | OK |
| Clarinettes | Yamaha YCL-255 | `clarinette-5.jpg` | 1600x1600 | fiche 200 | OK |
| Clarinettes | Yamaha YCL-450 | `clarinette-6.jpg` | 1181x1181 | fiche 200 | OK |
| Hautbois | Buffet Crampon BC4052 | `hautbois.jpg` | 1600x1600 | fiche 200 | OK |
| Hautbois | Fox 333 | `hautbois-2.jpg` | 1600x1600 | inactif | OK |
| Hautbois | Howarth S10 | `hautbois-5.jpg` | 1600x1600 | fiche 200 | OK |
| Hautbois | Loree Royal | `hautbois-3.jpg` | 1600x1600 | fiche 200 | OK |
| Hautbois | Marigaux M2 | `hautbois-4.jpg` | 1600x1600 | fiche 200 | OK |
| Hautbois | Yamaha YOB-241 | `hautbois-6.jpg` | 1600x1600 | fiche 200 | OK |
| Bassons | Fox Renard 220 | `basson-6.jpg` | 1600x1600 | fiche 200 | OK |
| Bassons | Fox Renard 240 | `basson-5.jpg` | 1600x1600 | fiche 200 | OK |
| Bassons | Heckel 9000 | `basson-3.jpg` | 1600x1600 | fiche 200 | OK |
| Bassons | Moosmann 222 | `basson-4.jpg` | 1600x1600 | fiche 200 | OK |
| Bassons | Schreiber WS 5016 | `basson.jpg` | 1600x1600 | fiche 200 | OK |
| Bassons | Yamaha YFG-811 | `basson-2.jpg` | 1600x1600 | fiche 200 | OK |
| Saxophones | Keilwerth SX90R baryton | `saxophone-6.jpg` | 1600x1600 | fiche 200 | OK |
| Saxophones | Selmer Paris Axos alto | `saxophone-2.jpg` | 1600x1600 | fiche 200 | OK |
| Saxophones | Selmer Paris Supreme alto | `saxophone-4.jpg` | 1171x1171 | fiche 200 | OK |
| Saxophones | Yamaha YAS-280 alto | `saxophone.jpg` | 1600x1600 | fiche 200 | OK |
| Saxophones | Yamaha YTS-480 ténor | `saxophone-5.jpg` | 1500x1500 | fiche 200 | OK |
| Saxophones | Yanagisawa A-WO1 alto | `saxophone-3.jpg` | 1600x1600 | fiche 200 | OK |

## Registre des licences

| Fichier | Emplacement | Utilisé par | Source exacte (page Commons) | Facteur (champ Artist) | Licence vérifiée | URL de la licence |
|---|---|---|---|---|---|---|
| `flute-traversiere.jpg` | `public/uploads/products/` | Yamaha YFL-222 | [File:Transverse Flute in E MET 209648.jpg](https://commons.wikimedia.org/wiki/File:Transverse_Flute_in_E_MET_209648.jpg) | non renseigné (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `flute-traversiere-2.jpg` | `public/uploads/products/` | Yamaha YFL-372 | [File:Transverse Flute MET DP168857.jpg](https://commons.wikimedia.org/wiki/File:Transverse_Flute_MET_DP168857.jpg) | Garion (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `flute-a-bec.jpg` | `public/uploads/products/` | Mollenhauer Prima alto | [File:Alto Recorder in F MET 152456.jpg](https://commons.wikimedia.org/wiki/File:Alto_Recorder_in_F_MET_152456.jpg) | non renseigné (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `flute-a-bec-2.jpg` | `public/uploads/products/` | Yamaha YRS-24B soprano | [File:Soprano Recorder in B MET DP105123.jpg](https://commons.wikimedia.org/wiki/File:Soprano_Recorder_in_B_MET_DP105123.jpg) | Thomas Coenraet Boekhout (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `clarinette.jpg` | `public/uploads/products/` | Selmer Paris Signature | [File:Clarinet in B-flat MET DP302568.jpg](https://commons.wikimedia.org/wiki/File:Clarinet_in_B-flat_MET_DP302568.jpg) | Charles-Joseph Sax (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `clarinette-2.jpg` | `public/uploads/products/` | Buffet Crampon E11 | [File:Clarinet in B-flat MET 219947.jpg](https://commons.wikimedia.org/wiki/File:Clarinet_in_B-flat_MET_219947.jpg) | Gautrot aîné (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `hautbois.jpg` | `public/uploads/products/` | Buffet Crampon BC4052 | [File:Oboe MET DP158081.jpg](https://commons.wikimedia.org/wiki/File:Oboe_MET_DP158081.jpg) | non renseigné (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `hautbois-2.jpg` | `public/uploads/products/` | Fox 333 (inactif) | [File:Oboe MET DP218080.jpg](https://commons.wikimedia.org/wiki/File:Oboe_MET_DP218080.jpg) | Henri Brod (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `basson.jpg` | `public/uploads/products/` | Schreiber WS 5016 | [File:Bassoon MET DP218094.jpg](https://commons.wikimedia.org/wiki/File:Bassoon_MET_DP218094.jpg) | Giosue Esposito (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `basson-2.jpg` | `public/uploads/products/` | Yamaha YFG-811 | [File:Bassoon MET DP223010.jpg](https://commons.wikimedia.org/wiki/File:Bassoon_MET_DP223010.jpg) | Frederic Triebert (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `saxophone.jpg` | `public/uploads/products/` | Yamaha YAS-280 alto | [File:Alto Saxophone MET C5421 89.4.2170.jpg](https://commons.wikimedia.org/wiki/File:Alto_Saxophone_MET_C5421_89.4.2170.jpg) | Arsène-Zoé Lecomte & Cie (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `saxophone-2.jpg` | `public/uploads/products/` | Selmer Paris Axos alto | [File:Alto saxophone in E-flat MET DP331001.jpg](https://commons.wikimedia.org/wiki/File:Alto_saxophone_in_E-flat_MET_DP331001.jpg) | Adolphe Sax (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `flute-traversiere-3.jpg` | `public/uploads/products/` | Powell Sonare 801 | [File:Alto Flute MET DP158085.jpg](https://commons.wikimedia.org/wiki/File:Alto_Flute_MET_DP158085.jpg) | Boehm & Mendler (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `flute-traversiere-4.jpg` | `public/uploads/products/` | Miyazawa PA-102 | [File:Flute MET DP703879.jpg](https://commons.wikimedia.org/wiki/File:Flute_MET_DP703879.jpg) | Charles Monzani (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `flute-traversiere-5.jpg` | `public/uploads/products/` | Trevor James 10X | [File:Flute MET 203637.jpg](https://commons.wikimedia.org/wiki/File:Flute_MET_203637.jpg) | non renseigné (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `flute-traversiere-6.jpg` | `public/uploads/products/` | Pearl PF-505E | [File:Flute MET 209455.jpg](https://commons.wikimedia.org/wiki/File:Flute_MET_209455.jpg) | Alfred G. Badger (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `flute-a-bec-3.jpg` | `public/uploads/products/` | Moeck Rondo alto | [File:Alto Recorder in F MET DP318718.jpg](https://commons.wikimedia.org/wiki/File:Alto_Recorder_in_F_MET_DP318718.jpg) | Johann Benedikt Gahn (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `flute-a-bec-4.jpg` | `public/uploads/products/` | Küng Studio alto | [File:Alto Recorder MET 207640.jpg](https://commons.wikimedia.org/wiki/File:Alto_Recorder_MET_207640.jpg) | Joseph Bradbury (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `flute-a-bec-5.jpg` | `public/uploads/products/` | Mollenhauer Denner ténor | [File:Tenor Recorder MET DP232755.jpg](https://commons.wikimedia.org/wiki/File:Tenor_Recorder_MET_DP232755.jpg) | Bassano (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `flute-a-bec-6.jpg` | `public/uploads/products/` | Moeck Rottenburgh ténor | [File:Tenor Recorder MET DP302656.jpg](https://commons.wikimedia.org/wiki/File:Tenor_Recorder_MET_DP302656.jpg) | Bassano (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `clarinette-3.jpg` | `public/uploads/products/` | Buffet Crampon Tosca | [File:Clarinet in C MET 262381.jpg](https://commons.wikimedia.org/wiki/File:Clarinet_in_C_MET_262381.jpg) | Graves & Company (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `clarinette-4.jpg` | `public/uploads/products/` | Buffet Crampon R13 en la | [File:Clarinet in D MET DP232753.jpg](https://commons.wikimedia.org/wiki/File:Clarinet_in_D_MET_DP232753.jpg) | non renseigné (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `clarinette-5.jpg` | `public/uploads/products/` | Yamaha YCL-255 | [File:Clarinet in D MET DT200634.jpg](https://commons.wikimedia.org/wiki/File:Clarinet_in_D_MET_DT200634.jpg) | Astor & Co. (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `clarinette-6.jpg` | `public/uploads/products/` | Yamaha YCL-450 | [File:Clarinet in E-flat MET DT8805a.jpg](https://commons.wikimedia.org/wiki/File:Clarinet_in_E-flat_MET_DT8805a.jpg) | Theodore Berteling (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `hautbois-3.jpg` | `public/uploads/products/` | Loree Royal | [File:Oboe MET DP218074.jpg](https://commons.wikimedia.org/wiki/File:Oboe_MET_DP218074.jpg) | Theodore Berteling (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `hautbois-4.jpg` | `public/uploads/products/` | Marigaux M2 | [File:Oboe MET DP220270.jpg](https://commons.wikimedia.org/wiki/File:Oboe_MET_DP220270.jpg) | Theodore Berteling (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `hautbois-5.jpg` | `public/uploads/products/` | Howarth S10 | [File:Oboe MET DP218076.jpg](https://commons.wikimedia.org/wiki/File:Oboe_MET_DP218076.jpg) | Castel (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `hautbois-6.jpg` | `public/uploads/products/` | Yamaha YOB-241 | [File:Oboe MET DP218087.jpg](https://commons.wikimedia.org/wiki/File:Oboe_MET_DP218087.jpg) | Johann Heinrich Grenser (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `basson-3.jpg` | `public/uploads/products/` | Heckel 9000 | [File:Bassoon MET DP148801.jpg](https://commons.wikimedia.org/wiki/File:Bassoon_MET_DP148801.jpg) | Carl August Schaufler (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `basson-4.jpg` | `public/uploads/products/` | Moosmann 222 | [File:Bassoon MET DP222236.jpg](https://commons.wikimedia.org/wiki/File:Bassoon_MET_DP222236.jpg) | Giosue Esposito (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `basson-5.jpg` | `public/uploads/products/` | Fox Renard 240 | [File:Bassoon in C MET DP302640.jpg](https://commons.wikimedia.org/wiki/File:Bassoon_in_C_MET_DP302640.jpg) | Jean-Jacques Baumann, C.H. Felix (facteurs) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `basson-6.jpg` | `public/uploads/products/` | Fox Renard 220 | [File:Bassoon in C MET DP218100.jpg](https://commons.wikimedia.org/wiki/File:Bassoon_in_C_MET_DP218100.jpg) | atelier Jeanneret (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `saxophone-3.jpg` | `public/uploads/products/` | Yanagisawa A-WO1 alto | [File:Alto saxophone in E-flat MET DP338623.jpg](https://commons.wikimedia.org/wiki/File:Alto_saxophone_in_E-flat_MET_DP338623.jpg) | Adolphe Sax (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `saxophone-4.jpg` | `public/uploads/products/` | Selmer Paris Supreme alto | [File:Alto Saxophone MET 243598.jpg](https://commons.wikimedia.org/wiki/File:Alto_Saxophone_MET_243598.jpg) | Arsène-Zoé Lecomte & Cie (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `saxophone-5.jpg` | `public/uploads/products/` | Yamaha YTS-480 ténor | [File:Amati-Kraslice tenor saxophone.jpg](https://commons.wikimedia.org/wiki/File:Amati-Kraslice_tenor_saxophone.jpg) | William J. Clinton Presidential Library (photographie) | Domaine public | sans objet (domaine public) |
| `saxophone-6.jpg` | `public/uploads/products/` | Keilwerth SX90R baryton | [File:Bass saxophone MET.jpg](https://commons.wikimedia.org/wiki/File:Bass_saxophone_MET.jpg) | Elkhart Band Instrument Co. (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `hero.jpg` | `assets/images/home/` | Accueil, bandeau | [File:Oboe in C MET DP-13786-001.jpg](https://commons.wikimedia.org/wiki/File:Oboe_in_C_MET_DP-13786-001.jpg) | Jacob Denner (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
| `atelier.jpg` | `assets/images/home/` | Accueil, savoir-faire | [File:Alto saxophone in E-flat MET DP338625.jpg](https://commons.wikimedia.org/wiki/File:Alto_saxophone_in_E-flat_MET_DP338625.jpg) | Adolphe Sax (facteur) | CC0 1.0 | http://creativecommons.org/publicdomain/zero/1.0/deed.en |
