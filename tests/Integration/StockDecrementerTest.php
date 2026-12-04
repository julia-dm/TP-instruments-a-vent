<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Exception\InsufficientStockException;
use App\Factory\UserFactory;
use App\Service\StockDecrementer;
use App\Tests\Support\PaiementTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Décrémentation atomique du stock : exige une transaction, tout ou rien. */
final class StockDecrementerTest extends KernelTestCase
{
    use Factories;
    use PaiementTrait;
    use ResetDatabase;

    private function decrementer(): StockDecrementer
    {
        return static::getContainer()->get(StockDecrementer::class);
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    public function testDecrementeChaqueProduitDeLaCommande(): void
    {
        $flute = $this->produit(stock: 10, nom: 'Flûte');
        $hautbois = $this->produit(stock: 5, nom: 'Hautbois');
        $order = $this->commande([[$flute, 3], [$hautbois, 2]]);

        $this->em()->wrapInTransaction(fn () => $this->decrementer()->decrementFor($order));

        self::assertSame(7, $this->stockEnBase($flute), 'Le stock de la flûte doit passer de 10 à 7.');
        self::assertSame(3, $this->stockEnBase($hautbois), 'Le stock du hautbois doit passer de 5 à 3.');
    }

    public function testUnMemeProduitSurDeuxLignesEstRegroupe(): void
    {
        $flute = $this->produit(stock: 10, nom: 'Flûte');
        // Commande non persistée : la contrainte d'unicité (commande, produit) n'est pas en jeu ici.
        $order = new Order(UserFactory::createOne());
        OrderItem::snapshot($order, $flute, 3);
        OrderItem::snapshot($order, $flute, 4);

        $this->em()->wrapInTransaction(fn () => $this->decrementer()->decrementFor($order));

        self::assertSame(3, $this->stockEnBase($flute), 'Les deux lignes (3 + 4) doivent être regroupées : 10 - 7 = 3.');
    }

    public function testUnMemeProduitRegroupeDepasseLeStockMemeSiChaqueLigneSuffit(): void
    {
        $flute = $this->produit(stock: 5, nom: 'Flûte');
        $order = new Order(UserFactory::createOne());
        OrderItem::snapshot($order, $flute, 3);
        OrderItem::snapshot($order, $flute, 3);

        try {
            $this->em()->wrapInTransaction(fn () => $this->decrementer()->decrementFor($order));
            self::fail('3 + 3 dépasse le stock de 5 : une exception est attendue.');
        } catch (InsufficientStockException $e) {
            self::assertSame(['Flûte'], $e->getProductNames());
        }

        self::assertSame(5, $this->stockEnBase($flute), 'Le stock ne doit pas bouger.');
    }

    public function testUneDeuxiemeLigneInsuffisanteAnnuleTouteLaDecrementation(): void
    {
        $suffisant = $this->produit(stock: 10, nom: 'Flûte');
        $insuffisant = $this->produit(stock: 1, nom: 'Basson');
        $order = $this->commande([[$suffisant, 4], [$insuffisant, 2]]);

        try {
            $this->em()->wrapInTransaction(fn () => $this->decrementer()->decrementFor($order));
            self::fail('Le basson n\'a pas assez de stock : une exception est attendue.');
        } catch (InsufficientStockException $e) {
            self::assertSame(['Basson'], $e->getProductNames());
        }

        self::assertSame(10, $this->stockEnBase($suffisant), 'Aucun stock ne doit être modifié (rollback de la transaction).');
        self::assertSame(1, $this->stockEnBase($insuffisant));
    }

    public function testUnProduitSupprimeLeveUneException(): void
    {
        $flute = $this->produit(stock: 10, nom: 'Flûte');
        $order = $this->commande([[$flute, 1]]);
        $id = $order->getId();
        $this->connexion()->executeStatement('DELETE FROM product WHERE id = ?', [$flute->getId()->toBinary()]);
        $this->em()->clear();
        $order = $this->em()->find(Order::class, $id);
        \assert($order instanceof Order);
        self::assertNull($order->getItems()[0]->getProduct(), 'ON DELETE SET NULL : la ligne garde son snapshot mais plus de produit.');

        try {
            $this->em()->wrapInTransaction(fn () => $this->decrementer()->decrementFor($order));
            self::fail('Un produit supprimé doit empêcher la décrémentation.');
        } catch (InsufficientStockException $e) {
            self::assertSame(['Flûte'], $e->getProductNames(), 'Le nom du snapshot doit être cité.');
        }
    }

    public function testHorsTransactionLeveUneLogicException(): void
    {
        $order = $this->commande([[$this->produit(stock: 10), 1]]);

        $this->expectException(\LogicException::class);

        $this->decrementer()->decrementFor($order);
    }

    public function testLesProduitsIndisponiblesSontListesSansToucherAuStock(): void
    {
        $ok = $this->produit(stock: 10, nom: 'Flûte');
        $ko = $this->produit(stock: 1, nom: 'Basson');
        $order = $this->commande([[$ok, 2], [$ko, 2]]);

        self::assertSame(['Basson'], $this->decrementer()->unavailableItems($order));
        self::assertSame(10, $this->stockEnBase($ok));
        self::assertSame(1, $this->stockEnBase($ko));
    }
}
