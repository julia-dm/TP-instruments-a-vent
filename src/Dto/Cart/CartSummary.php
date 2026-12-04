<?php

declare(strict_types=1);

namespace App\Dto\Cart;

/**
 * Panier réconcilié : lignes, total en centimes et messages de correction.
 */
final readonly class CartSummary
{
    /**
     * @param list<CartLine> $lines
     * @param list<string>   $notices
     */
    public function __construct(
        public array $lines,
        public int $totalInCents,
        public int $itemCount,
        public array $notices = [],
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->lines;
    }
}
