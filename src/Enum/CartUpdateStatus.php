<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Résultat d'une modification du panier.
 */
enum CartUpdateStatus: string
{
    case Added = 'added';
    case Capped = 'capped';
    case Unavailable = 'unavailable';
    case Updated = 'updated';
    case Removed = 'removed';
}
