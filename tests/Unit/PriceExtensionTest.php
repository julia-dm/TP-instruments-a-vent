<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Twig\PriceExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PriceExtensionTest extends TestCase
{
    /** @return iterable<string, array{int, string}> */
    public static function montants(): iterable
    {
        yield 'zéro' => [0, '0,00 €'];
        yield 'un centime' => [1, '0,01 €'];
        yield 'dix centimes' => [10, '0,10 €'];
        yield 'cas du sujet' => [1999, '19,99 €'];
        yield 'entier rond' => [100, '1,00 €'];
        yield 'milliers' => [123456, "1\u{202F}234,56 €"];
        yield 'millions' => [289000000, "2\u{202F}890\u{202F}000,00 €"];
        yield 'négatif' => [-1999, '-19,99 €'];
    }

    #[DataProvider('montants')]
    public function testFormatePrixEnCentimes(int $centimes, string $attendu): void
    {
        self::assertSame($attendu, (new PriceExtension())->formatPrice($centimes));
    }
}
