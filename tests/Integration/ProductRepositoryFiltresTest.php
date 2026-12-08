<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Dto\CatalogueQuery;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Repository\ProductRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Critères du catalogue dans ProductRepository::findActivePaginated(). */
final class ProductRepositoryFiltresTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testPrixEnEurosConvertisEnCentimesAvecBornesInclusives(): void
    {
        ProductFactory::createOne(['name' => 'A', 'priceInCents' => 9_999]);
        ProductFactory::createOne(['name' => 'B', 'priceInCents' => 10_000]);
        ProductFactory::createOne(['name' => 'C', 'priceInCents' => 20_000]);
        ProductFactory::createOne(['name' => 'D', 'priceInCents' => 20_001]);

        self::assertSame(['B', 'C'], $this->noms(new CatalogueQuery(priceMin: '100', priceMax: '200', sort: CatalogueQuery::SORT_PRICE_ASC)));
    }

    public function testDisponibiliteCategorieEtActifCombines(): void
    {
        $a = CategoryFactory::createOne();
        $b = CategoryFactory::createOne();
        ProductFactory::createOne(['category' => $a, 'name' => 'Retenu', 'stock' => 1]);
        ProductFactory::createOne(['category' => $a, 'name' => 'Rupture', 'stock' => 0]);
        ProductFactory::createOne(['category' => $a, 'name' => 'Inactif', 'stock' => 5, 'isActive' => false]);
        ProductFactory::createOne(['category' => $b, 'name' => 'Autre catégorie', 'stock' => 5]);

        self::assertSame(['Retenu'], $this->noms(new CatalogueQuery(inStockOnly: true), $a));
    }

    public function testPertinencePlaceLesProduitsEnStockAvant(): void
    {
        ProductFactory::createOne(['name' => 'Épuisé', 'stock' => 0]);
        ProductFactory::createOne(['name' => 'Disponible', 'stock' => 2]);

        self::assertSame(['Disponible', 'Épuisé'], $this->noms(new CatalogueQuery()));
    }

    public function testLeTotalDuPaginateurTientCompteDesFiltres(): void
    {
        ProductFactory::createMany(5, ['stock' => 1]);
        ProductFactory::createMany(4, ['stock' => 0]);

        $resultat = $this->depot()->findActivePaginated(1, null, 2, new CatalogueQuery(inStockOnly: true));

        self::assertCount(5, $resultat);
        self::assertCount(2, iterator_to_array($resultat, false));
    }

    public function testSansCriteresLeComportementHabituelEstConserve(): void
    {
        ProductFactory::createMany(3);

        self::assertCount(3, $this->depot()->findActivePaginated(1, null, 12, null));
    }

    /** @return list<string> */
    private function noms(CatalogueQuery $filtres, ?\App\Entity\Category $categorie = null): array
    {
        return array_map(
            static fn (\App\Entity\Product $p): string => $p->getName(),
            iterator_to_array($this->depot()->findActivePaginated(1, $categorie, 12, $filtres), false),
        );
    }

    private function depot(): ProductRepository
    {
        return self::getContainer()->get(ProductRepository::class);
    }
}
