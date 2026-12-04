<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\OrderItem;
use App\Entity\Product;
use App\Enum\OrderStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * @extends ServiceEntityRepository<OrderItem>
 */
class OrderItemRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OrderItem::class);
    }

    /** Une commande en attente de paiement contient-elle ce produit ? */
    public function existsInPendingPaymentOrder(Product $product): bool
    {
        return false !== $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT 1 FROM order_item oi INNER JOIN `order` o ON o.id = oi.order_id WHERE oi.product_id = :product AND o.status = :status LIMIT 1',
            ['product' => $product->getId(), 'status' => OrderStatus::PendingPayment->value],
            ['product' => UuidType::NAME],
        );
    }
}
