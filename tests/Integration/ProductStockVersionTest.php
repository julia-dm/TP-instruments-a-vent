<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Repository\ProductRepository;
use App\Tests\Support\PaiementTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Les ajustements atomiques de stock incrémentent `version` (verrou optimiste de l'administration). */
final class ProductStockVersionTest extends KernelTestCase
{
    use Factories;
    use PaiementTrait;
    use ResetDatabase;

    private function depot(): ProductRepository
    {
        return static::getContainer()->get(ProductRepository::class);
    }

    private function versionEnBase(\App\Entity\Product $produit): int
    {
        return (int) $this->connexion()->fetchOne('SELECT version FROM product WHERE id = ?', [$produit->getId()->toBinary()]);
    }

    public function testUnProduitNeufADeLaVersionUn(): void
    {
        self::assertSame(1, $this->versionEnBase($this->produit()));
    }

    public function testDecrementStockIncrementeLaVersion(): void
    {
        $produit = $this->produit(stock: 5);

        self::assertTrue($this->depot()->decrementStock($produit->getId(), 2));

        self::assertSame(3, $this->stockEnBase($produit));
        self::assertSame(2, $this->versionEnBase($produit));
    }

    public function testDecrementStockRefuseNeToucheNiAuStockNiALaVersion(): void
    {
        $produit = $this->produit(stock: 1);

        self::assertFalse($this->depot()->decrementStock($produit->getId(), 2));

        self::assertSame(1, $this->stockEnBase($produit));
        self::assertSame(1, $this->versionEnBase($produit), 'Aucune écriture : la version ne bouge pas.');
    }

    public function testIncrementStockIncrementeLeStockEtLaVersion(): void
    {
        $produit = $this->produit(stock: 5);

        self::assertTrue($this->depot()->incrementStock($produit->getId(), 4));

        self::assertSame(9, $this->stockEnBase($produit));
        self::assertSame(2, $this->versionEnBase($produit));
    }

    public function testIncrementStockSurProduitInexistanteRenvoieFalse(): void
    {
        self::assertFalse($this->depot()->incrementStock(\Symfony\Component\Uid\Uuid::v7(), 1));
    }

    public function testCountOutOfStockCompteLesActifsEnRuptureSeulement(): void
    {
        $this->produit(stock: 0, nom: 'Rupture 1');
        $this->produit(stock: 0, nom: 'Rupture 2');
        $this->produit(stock: 0, nom: 'Rupture inactive', actif: false);
        $this->produit(stock: 3, nom: 'En stock');

        self::assertSame(2, $this->depot()->countOutOfStock());
    }
}
