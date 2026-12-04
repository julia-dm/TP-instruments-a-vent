<?php

declare(strict_types=1);

namespace App\Dto\Cart;

use App\Enum\CartUpdateStatus;

/**
 * Résultat d'une modification : statut et quantité finale de la ligne (0 si absente).
 */
final readonly class CartUpdate
{
    public function __construct(
        public CartUpdateStatus $status,
        public int $quantity,
    ) {
    }
}
