<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Embeddable\ShippingAddress;
use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Order>
 */
class OrderRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Order::class);
    }

    /**
     * Commandes passées du client (hors `cart`), les plus récentes d'abord.
     *
     * @return list<Order>
     */
    public function findPlacedByCustomer(User $customer): array
    {
        /** @var list<Order> */
        return $this->createQueryBuilder('o')
            ->where('o.customer = :customer')
            ->andWhere('o.status != :cart')
            ->setParameter('customer', $customer->getId(), UuidType::NAME)
            ->setParameter('cart', OrderStatus::Cart)
            ->orderBy('o.placedAt', 'DESC')
            ->addOrderBy('o.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /** Null si la commande n'existe pas ou appartient à un autre client. */
    public function findOneByIdAndCustomer(Uuid $id, User $customer): ?Order
    {
        return $this->createQueryBuilder('o')
            ->addSelect('i')
            ->leftJoin('o.items', 'i')
            ->where('o.id = :id')
            ->andWhere('o.customer = :customer')
            ->setParameter('id', $id, UuidType::NAME)
            ->setParameter('customer', $customer->getId(), UuidType::NAME)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** Adresse de la dernière commande du client, pour pré-remplir le checkout. */
    public function findLatestShippingAddress(User $customer): ?ShippingAddress
    {
        $order = $this->createQueryBuilder('o')
            ->where('o.customer = :customer')
            ->andWhere('o.shippingAddress.fullName IS NOT NULL')
            ->setParameter('customer', $customer->getId(), UuidType::NAME)
            ->orderBy('o.createdAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $order?->getShippingAddress();
    }

    public function countByStatus(OrderStatus $status): int
    {
        return (int) $this->createQueryBuilder('o')
            ->select('COUNT(o.id)')
            ->where('o.status = :status')
            ->setParameter('status', $status)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Identifiants des commandes en attente de paiement passées avant le seuil.
     *
     * @return list<Uuid>
     */
    public function findExpiredPendingPaymentIds(\DateTimeImmutable $placedBefore): array
    {
        /** @var list<array{id: Uuid}> $rows */
        $rows = $this->createQueryBuilder('o')
            ->select('o.id')
            ->where('o.status = :status')
            ->andWhere('o.placedAt < :before')
            ->setParameter('status', OrderStatus::PendingPayment)
            ->setParameter('before', $placedBefore, Types::DATETIME_IMMUTABLE)
            ->orderBy('o.placedAt', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map(static fn (array $row): Uuid => $row['id'], $rows);
    }
}
