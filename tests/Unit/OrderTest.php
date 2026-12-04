<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Embeddable\ShippingAddress;
use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Enum\ShippingCountry;
use App\Workflow\OrderStatusMarkingStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Workflow\Marking;

final class OrderTest extends TestCase
{
    private ?\Symfony\Component\Clock\ClockInterface $horlogeInitiale = null;

    protected function setUp(): void
    {
        $this->horlogeInitiale = Clock::get();
    }

    protected function tearDown(): void
    {
        if (null !== $this->horlogeInitiale) {
            Clock::set($this->horlogeInitiale);
        }
    }

    private function adresse(): ShippingAddress
    {
        return new ShippingAddress('Jean Dupont', '12 rue des Flûtes', null, '75001', 'Paris', ShippingCountry::France);
    }

    private function forcerStatut(Order $order, OrderStatus $statut): void
    {
        (new OrderStatusMarkingStore())->setMarking($order, new Marking([$statut->value => 1]));
    }

    public function testUneCommandeNeuveEstAuStatutCartSansAdresseNiDatePassage(): void
    {
        $order = new Order(new User());

        self::assertSame(OrderStatus::Cart, $order->getStatus());
        self::assertNull($order->getShippingAddress(), 'Sans adresse copiée, getShippingAddress() doit renvoyer null.');
        self::assertNull($order->getPlacedAt());
        self::assertSame(0, $order->getTotalInCents());
        self::assertMatchesRegularExpression('/^CMD-\d{8}-[0-9A-F]{8}$/', $order->getReference());
    }

    public function testShipToCopieLAdresseSurUneCommandeCart(): void
    {
        $order = new Order(new User());
        $adresse = $this->adresse();

        $order->shipTo($adresse);

        self::assertSame($adresse, $order->getShippingAddress());
        self::assertSame('Paris', $order->getShippingAddress()->getCity());
        self::assertSame(ShippingCountry::France, $order->getShippingAddress()->getCountry());
    }

    /** @return iterable<string, array{OrderStatus}> */
    public static function statutsHorsCart(): iterable
    {
        foreach (OrderStatus::cases() as $statut) {
            if (OrderStatus::Cart !== $statut) {
                yield $statut->value => [$statut];
            }
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('statutsHorsCart')]
    public function testShipToEstInterditHorsStatutCart(OrderStatus $statut): void
    {
        $order = new Order(new User());
        $order->shipTo($this->adresse());
        $this->forcerStatut($order, $statut);

        $this->expectException(\LogicException::class);

        $order->shipTo(new ShippingAddress('Autre', '1 rue X', null, '1000', 'Bruxelles', ShippingCountry::Belgique));
    }

    public function testPlacedAtEstFixeUneSeuleFois(): void
    {
        $order = new Order(new User());

        Clock::set(new MockClock('2026-03-01 10:00:00'));
        $this->forcerStatut($order, OrderStatus::PendingPayment);
        $premiere = $order->getPlacedAt();
        self::assertNotNull($premiere, 'placedAt doit être fixé à l\'entrée en pending_payment.');
        self::assertSame('2026-03-01 10:00:00', $premiere->format('Y-m-d H:i:s'));

        Clock::set(new MockClock('2026-03-05 12:00:00'));
        $this->forcerStatut($order, OrderStatus::Paid);
        $this->forcerStatut($order, OrderStatus::PendingPayment);

        self::assertSame($premiere, $order->getPlacedAt(), 'placedAt ne doit plus changer après la première fois.');
    }

    public function testPlacedAtResteNulPourLesStatutsAutresQuePendingPayment(): void
    {
        $order = new Order(new User());

        $this->forcerStatut($order, OrderStatus::Cancelled);

        self::assertNull($order->getPlacedAt());
    }

    public function testAucuneMethodePubliqueNeModifieLeStatut(): void
    {
        $methodes = (new \ReflectionClass(Order::class))->getMethods(\ReflectionMethod::IS_PUBLIC);

        foreach ($methodes as $methode) {
            if ('getStatus' === $methode->getName()) {
                continue;
            }
            self::assertDoesNotMatchRegularExpression(
                '/status|statut|state|marking/i',
                $methode->getName(),
                \sprintf('La méthode publique %s() ne doit pas toucher au statut.', $methode->getName()),
            );
            foreach ($methode->getParameters() as $parametre) {
                $type = $parametre->getType();
                self::assertFalse(
                    $type instanceof \ReflectionNamedType && OrderStatus::class === $type->getName(),
                    \sprintf('%s() ne doit pas accepter un OrderStatus.', $methode->getName()),
                );
            }
        }
    }

    public function testLeChangementDeStatutEstUneMethodePrivee(): void
    {
        $methode = new \ReflectionMethod(Order::class, 'changeStatus');

        self::assertTrue($methode->isPrivate(), 'changeStatus() doit rester privée (accès par le marking store uniquement).');
    }
}
