<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Product;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Repository\ProductRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class ProductRepositoryFeaturedTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testExclutLesProduitsInactifsEtRespecteLaLimite(): void
    {
        $categorie = CategoryFactory::createOne();
        ProductFactory::createMany(5, ['category' => $categorie, 'stock' => 2]);
        ProductFactory::createOne(['category' => $categorie, 'stock' => 2, 'isActive' => false, 'name' => 'Retiré']);

        $featured = $this->repository()->findFeatured(4);

        self::assertCount(4, $featured);
        foreach ($featured as $product) {
            self::assertTrue($product->isActive());
            self::assertNotSame('Retiré', $product->getName());
        }
    }

    public function testPlaceLesProduitsEnStockAvantLesRuptures(): void
    {
        $categorie = CategoryFactory::createOne();
        ProductFactory::createOne(['category' => $categorie, 'stock' => 0, 'name' => 'Épuisé']);
        ProductFactory::createOne(['category' => $categorie, 'stock' => 4, 'name' => 'Disponible']);

        $featured = $this->repository()->findFeatured(2);

        self::assertSame('Disponible', $featured[0]->getName());
        self::assertSame('Épuisé', $featured[1]->getName());
    }

    public function testVarieLesCategories(): void
    {
        $a = CategoryFactory::createOne(['slug' => 'cat-a', 'name' => 'A']);
        $b = CategoryFactory::createOne(['slug' => 'cat-b', 'name' => 'B']);
        ProductFactory::createMany(4, ['category' => $a, 'stock' => 1]);
        ProductFactory::createMany(2, ['category' => $b, 'stock' => 1]);

        $featured = $this->repository()->findFeatured(3);

        $slugs = array_map(static fn (Product $p): ?string => $p->getCategory()?->getSlug(), $featured);
        self::assertContains('cat-a', $slugs);
        self::assertContains('cat-b', $slugs, 'Les catégories doivent être alternées.');
    }

    public function testLimiteNulleRenvoieUneListeVide(): void
    {
        self::assertSame([], $this->repository()->findFeatured(0));
    }

    private function repository(): ProductRepository
    {
        return self::getContainer()->get(ProductRepository::class);
    }
}
