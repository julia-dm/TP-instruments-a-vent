<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Repository\ProductRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class ProductRepositoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function depot(): ProductRepository
    {
        return static::getContainer()->get(ProductRepository::class);
    }

    public function testExclutLesProduitsInactifs(): void
    {
        $categorie = CategoryFactory::createOne();
        ProductFactory::createMany(3, ['category' => $categorie]);
        ProductFactory::new()->inactive()->many(2)->create(['category' => $categorie]);

        $resultat = $this->depot()->findActivePaginated(1);

        self::assertCount(3, $resultat, 'Seuls les produits actifs sont comptés.');
        foreach ($resultat as $produit) {
            self::assertTrue($produit->isActive());
        }
    }

    public function testPaginationDecoupeParPages(): void
    {
        ProductFactory::createMany(5, ['category' => CategoryFactory::createOne()]);

        $page1 = iterator_to_array($this->depot()->findActivePaginated(1, null, 2), false);
        $page3 = iterator_to_array($this->depot()->findActivePaginated(3, null, 2), false);
        $total = \count($this->depot()->findActivePaginated(1, null, 2));

        self::assertCount(2, $page1);
        self::assertCount(1, $page3, 'La dernière page contient le reste.');
        self::assertSame(5, $total, 'Le total ignore la pagination.');
    }

    public function testFiltreParCategorie(): void
    {
        $a = CategoryFactory::createOne();
        $b = CategoryFactory::createOne();
        ProductFactory::createMany(2, ['category' => $a]);
        ProductFactory::createMany(3, ['category' => $b]);

        self::assertCount(3, $this->depot()->findActivePaginated(1, $b));
    }

    public function testPageNegativeEstRamenee(): void
    {
        ProductFactory::createMany(2, ['category' => CategoryFactory::createOne()]);

        self::assertCount(2, $this->depot()->findActivePaginated(-3));
    }
}
