<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Enum\OrderStatus;
use App\Repository\OrderRepository;
use App\Tests\Support\PaiementTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Requêtes du tableau de bord et de l'expiration : countByStatus, findExpiredPendingPaymentIds. */
final class OrderRepositoryAdminTest extends KernelTestCase
{
    use Factories;
    use PaiementTrait;
    use ResetDatabase;

    private ClockInterface $horlogeInitiale;

    protected function setUp(): void
    {
        $this->horlogeInitiale = Clock::get();
    }

    protected function tearDown(): void
    {
        Clock::set($this->horlogeInitiale);
        parent::tearDown();
    }

    private function depot(): OrderRepository
    {
        return static::getContainer()->get(OrderRepository::class);
    }

    public function testCountByStatusCompteChaqueStatut(): void
    {
        $this->commande([[$this->produit(stock: 50), 1]], ['checkout']);
        $this->commande([[$this->produit(stock: 50), 1]], ['checkout']);
        $this->commande([[$this->produit(stock: 50), 1]], ['checkout', 'pay']);
        $this->commande([[$this->produit(stock: 50), 1]], []);

        self::assertSame(2, $this->depot()->countByStatus(OrderStatus::PendingPayment));
        self::assertSame(1, $this->depot()->countByStatus(OrderStatus::Paid));
        self::assertSame(1, $this->depot()->countByStatus(OrderStatus::Cart));
        self::assertSame(0, $this->depot()->countByStatus(OrderStatus::Shipped));
    }

    public function testFindExpiredPendingPaymentIdsRespecteLeSeuilEtLeStatut(): void
    {
        $maintenant = new \DateTimeImmutable('2026-06-10 12:00:00');
        $produit = $this->produit(stock: 50);

        Clock::set(new MockClock($maintenant->modify('-25 hours')));
        $ancienne = $this->commande([[$produit, 1]], ['checkout']);
        $payee = $this->commande([[$produit, 1]], ['checkout', 'pay']);
        Clock::set(new MockClock($maintenant->modify('-23 hours')));
        $recente = $this->commande([[$produit, 1]], ['checkout']);
        Clock::set(new MockClock($maintenant->modify('-30 hours')));
        $plusAncienne = $this->commande([[$produit, 1]], ['checkout']);

        $ids = $this->depot()->findExpiredPendingPaymentIds($maintenant->modify('-24 hours'));

        self::assertEquals(
            [$plusAncienne->getId()->toRfc4122(), $ancienne->getId()->toRfc4122()],
            array_map(static fn ($id): string => $id->toRfc4122(), $ids),
            'Seules les commandes pending_payment de plus de 24 h, de la plus ancienne à la plus récente.',
        );
        self::assertNotContains($recente->getId()->toRfc4122(), array_map(static fn ($id): string => $id->toRfc4122(), $ids));
        self::assertNotContains($payee->getId()->toRfc4122(), array_map(static fn ($id): string => $id->toRfc4122(), $ids));
    }
}
