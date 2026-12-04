<?php

declare(strict_types=1);

namespace App\Twig;

use Twig\Attribute\AsTwigFilter;

/**
 * Filtre `price` : convertit des centimes entiers en prix lisible (1999 -> « 19,99 € »).
 * Arithmétique entière uniquement, aucun float.
 */
final class PriceExtension
{
    #[AsTwigFilter('price')]
    public function formatPrice(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);
        $euros = intdiv($abs, 100);
        $reste = $abs % 100;

        // Espace insécable fine comme séparateur de milliers, virgule décimale
        return \sprintf(
            '%s%s,%02d %s',
            $sign,
            number_format($euros, 0, '', "\u{202F}"),
            $reste,
            '€',
        );
    }
}
