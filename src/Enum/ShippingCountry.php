<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Pays de livraison acceptés (code ISO 3166-1 alpha-2).
 */
enum ShippingCountry: string
{
    case France = 'FR';
    case Belgique = 'BE';
    case Luxembourg = 'LU';
    case Suisse = 'CH';

    public function label(): string
    {
        return match ($this) {
            self::France => 'France',
            self::Belgique => 'Belgique',
            self::Luxembourg => 'Luxembourg',
            self::Suisse => 'Suisse',
        };
    }

    /** Nombre de chiffres du code postal : 5 en France, 4 ailleurs. */
    public function postalCodeLength(): int
    {
        return match ($this) {
            self::France => 5,
            self::Belgique, self::Luxembourg, self::Suisse => 4,
        };
    }

    public function isValidPostalCode(string $postalCode): bool
    {
        return 1 === preg_match(\sprintf('/^\d{%d}$/', $this->postalCodeLength()), $postalCode);
    }
}
