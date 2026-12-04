<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Category;
use App\Entity\Product;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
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
}
