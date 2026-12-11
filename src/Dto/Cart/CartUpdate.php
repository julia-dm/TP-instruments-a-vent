<?php

declare(strict_types=1);

namespace App\Dto\Cart;

use App\Enum\CartUpdateStatus;

/**
 * Résultat d'une modification : statut, quantité finale de la ligne (0 si absente)
 * et, pour un ajout, nombre d'unités réellement ajoutées (0 si la ligne était déjà au maximum).
 */
final readonly class CartUpdate
{
    public function __construct(
        public CartUpdateStatus $status,
        public int $quantity,
        public int $added = 0,
    ) {
    }
}
