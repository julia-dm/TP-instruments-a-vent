<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Category;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Category>
 */
final class CategoryFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Category::class;
    }

    protected function defaults(): array|callable
    {
        return [
            'name' => self::faker()->unique()->words(2, true),
            'slug' => self::faker()->unique()->slug(2),
            'description' => self::faker()->sentence(),
            'position' => 0,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $a): Category {
            return (new Category())
                ->setName($a['name'])
                ->setSlug($a['slug'])
                ->setDescription($a['description'])
                ->setPosition($a['position']);
        });
    }
}
