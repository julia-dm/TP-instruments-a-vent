# Crédits des images de démonstration

Les photographies des produits de démo (`public/uploads/products/`, 36 fichiers, une par produit) et les deux images de la page d'accueil (`assets/images/home/`) proviennent de **Wikimedia Commons**. Ce sont, pour presque toutes, des clichés de la collection d'instruments de musique du **Metropolitan Museum of Art** (New York), versés sur Commons dans le cadre de son programme *Open Access*, sous licence **CC0 1.0** (dédicace au domaine public : aucune attribution n'est exigée). Une seule photo (`saxophone-5.jpg`) est une œuvre du gouvernement fédéral américain (*Public domain*). Ce document garde la trace de provenance.

- Licence vérifiée par l'API de Commons (`extmetadata.LicenseShortName`) : **CC0** pour tous les fichiers, sauf `saxophone-5.jpg` (**Public domain**).
- Date de récupération : **2026-12-08** (les 12 premiers fichiers et les 26 suivants).
- La colonne « Auteur » indique le facteur de l'instrument tel que Commons le renseigne (le champ `Artist` de Commons désigne le fabricant, pas le photographe). Crédit photographique : The Metropolitan Museum of Art.
- Transformations appliquées (identiques pour les 36 photos de produits) : téléchargement de la version redimensionnée fournie par Commons (miniature de 1920 px, ou de 960 px quand l'original est plus petit que 1600 px ; aucun agrandissement), ajout de marges prolongeant le fond uni de la photo pour obtenir un format 4:3 (paysage) ou 1:1 (portrait) sans couper l'instrument, côté le plus long limité à 1600 px, réencodage JPEG qualité 85 avec GD (métadonnées EXIF supprimées). Pour les 24 photos ajoutées le 2026-12-08, un rognage de 8 px sur chaque bord précède l'ajout des marges (élimine liserés et bords de scan). Aucune retouche de couleur ni de contenu.
- Utilisation : chaque produit de `src/Story/AppStory.php` porte sa propre photo (5e élément du tuple de `CATALOGUE`). Il n'existe pas toujours de photo CC0 du modèle exact : ce sont des instruments de musée, parfois historiques ou d'un autre registre (voir « Remarque »).

| Fichier local | Page Commons (titre) | Auteur (facteur) | Licence | Dimensions d'origine | Dimensions finales | Remarque |
|---|---|---|---|---|---|---|
| `flute-traversiere.jpg` | [File:Transverse Flute in E MET 209648.jpg](https://commons.wikimedia.org/wiki/File:Transverse_Flute_in_E_MET_209648.jpg) | non renseigné (facteur) | CC0 | 1758x1239 | 1600x1200 | padding 4:3 |
| `flute-traversiere-2.jpg` | [File:Transverse Flute MET DP168857.jpg](https://commons.wikimedia.org/wiki/File:Transverse_Flute_MET_DP168857.jpg) | Garion (facteur) | CC0 | 4000x3000 | 1600x1200 | redimensionnement |
| `flute-a-bec.jpg` | [File:Alto Recorder in F MET 152456.jpg](https://commons.wikimedia.org/wiki/File:Alto_Recorder_in_F_MET_152456.jpg) | non renseigné (facteur) | CC0 | 1000x1864 | 1600x1600 | padding 1:1 |
| `flute-a-bec-2.jpg` | [File:Soprano Recorder in B MET DP105123.jpg](https://commons.wikimedia.org/wiki/File:Soprano_Recorder_in_B_MET_DP105123.jpg) | Thomas Coenraet Boekhout (facteur) | CC0 | 1176x1960 | 1600x1600 | padding 1:1 |
| `clarinette.jpg` | [File:Clarinet in B-flat MET DP302568.jpg](https://commons.wikimedia.org/wiki/File:Clarinet_in_B-flat_MET_DP302568.jpg) | Charles-Joseph Sax (facteur) | CC0 | 3927x2945 | 1600x1200 | redimensionnement |
| `clarinette-2.jpg` | [File:Clarinet in B-flat MET 219947.jpg](https://commons.wikimedia.org/wiki/File:Clarinet_in_B-flat_MET_219947.jpg) | Gautrot aîné (facteur) | CC0 | 1379x1821 | 1600x1600 | padding 1:1 |
| `hautbois.jpg` | [File:Oboe MET DP158081.jpg](https://commons.wikimedia.org/wiki/File:Oboe_MET_DP158081.jpg) | non renseigné (facteur) | CC0 | 3000x4000 | 1600x1600 | padding 1:1 |
| `hautbois-2.jpg` | [File:Oboe MET DP218080.jpg](https://commons.wikimedia.org/wiki/File:Oboe_MET_DP218080.jpg) | Henri Brod (facteur) | CC0 | 2731x4000 | 1600x1600 | padding 1:1 |
| `basson.jpg` | [File:Bassoon MET DP218094.jpg](https://commons.wikimedia.org/wiki/File:Bassoon_MET_DP218094.jpg) | Giosue Esposito (facteur) | CC0 | 2576x4000 | 1600x1600 | padding 1:1 |
| `basson-2.jpg` | [File:Bassoon MET DP223010.jpg](https://commons.wikimedia.org/wiki/File:Bassoon_MET_DP223010.jpg) | Frederic Triebert (facteur) | CC0 | 3000x4000 | 1600x1600 | padding 1:1 |
| `saxophone.jpg` | [File:Alto Saxophone MET C5421 89.4.2170.jpg](https://commons.wikimedia.org/wiki/File:Alto_Saxophone_MET_C5421_89.4.2170.jpg) | Arsène-Zoé Lecomte & Cie (facteur) | CC0 | 2600x3900 | 1600x1600 | padding 1:1 |
| `saxophone-2.jpg` | [File:Alto saxophone in E-flat MET DP331001.jpg](https://commons.wikimedia.org/wiki/File:Alto_saxophone_in_E-flat_MET_DP331001.jpg) | Adolphe Sax (facteur) | CC0 | 2920x3894 | 1600x1600 | padding 1:1 |
| `flute-traversiere-3.jpg` | [File:Alto Flute MET DP158085.jpg](https://commons.wikimedia.org/wiki/File:Alto_Flute_MET_DP158085.jpg) | Boehm & Mendler (facteur) | CC0 | 2500x4000 | 1600x1600 | padding 1:1 ; flûte alto en sol |
| `flute-traversiere-4.jpg` | [File:Flute MET DP703879.jpg](https://commons.wikimedia.org/wiki/File:Flute_MET_DP703879.jpg) | Charles Monzani (facteur) | CC0 | 4000x2005 | 1600x1200 | padding 4:3 |
| `flute-traversiere-5.jpg` | [File:Flute MET 203637.jpg](https://commons.wikimedia.org/wiki/File:Flute_MET_203637.jpg) | non renseigné (facteur) | CC0 | 1742x1139 | 1600x1200 | padding 4:3 ; flûte en bois |
| `flute-traversiere-6.jpg` | [File:Flute MET 209455.jpg](https://commons.wikimedia.org/wiki/File:Flute_MET_209455.jpg) | Alfred G. Badger (facteur) | CC0 | 1797x1079 | 1600x1200 | padding 4:3 ; noir et blanc |
| `flute-a-bec-3.jpg` | [File:Alto Recorder in F MET DP318718.jpg](https://commons.wikimedia.org/wiki/File:Alto_Recorder_in_F_MET_DP318718.jpg) | Johann Benedikt Gahn (facteur) | CC0 | 2920x3892 | 1600x1600 | padding 1:1 |
| `flute-a-bec-4.jpg` | [File:Alto Recorder MET 207640.jpg](https://commons.wikimedia.org/wiki/File:Alto_Recorder_MET_207640.jpg) | Joseph Bradbury (facteur) | CC0 | 2655x5181 | 1600x1600 | padding 1:1 ; noir et blanc |
| `flute-a-bec-5.jpg` | [File:Tenor Recorder MET DP232755.jpg](https://commons.wikimedia.org/wiki/File:Tenor_Recorder_MET_DP232755.jpg) | Bassano (facteur) | CC0 | 2568x4000 | 1600x1600 | padding 1:1 ; ténor |
| `flute-a-bec-6.jpg` | [File:Tenor Recorder MET DP302656.jpg](https://commons.wikimedia.org/wiki/File:Tenor_Recorder_MET_DP302656.jpg) | Bassano (facteur) | CC0 | 3929x2947 | 1600x1200 | padding 4:3 ; ténor |
| `clarinette-3.jpg` | [File:Clarinet in C MET 262381.jpg](https://commons.wikimedia.org/wiki/File:Clarinet_in_C_MET_262381.jpg) | Graves & Company (facteur) | CC0 | 1936x4000 | 1600x1600 | padding 1:1 |
| `clarinette-4.jpg` | [File:Clarinet in D MET DP232753.jpg](https://commons.wikimedia.org/wiki/File:Clarinet_in_D_MET_DP232753.jpg) | non renseigné (facteur) | CC0 | 2717x4000 | 1600x1600 | padding 1:1 |
| `clarinette-5.jpg` | [File:Clarinet in D MET DT200634.jpg](https://commons.wikimedia.org/wiki/File:Clarinet_in_D_MET_DT200634.jpg) | Astor & Co. (facteur) | CC0 | 2978x3722 | 1600x1600 | padding 1:1 |
| `clarinette-6.jpg` | [File:Clarinet in E-flat MET DT8805a.jpg](https://commons.wikimedia.org/wiki/File:Clarinet_in_E-flat_MET_DT8805a.jpg) | Theodore Berteling (facteur) | CC0 | 1482x1848 | 1197x1197 | padding 1:1 ; miniature de 960 px |
| `hautbois-3.jpg` | [File:Oboe MET DP218074.jpg](https://commons.wikimedia.org/wiki/File:Oboe_MET_DP218074.jpg) | Theodore Berteling (facteur) | CC0 | 2744x4000 | 1600x1600 | padding 1:1 |
| `hautbois-4.jpg` | [File:Oboe MET DP220270.jpg](https://commons.wikimedia.org/wiki/File:Oboe_MET_DP220270.jpg) | Theodore Berteling (facteur) | CC0 | 2753x4000 | 1600x1600 | padding 1:1 |
| `hautbois-5.jpg` | [File:Oboe MET DP218076.jpg](https://commons.wikimedia.org/wiki/File:Oboe_MET_DP218076.jpg) | Castel (facteur) | CC0 | 2561x4000 | 1600x1600 | padding 1:1 |
| `hautbois-6.jpg` | [File:Oboe MET DP218087.jpg](https://commons.wikimedia.org/wiki/File:Oboe_MET_DP218087.jpg) | Johann Heinrich Grenser (facteur) | CC0 | 2572x4000 | 1600x1600 | padding 1:1 |
| `basson-3.jpg` | [File:Bassoon MET DP148801.jpg](https://commons.wikimedia.org/wiki/File:Bassoon_MET_DP148801.jpg) | Carl August Schaufler (facteur) | CC0 | 3000x4000 | 1600x1600 | padding 1:1 |
| `basson-4.jpg` | [File:Bassoon MET DP222236.jpg](https://commons.wikimedia.org/wiki/File:Bassoon_MET_DP222236.jpg) | Giosue Esposito (facteur) | CC0 | 2568x4000 | 1600x1600 | padding 1:1 |
| `basson-5.jpg` | [File:Bassoon in C MET DP302640.jpg](https://commons.wikimedia.org/wiki/File:Bassoon_in_C_MET_DP302640.jpg) | Jean-Jacques Baumann, C.H. Felix (facteurs) | CC0 | 1950x3886 | 1600x1600 | padding 1:1 |
| `basson-6.jpg` | [File:Bassoon in C MET DP218100.jpg](https://commons.wikimedia.org/wiki/File:Bassoon_in_C_MET_DP218100.jpg) | atelier Jeanneret (facteur) | CC0 | 2519x4000 | 1600x1600 | padding 1:1 |
| `saxophone-3.jpg` | [File:Alto saxophone in E-flat MET DP338623.jpg](https://commons.wikimedia.org/wiki/File:Alto_saxophone_in_E-flat_MET_DP338623.jpg) | Adolphe Sax (facteur) | CC0 | 2874x3890 | 1600x1600 | padding 1:1 |
| `saxophone-4.jpg` | [File:Alto Saxophone MET 243598.jpg](https://commons.wikimedia.org/wiki/File:Alto_Saxophone_MET_243598.jpg) | Arsène-Zoé Lecomte & Cie (facteur) | CC0 | 1364x1686 | 1187x1187 | padding 1:1 ; noir et blanc |
| `saxophone-5.jpg` | [File:Amati-Kraslice tenor saxophone.jpg](https://commons.wikimedia.org/wiki/File:Amati-Kraslice_tenor_saxophone.jpg) | William J. Clinton Presidential Library (photographie) | Public domain | 1900x3000 | 1516x1516 | padding 1:1 ; saxophone ténor |
| `saxophone-6.jpg` | [File:Bass saxophone MET.jpg](https://commons.wikimedia.org/wiki/File:Bass_saxophone_MET.jpg) | Elkhart Band Instrument Co. (facteur) | CC0 | 2026x4000 | 1600x1600 | padding 1:1 ; saxophone basse, faute de baryton CC0 |

## Images de la page d'accueil (`assets/images/home/`)

Servies par AssetMapper (`assets/images/` est mappé ; `debug:asset-map | grep home` les liste). Récupérées le **2026-12-08**, mêmes règles de licence, réencodées en JPEG qualité **80** (GD, EXIF supprimés).

| Fichier local | Page Commons (titre) | Auteur (facteur) | Licence | Dimensions d'origine | Dimensions finales | Transformation |
|---|---|---|---|---|---|---|
| `hero.jpg` | [File:Oboe in C MET DP-13786-001.jpg](https://commons.wikimedia.org/wiki/File:Oboe_in_C_MET_DP-13786-001.jpg) | Jacob Denner (facteur) | CC0 | 4000x3000 | 2000x1100 | hauteur ramenée à 1100 px, fond sombre prolongé sur les côtés (aucune coupe) |
| `atelier.jpg` | [File:Alto saxophone in E-flat MET DP338625.jpg](https://commons.wikimedia.org/wiki/File:Alto_saxophone_in_E-flat_MET_DP338625.jpg) | Adolphe Sax (facteur) | CC0 | 3929x2947 | 1400x1050 | redimensionnement (déjà en 4:3) ; détail du pavillon et du clétage, gravure d'époque visible sur le pavillon |
