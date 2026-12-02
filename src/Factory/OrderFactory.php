<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Une commande n'a pas de setStatus() : elle naît à l'état initial `cart` (l'avancement relève du
 * workflow `order_process`, étape 9). Les lignes sont créées via OrderItem::snapshot() ; le total
 * est recalculé par l'entité à partir de montants en centimes.
 *
 * @extends PersistentObjectFactory<Order>
 */
final class OrderFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Order::class;
    }

    /**
     * @param list<array{0: Product, 1: int}> $lignes paires [produit, quantité]
     */
    public function withLines(array $lignes): static
    {
        return $this->with(['lines' => $lignes]);
    }

    protected function defaults(): array|callable
    {
        return [
            'customer' => UserFactory::new(),
            'lines' => [],
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $a): Order {
            $order = new Order($a['customer']);
            foreach ($a['lines'] as [$produit, $quantite]) {
                OrderItem::snapshot($order, $produit, $quantite);
            }

            return $order;
        });
    }
}
