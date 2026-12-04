<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Paramètres de la page catalogue (query string).
 */
final readonly class CatalogueQuery
{
    /** Borne haute : évite les débordements d'entier dans le calcul du décalage SQL. */
    public const MAX_PAGE = 10_000;

    public function __construct(
        #[Assert\Positive]
        #[Assert\LessThanOrEqual(self::MAX_PAGE)]
        public int $page = 1,
    ) {
    }
}
