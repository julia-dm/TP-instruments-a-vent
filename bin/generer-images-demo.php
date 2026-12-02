<?php

declare(strict_types=1);

/**
 * Génère les visuels de substitution des produits de démo (un par catégorie) dans public/uploads/products/.
 * Usage : docker compose exec php php bin/generer-images-demo.php
 * Aucune police TrueType n'est requise : la police intégrée de GD est agrandie.
 */

$categories = [
    'flute-traversiere' => ['FLUTE TRAVERSIERE', [52, 86, 120]],
    'flute-a-bec' => ['FLUTE A BEC', [120, 86, 52]],
    'clarinette' => ['CLARINETTE', [40, 40, 48]],
    'hautbois' => ['HAUTBOIS', [90, 60, 60]],
    'basson' => ['BASSON', [70, 54, 40]],
    'saxophone' => ['SAXOPHONE', [150, 120, 40]],
];

$dossier = dirname(__DIR__).'/public/uploads/products';
if (!is_dir($dossier) && !mkdir($dossier, 0775, true) && !is_dir($dossier)) {
    throw new RuntimeException('Dossier de destination introuvable.');
}

foreach ($categories as $fichier => [$libelle, [$r, $g, $b]]) {
    $largeur = 800;
    $hauteur = 600;
    $image = imagecreatetruecolor($largeur, $hauteur);
    imagefill($image, 0, 0, imagecolorallocate($image, $r, $g, $b));

    // Cadre clair sobre.
    $clair = imagecolorallocate($image, 238, 232, 220);
    imagerectangle($image, 24, 24, $largeur - 25, $hauteur - 25, $clair);

    // Texte : rendu à taille native puis agrandi.
    $police = 5;
    $lt = imagefontwidth($police) * strlen($libelle);
    $ht = imagefontheight($police);
    $texte = imagecreatetruecolor($lt, $ht);
    imagefill($texte, 0, 0, imagecolorallocate($texte, $r, $g, $b));
    imagestring($texte, $police, 0, 0, $libelle, imagecolorallocate($texte, 238, 232, 220));
    $echelle = min(5, (int) floor(($largeur - 120) / $lt));
    imagecopyresized(
        $image,
        $texte,
        (int) (($largeur - $lt * $echelle) / 2),
        (int) (($hauteur - $ht * $echelle) / 2),
        0,
        0,
        $lt * $echelle,
        $ht * $echelle,
        $lt,
        $ht,
    );

    imagejpeg($image, $dossier.'/'.$fichier.'.jpg', 85);
    echo $fichier.".jpg\n";
}
