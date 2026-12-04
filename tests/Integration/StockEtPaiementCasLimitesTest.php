<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Exception\OrderTransitionException;
use App\Payment\PaymentOutcome;
use App\Payment\PaymentProcessor;
use App\Service\OrderTransitioner;
use App\Tests\Support\PaiementTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Cas limites du stock et du paiement, non couverts ailleurs (bornes, double remboursement, concurrence sur la dernière unité). */
final class StockEtPaiementCasLimitesTest extends KernelTestCase
{
    use Factories;
    use PaiementTrait;
    use ResetDatabase;

    private function processeur(): PaymentProcessor
    {
        return static::getContainer()->get(PaymentProcessor::class);
    }

    private function transitioner(): OrderTransitioner
    {
        return static::getContainer()->get(OrderTransitioner::class);
    }

    public function testLePaiementDeToutLeStockRestantLeMetAZeroSansLeRendreNegatif(): void
    {
        $produit = $this->produit(stock: 3);
        $order = $this->commande([[$produit, 3]]);

        self::assertSame(PaymentOutcome::Paid, $this->processeur()->confirm($order, 'fake', 'FAKE-1'));

        self::assertSame(0, $this->stockEnBase($produit), 'Quantité égale au stock : le stock doit tomber exactement à 0.');
    }

    public function testDeuxCommandesPourLaDerniereUniteLaSecondeEstRefuseeEtLeStockResteAZero(): void
    {
        $produit = $this->produit(stock: 1);
        $premiere = $this->commande([[$produit, 1]]);
        $seconde = $this->commande([[$produit, 1]]);

        self::assertSame(PaymentOutcome::Paid, $this->processeur()->confirm($premiere, 'fake', 'FAKE-1'));
        self::assertSame(PaymentOutcome::OutOfStock, $this->processeur()->confirm($seconde, 'fake', 'FAKE-2'));

        self::assertSame(0, $this->stockEnBase($produit), 'Le stock ne doit jamais devenir négatif.');
        self::assertSame('paid', $this->statutEnBase($premiere));
        self::assertSame('pending_payment', $this->statutEnBase($seconde), 'La seconde commande reste en attente.');
        self::assertSame(1, $this->courrielsEnFile(), 'Un seul e-mail : celui de la commande payée.');
    }

    public function testUnDoubleRemboursementNeRemetLeStockQuUneFois(): void
    {
        $produit = $this->produit(stock: 10);
        $order = $this->commande([[$produit, 3]], ['checkout', 'pay']);

        $this->transitioner()->applyLocked($order, 'refund');
        self::assertSame(13, $this->stockEnBase($produit));

        $this->expectException(OrderTransitionException::class);
        try {
            $this->transitioner()->applyLocked($order, 'refund');
        } finally {
            self::assertSame(13, $this->stockEnBase($produit), 'Le second remboursement ne doit pas remettre de stock.');
            self::assertSame('refunded', $this->statutEnBase($order));
        }
    }

    public function testUneCommandeRembourseeNePeutPasEtrePayeeDeNouveau(): void
    {
        $produit = $this->produit(stock: 10);
        $order = $this->commande([[$produit, 2]], ['checkout', 'pay', 'refund']);

        $resultat = $this->processeur()->confirm($order, 'fake', 'FAKE-1');

        self::assertSame(PaymentOutcome::NotPayable, $resultat);
        self::assertSame(10, $this->stockEnBase($produit), 'Aucune décrémentation sur une commande remboursée.');
        self::assertSame(0, $this->courrielsEnFile());
    }

    public function testUnPanierNonPasseNePeutPasEtrePayeNiAbandonneParLePaiement(): void
    {
        $produit = $this->produit(stock: 10);
        $order = $this->commande([[$produit, 2]], []);

        self::assertSame(PaymentOutcome::NotPayable, $this->processeur()->confirm($order, 'fake', 'FAKE-1'));
        self::assertSame('cart', $this->statutEnBase($order));
        self::assertSame(10, $this->stockEnBase($produit));
        self::assertSame(0, $this->courrielsEnFile());
    }

    public function testExpirerOuAnnulerUneCommandeEnAttenteNeToucheJamaisAuStock(): void
    {
        $produit = $this->produit(stock: 10);
        $order = $this->commande([[$produit, 4]]);

        $this->transitioner()->applyLocked($order, 'cancel');

        self::assertSame('cancelled', $this->statutEnBase($order));
        self::assertSame(10, $this->stockEnBase($produit), 'Le stock n\'est pas réservé : l\'annulation ne le modifie pas.');
    }

    public function testExpedierUneCommandeNeModifiePasLeStock(): void
    {
        $produit = $this->produit(stock: 10);
        $order = $this->commande([[$produit, 2]], ['checkout', 'pay']);

        $this->transitioner()->applyLocked($order, 'ship');

        self::assertSame('shipped', $this->statutEnBase($order));
        self::assertSame(10, $this->stockEnBase($produit));
    }
}
