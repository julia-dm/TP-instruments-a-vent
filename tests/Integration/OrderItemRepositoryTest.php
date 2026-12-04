<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Repository\OrderItemRepository;
use App\Tests\Support\PaiementTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Suppression de produit : blocage si une commande `pending_payment` le contient. */
final class OrderItemRepositoryTest extends KernelTestCase
{
    use Factories;
    use PaiementTrait;
    use ResetDatabase;

    private function depot(): OrderItemRepository
    {
        return static::getContainer()->get(OrderItemRepository::class);
    }

    public function testVraiSiLeProduitEstDansUneCommandeEnAttenteDePaiement(): void
    {
        $produit = $this->produit();
        $this->commande([[$produit, 1]], ['checkout']);

        self::assertTrue($this->depot()->existsInPendingPaymentOrder($produit));
    }

    /** @return iterable<string, array{0: list<string>}> */
    public static function statutsHorsAttente(): iterable
    {
        yield 'cart' => [[]];
        yield 'paid' => [['checkout', 'pay']];
        yield 'shipped' => [['checkout', 'pay', 'ship']];
        yield 'cancelled' => [['checkout', 'cancel']];
        yield 'refunded' => [['checkout', 'pay', 'refund']];
    }

    /** @param list<string> $transitions */
    #[\PHPUnit\Framework\Attributes\DataProvider('statutsHorsAttente')]
    public function testFauxSiLeProduitEstSeulementDansUneCommandeHorsAttente(array $transitions): void
    {
        $produit = $this->produit();
        $this->commande([[$produit, 1]], $transitions);

        self::assertFalse($this->depot()->existsInPendingPaymentOrder($produit));
    }

    public function testFauxSiLeProduitNAJamaisEteCommande(): void
    {
        $this->commande([[$this->produit(nom: 'Autre'), 1]], ['checkout']);

        self::assertFalse($this->depot()->existsInPendingPaymentOrder($this->produit(nom: 'Jamais commandé')));
    }

    public function testVraiSiAuMoinsUneDesCommandesDuProduitEstEnAttente(): void
    {
        $produit = $this->produit();
        $this->commande([[$produit, 1]], ['checkout', 'pay']);
        $this->commande([[$produit, 1]], ['checkout', 'cancel']);
        $this->commande([[$produit, 2]], ['checkout']);

        self::assertTrue($this->depot()->existsInPendingPaymentOrder($produit));
    }
}
