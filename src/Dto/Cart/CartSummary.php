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

    /**
     * Empreinte du panier (triplets uuid:quantité:prix unitaire triés) : sert à vérifier que le client
     * valide exactement ce qu'il a vu. Jamais utilisée comme source d'un montant.
     */
    public function fingerprint(): string
    {
        $parts = array_map(
            static fn (CartLine $line): string => \sprintf('%s:%d:%d', $line->product->getId()->toRfc4122(), $line->quantity, $line->unitPriceInCents),
            $this->lines,
        );
        sort($parts);

        return hash('sha256', implode('|', $parts));
    }

    public function isEmpty(): bool
    {
        return [] === $this->lines;
    }
}
