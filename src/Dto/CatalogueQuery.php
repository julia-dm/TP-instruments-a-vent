<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Paramètres de la page catalogue (query string).
 */
final readonly class CatalogueQuery
{
    public function __construct(
        #[Assert\Positive]
        public int $page = 1,
    ) {
    }
}
