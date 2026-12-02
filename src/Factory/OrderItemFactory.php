<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Order;
use App\Entity\OrderItem;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * OrderItem est créé uniquement par OrderItem::snapshot() (constructeur privé, entité en lecture
 * seule) : prix, nom et image sont copiés du produit. La ligne est rattachée (et persistée en
 * cascade) par sa commande ; pour une commande complète, préférer OrderFactory::withLines().
 *
 * @extends PersistentObjectFactory<OrderItem>
 */
final class OrderItemFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return OrderItem::class;
    }

    protected function defaults(): array|callable
    {
        return [
            'order' => OrderFactory::new(),
            'product' => ProductFactory::new(),
            'quantity' => self::faker()->numberBetween(1, 3),
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $a): OrderItem {
            \assert($a['order'] instanceof Order);

            return OrderItem::snapshot($a['order'], $a['product'], $a['quantity']);
        });
    }
}
