<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Exception\OrderTransitionException;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Service\OrderCanceller;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderCancellerTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    /** @param list<string> $transitions */
    private function commande(array $transitions): Order
    {
        $produit = ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'priceInCents' => 5000, 'stock' => 5]);

        return OrderFactory::new()->withLines([[$produit, 1]])->withTransitions($transitions)->create();
    }

    private function relire(Order $order): Order
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $id = $order->getId();
        $em->clear();

        $relue = $em->find(Order::class, $id);
        \assert($relue instanceof Order);

        return $relue;
    }

    public function testAnnulationDUneCommandeEnAttenteDePaiement(): void
    {
        $order = $this->commande(['checkout']);

        static::getContainer()->get(OrderCanceller::class)->cancel($order);

        self::assertSame(OrderStatus::Cancelled, $this->relire($order)->getStatus(), 'Le statut annulé doit être persisté.');
    }

    public function testAnnulationDUneCommandePayeeEstRefusee(): void
    {
        $order = $this->commande(['checkout', 'pay']);

        try {
            static::getContainer()->get(OrderCanceller::class)->cancel($order);
            self::fail('Une commande payée ne peut pas être annulée.');
        } catch (OrderTransitionException $e) {
            self::assertStringContainsString($order->getReference(), $e->getMessage());
            self::assertSame(OrderStatus::Paid, $this->relire($order)->getStatus());
        }
    }

    /** @return iterable<string, array{list<string>}> */
    public static function parcoursSansAnnulationPossible(): iterable
    {
        yield 'expédiée' => [['checkout', 'pay', 'ship']];
        yield 'déjà annulée' => [['checkout', 'cancel']];
        yield 'remboursée' => [['checkout', 'pay', 'refund']];
    }

    /** @param list<string> $transitions */
    #[\PHPUnit\Framework\Attributes\DataProvider('parcoursSansAnnulationPossible')]
    public function testAnnulationRefuseeDepuisLesAutresStatuts(array $transitions): void
    {
        $order = $this->commande($transitions);
        $statutAvant = $order->getStatus();

        try {
            static::getContainer()->get(OrderCanceller::class)->cancel($order);
            self::fail('L\'annulation doit être refusée.');
        } catch (OrderTransitionException) {
            self::assertSame($statutAvant, $this->relire($order)->getStatus());
        }
    }
}
