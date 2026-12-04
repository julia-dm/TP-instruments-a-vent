<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class OrderItemsTest extends TestCase
{
    private function commande(): Order
    {
        $order = new Order(new User());
        OrderItem::snapshot($order, (new Product())->setName('Flûte')->setPriceInCents(1999)->setStock(5)->setIsActive(true), 2);

        return $order;
    }

    public function testGetItemsRenvoieUnTableauListe(): void
    {
        $items = $this->commande()->getItems();

        self::assertIsArray($items);
        self::assertTrue(array_is_list($items));
        self::assertContainsOnlyInstancesOf(OrderItem::class, $items);
        self::assertCount(1, $items);
    }

    public function testModifierLeTableauRenvoyeNAffectePasLaCommande(): void
    {
        $order = $this->commande();

        $items = $order->getItems();
        $items[] = $items[0];
        array_shift($items);
        $items = [];

        self::assertCount(1, $order->getItems(), 'La commande ne doit pas être modifiée par le tableau renvoyé.');
        self::assertSame(3998, $order->getTotalInCents());
    }
}
