<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Exception\OrderTransitionException;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Service\OrderTransitioner;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Transition sous verrou pessimiste : l'état est relu en base avant de décider. */
final class OrderTransitionerTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    /** @param list<string> $transitions */
    private function commande(array $transitions): Order
    {
        $produit = ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'priceInCents' => 5000, 'stock' => 5]);

        return OrderFactory::new()->withLines([[$produit, 1]])->withTransitions($transitions)->create();
    }

    private function statutEnBase(Order $order): string
    {
        return (string) $this->em()->getConnection()->fetchOne('SELECT status FROM `order` WHERE id = ?', [$order->getId()->toBinary()]);
    }

    public function testTransitionAutoriseeEstAppliqueeEtPersistee(): void
    {
        $order = $this->commande(['checkout']);

        static::getContainer()->get(OrderTransitioner::class)->applyLocked($order, 'pay');

        self::assertSame(OrderStatus::Paid, $order->getStatus());
        self::assertSame('paid', $this->statutEnBase($order), 'Le nouveau statut doit être écrit en base.');
    }

    public function testTransitionInterditeLeveUneExceptionEtLaisseLeStatut(): void
    {
        $order = $this->commande(['checkout']);

        try {
            static::getContainer()->get(OrderTransitioner::class)->applyLocked($order, 'ship');
            self::fail('ship est impossible depuis pending_payment.');
        } catch (OrderTransitionException $e) {
            self::assertStringContainsString($order->getReference(), $e->getMessage());
            self::assertSame(OrderStatus::PendingPayment, $order->getStatus());
            self::assertSame('pending_payment', $this->statutEnBase($order));
        }
    }

    public function testLEtatEstRelueDepuisLaBaseEtNEcrasePasUnStatutModifieParUnAutreProcessus(): void
    {
        $order = $this->commande(['checkout']);
        self::assertSame(OrderStatus::PendingPayment, $order->getStatus(), 'L\'objet en mémoire est encore pending_payment.');

        // Un autre processus paie la commande entre-temps (SQL direct, l'objet en mémoire n'est pas au courant).
        $this->em()->getConnection()->executeStatement("UPDATE `order` SET status = 'paid' WHERE id = ?", [$order->getId()->toBinary()]);

        try {
            static::getContainer()->get(OrderTransitioner::class)->applyLocked($order, 'cancel');
            self::fail('La commande est payée en base : l\'annulation doit être refusée.');
        } catch (OrderTransitionException) {
            self::assertSame('paid', $this->statutEnBase($order), 'Le statut en base ne doit pas être écrasé.');
        }
    }

    public function testLeContexteEstTransmisAuWorkflow(): void
    {
        $order = $this->commande(['checkout']);

        static::getContainer()->get(OrderTransitioner::class)->applyLocked($order, 'cancel', ['source' => 'test']);

        self::assertSame('cancelled', $this->statutEnBase($order));
    }
}
