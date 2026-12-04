<?php

declare(strict_types=1);

namespace App\Exception;

final class InsufficientStockException extends \RuntimeException
{
    /** @param list<string> $productNames noms (snapshot) des produits indisponibles */
    public function __construct(private readonly array $productNames)
    {
        parent::__construct(\sprintf(
            'Stock insuffisant ou produit retiré de la vente : %s.',
            implode(', ', $productNames),
        ));
    }

    /** @return list<string> */
    public function getProductNames(): array
    {
        return $this->productNames;
    }
}
