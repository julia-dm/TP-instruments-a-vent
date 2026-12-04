<?php

declare(strict_types=1);

namespace App\Dto\Cart;

use App\Entity\Product;

/**
 * Ligne de panier calculée à la lecture (montants en centimes).
 */
final readonly class CartLine
{
    public function __construct(
        public Product $product,
        public int $quantity,
        public int $unitPriceInCents,
        public int $subtotalInCents,
        public int $maxQuantity,
    ) {
    }
}
