<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Payment\PaymentGatewayLocator;
use App\Payment\PaymentGatewayUnavailableException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Le locator câblé par le conteneur ne doit contenir que les vraies passerelles (pas l'alias de l'interface). */
final class PaymentGatewayLocatorConteneurTest extends KernelTestCase
{
    public function testLeLocatorNeContientQueLaPasserelleFake(): void
    {
        $locator = static::getContainer()->get(PaymentGatewayLocator::class);

        $this->expectException(PaymentGatewayUnavailableException::class);
        $this->expectExceptionMessageMatches('/disponibles : fake\)/');

        $locator->get('inconnue');
    }

    public function testLaPasserelleFakeEstRetrouvee(): void
    {
        $passerelle = static::getContainer()->get(PaymentGatewayLocator::class)->get('fake');

        self::assertSame('fake', $passerelle->getName());
    }
}
