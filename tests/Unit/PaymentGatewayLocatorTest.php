<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Order;
use App\Payment\PaymentGatewayInterface;
use App\Payment\PaymentGatewayLocator;
use App\Payment\PaymentGatewayUnavailableException;
use App\Payment\PaymentRedirect;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;

final class PaymentGatewayLocatorTest extends TestCase
{
    private function passerelle(string $nom): PaymentGatewayInterface
    {
        return new class($nom) implements PaymentGatewayInterface {
            public function __construct(private readonly string $nom)
            {
            }

            public function getName(): string
            {
                return $this->nom;
            }

            public function start(Order $order): PaymentRedirect
            {
                return new PaymentRedirect('/'.$this->nom);
            }
        };
    }

    public function testRenvoieLaPasserelleDemandee(): void
    {
        $fake = $this->passerelle('fake');
        $locator = new PaymentGatewayLocator(new ServiceLocator(['fake' => static fn () => $fake]));

        self::assertSame($fake, $locator->get('fake'), 'La passerelle enregistrée sous « fake » doit être renvoyée.');
    }

    public function testUnNomInconnuLeveUneExceptionQuiListeLesPasserellesDisponibles(): void
    {
        $fake = $this->passerelle('fake');
        $locator = new PaymentGatewayLocator(new ServiceLocator(['fake' => static fn () => $fake]));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('« stripe » inconnue');
        $this->expectExceptionMessage('fake');

        $locator->get('stripe');
    }

    public function testUnNomVideLeveUneExceptionDIndisponibilite(): void
    {
        $fake = $this->passerelle('fake');
        $locator = new PaymentGatewayLocator(new ServiceLocator(['fake' => static fn () => $fake]));

        $this->expectException(PaymentGatewayUnavailableException::class);

        $locator->get('');
    }

    public function testLExceptionDIndisponibiliteEstUneLogicException(): void
    {
        $locator = new PaymentGatewayLocator(new ServiceLocator([]));

        $this->expectException(\LogicException::class);

        $locator->get('stripe');
    }
}
