<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Order;
use App\Service\OrderTransitioner;
use App\Service\StockRestorer;
use App\Tests\Support\PaiementTrait;
use App\Workflow\OrderTransitionContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Remise en stock au remboursement : StockRestorer et OrderRefundedSubscriber. */
final class StockRestorerTest extends KernelTestCase
{
    use Factories;
    use PaiementTrait;
    use ResetDatabase;

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function transitioner(): OrderTransitioner
    {
        return static::getContainer()->get(OrderTransitioner::class);
    }

    private function versionEnBase(\App\Entity\Product $produit): int
    {
        return (int) $this->connexion()->fetchOne('SELECT version FROM product WHERE id = ?', [$produit->getId()->toBinary()]);
    }

    public function testRefundDepuisPaidRetablitLeStock(): void
    {
        $flute = $this->produit(stock: 10);
        $order = $this->commande([[$flute, 3]], ['checkout', 'pay']);

        $this->transitioner()->applyLocked($order, 'refund');

        self::assertSame('refunded', $this->statutEnBase($order));
        self::assertSame(13, $this->stockEnBase($flute), 'Le stock doit être rétabli : 10 + 3.');
    }

    public function testRefundDepuisShippedRetablitLeStock(): void
    {
        $flute = $this->produit(stock: 10);
        $hautbois = $this->produit(stock: 0, nom: 'Hautbois');
        $order = $this->commande([[$flute, 2], [$hautbois, 4]], ['checkout', 'pay', 'ship']);

        $this->transitioner()->applyLocked($order, 'refund');

        self::assertSame('refunded', $this->statutEnBase($order));
        self::assertSame(12, $this->stockEnBase($flute));
        self::assertSame(4, $this->stockEnBase($hautbois));
    }

    public function testLeStockEstRemisMemeSiLeProduitEstDesactive(): void
    {
        $flute = $this->produit(stock: 1, actif: false);
        $order = $this->commande([[$flute, 2]], ['checkout', 'pay']);

        $this->transitioner()->applyLocked($order, 'refund');

        self::assertSame(3, $this->stockEnBase($flute), 'Un produit désactivé récupère son stock.');
    }

    public function testUneLigneDontLeProduitEstSupprimeEstIgnoree(): void
    {
        $flute = $this->produit(stock: 10, nom: 'Flûte');
        $supprime = $this->produit(stock: 5, nom: 'Basson');
        $order = $this->commande([[$flute, 2], [$supprime, 1]], ['checkout', 'pay']);
        $id = $order->getId();
        $this->connexion()->executeStatement('DELETE FROM product WHERE id = ?', [$supprime->getId()->toBinary()]);
        $this->em()->clear();
        $order = $this->em()->find(Order::class, $id);
        \assert($order instanceof Order);

        $this->transitioner()->applyLocked($order, 'refund');

        self::assertSame('refunded', $this->statutEnBase($order), 'Le remboursement ne doit pas échouer.');
        self::assertSame(12, $this->stockEnBase($flute));
    }

    public function testHorsTransactionLeveUneLogicException(): void
    {
        $order = $this->commande([[$this->produit(), 1]], ['checkout', 'pay']);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('transaction active');

        static::getContainer()->get(StockRestorer::class)->restoreFor($order);
    }

    public function testLaSourceFixturesNeRemetRienEnStock(): void
    {
        $flute = $this->produit(stock: 10);
        $order = $this->commande([[$flute, 3]], ['checkout', 'pay']);

        $this->transitioner()->applyLocked($order, 'refund', [OrderTransitionContext::SOURCE => OrderTransitionContext::SOURCE_FIXTURES]);

        self::assertSame('refunded', $this->statutEnBase($order));
        self::assertSame(10, $this->stockEnBase($flute), 'Les fixtures n\'ont jamais décrémenté : rien à remettre.');
    }

    public function testLaRemiseEnStockIncrementeLaVersionDuProduit(): void
    {
        $flute = $this->produit(stock: 10);
        $order = $this->commande([[$flute, 3]], ['checkout', 'pay']);
        $avant = $this->versionEnBase($flute);

        $this->transitioner()->applyLocked($order, 'refund');

        self::assertSame($avant + 1, $this->versionEnBase($flute));
    }

    public function testUneExceptionDuSubscriberAnnuleLaTransition(): void
    {
        $flute = $this->produit(stock: 10);
        $order = $this->commande([[$flute, 3]], ['checkout', 'pay']);

        // Écouteur de test, exécuté après le subscriber (priorité plus basse) : le stock est déjà remonté.
        static::getContainer()->get('event_dispatcher')->addListener(
            'workflow.order_process.completed.refund',
            static function (): never {
                throw new \RuntimeException('Échec simulé après la remise en stock.');
            },
            -100,
        );

        try {
            $this->transitioner()->applyLocked($order, 'refund');
            self::fail('L\'exception doit remonter.');
        } catch (\RuntimeException) {
        }

        self::assertSame('paid', $this->statutEnBase($order), 'La transition doit être annulée (rollback).');
        self::assertSame(10, $this->stockEnBase($flute), 'La remise en stock doit être annulée avec la transition.');
    }
}
