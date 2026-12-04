<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Product;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Montants en centimes (int) : aucun float.
 *
 * @extends PersistentObjectFactory<Product>
 */
final class ProductFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Product::class;
    }

    /** Produit retiré du catalogue. */
    public function inactive(): static
    {
        return $this->with(['isActive' => false]);
    }

    protected function defaults(): array|callable
    {
        return [
            'category' => CategoryFactory::new(),
            'name' => 'Instrument '.self::faker()->unique()->numerify('####'),
            'description' => self::faker()->paragraph(),
            'priceInCents' => self::faker()->numberBetween(10000, 300000),
            'stock' => self::faker()->numberBetween(0, 10),
            'imageFilename' => null,
            'isActive' => true,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $a): Product {
            return (new Product())
                ->setCategory($a['category'])
                ->setName($a['name'])
                ->setDescription($a['description'])
                ->setPriceInCents($a['priceInCents'])
                ->setStock($a['stock'])
                ->setImageFilename($a['imageFilename'])
                ->setIsActive($a['isActive']);
        });
    }
}
