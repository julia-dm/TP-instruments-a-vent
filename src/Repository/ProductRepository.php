<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Category;
use App\Entity\Product;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Product>
 */
class ProductRepository extends ServiceEntityRepository
{
    public const PER_PAGE = 12;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Product::class);
    }

    /**
     * Produits actifs paginés, éventuellement filtrés par catégorie (catégorie chargée par jointure).
     *
     * @return Paginator<Product>
     */
    public function findActivePaginated(int $page, ?Category $category = null, int $perPage = self::PER_PAGE): Paginator
    {
        $qb = $this->createQueryBuilder('p')
            ->addSelect('c')
            ->join('p.category', 'c')
            ->andWhere('p.isActive = true')
            ->orderBy('p.createdAt', 'DESC')
            ->addOrderBy('p.id', 'DESC')
            ->setFirstResult((max(1, $page) - 1) * $perPage)
            ->setMaxResults($perPage);

        if (null !== $category) {
            $qb->andWhere('p.category = :category')->setParameter('category', $category);
        }

        return new Paginator($qb->getQuery(), fetchJoinCollection: false);
    }

    /**
     * Produits par identifiants (actifs ou non), en une seule requête, indexés par UUID RFC 4122.
     *
     * @param list<string> $ids
     *
     * @return array<string, Product>
     */
    public function findByIds(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        $binaries = array_map(static fn (string $id): string => Uuid::fromString($id)->toBinary(), $ids);

        /** @var list<Product> $found */
        $found = $this->createQueryBuilder('p')
            ->andWhere('p.id IN (:ids)')
            ->setParameter('ids', $binaries, ArrayParameterType::BINARY)
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach ($found as $product) {
            $indexed[$product->getId()->toRfc4122()] = $product;
        }

        return $indexed;
    }

    /**
     * Décrémente le stock de façon atomique : l'UPDATE conditionnel ne réussit que si le stock suffit.
     * À appeler dans une transaction (verrou de ligne posé par l'UPDATE).
     */
    public function decrementStock(Uuid $id, int $quantity): bool
    {
        $affected = $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE product SET stock = stock - :q, version = version + 1 WHERE id = :id AND stock >= :q',
            ['q' => $quantity, 'id' => $id],
            ['q' => ParameterType::INTEGER, 'id' => UuidType::NAME],
        );

        return 1 === $affected;
    }

    /**
     * Remet du stock de façon atomique (remboursement). À appeler dans une transaction.
     * Renvoie false si le produit n'existe plus.
     */
    public function incrementStock(Uuid $id, int $quantity): bool
    {
        $affected = $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE product SET stock = stock + :q, version = version + 1 WHERE id = :id',
            ['q' => $quantity, 'id' => $id],
            ['q' => ParameterType::INTEGER, 'id' => UuidType::NAME],
        );

        return 1 === $affected;
    }

    /** Nombre de produits actifs dont le stock est épuisé. */
    public function countOutOfStock(): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->where('p.isActive = true')
            ->andWhere('p.stock = 0')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Stocks courants (lecture directe en base, sans passer par l'identity map), indexés par UUID RFC 4122.
     *
     * @param list<Uuid> $ids
     *
     * @return array<string, int>
     */
    public function findStocksByIds(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT id, stock FROM product WHERE id IN (:ids)',
            ['ids' => array_map(static fn (Uuid $id): string => $id->toBinary(), $ids)],
            ['ids' => ArrayParameterType::BINARY],
        );

        $stocks = [];
        foreach ($rows as $row) {
            $stocks[Uuid::fromBinary((string) $row['id'])->toRfc4122()] = (int) $row['stock'];
        }

        return $stocks;
    }
}
