<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Order;
use App\Entity\User;
use App\Payment\Fake\FakePaymentGateway;
use App\Payment\PaymentGatewayUnavailableException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class FakePaymentGatewayTest extends TestCase
{
    public function testStartRedirigeVersLaFausseBanqueDeLaCommande(): void
    {
        $order = new Order(new User());
        $urlGenerator = $this->createMock(UrlGeneratorInterface::class);
        $urlGenerator->expects(self::once())
            ->method('generate')
            ->with('app_fake_payment_show', ['id' => $order->getId()->toRfc4122()])
            ->willReturn('/paiement-factice/'.$order->getId()->toRfc4122());

        $redirect = (new FakePaymentGateway($urlGenerator, 'fake', true))->start($order);

        self::assertSame('/paiement-factice/'.$order->getId()->toRfc4122(), $redirect->url);
    }

    public function testLeNomEstFake(): void
    {
        $gateway = new FakePaymentGateway($this->createStub(UrlGeneratorInterface::class), 'fake', true);

        self::assertSame('fake', $gateway->getName());
    }

    public function testEstActiveSeulementSiLaPasserelleConfigureeEstFake(): void
    {
        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);

        self::assertTrue((new FakePaymentGateway($urlGenerator, 'fake', true))->isActive());
        self::assertFalse((new FakePaymentGateway($urlGenerator, 'stripe', true))->isActive(), 'Avec PAYMENT_GATEWAY=stripe, la fausse banque doit être inactive.');
    }

    public function testChaqueIdentifiantDeTransactionEstUniqueEPrefixe(): void
    {
        $gateway = new FakePaymentGateway($this->createStub(UrlGeneratorInterface::class), 'fake', true);

        $a = $gateway->newTransactionId();
        $b = $gateway->newTransactionId();

        self::assertStringStartsWith('FAKE-', $a);
        self::assertNotSame($a, $b);
    }

    public function testInterditeSansAutorisationExplicite(): void
    {
        $gateway = new FakePaymentGateway($this->createStub(UrlGeneratorInterface::class), 'fake', false);

        self::assertFalse($gateway->isActive(), 'PAYMENT_FAKE_ALLOWED=0 : la fausse banque est inactive.');
        $this->expectException(PaymentGatewayUnavailableException::class);
        $gateway->start(new Order(new User()));
    }
}
