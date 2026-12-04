<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /** Nombre d'administrateurs en base, hors l'utilisateur indiqué (état persisté, pas l'état en mémoire). */
    public function countAdminsExcept(User $excluded): int
    {
        $table = $this->getClassMetadata()->getTableName();
        $count = $this->getEntityManager()->getConnection()->fetchOne(
            \sprintf('SELECT COUNT(*) FROM %s WHERE roles LIKE :role AND id <> :id', $this->getEntityManager()->getConnection()->quoteSingleIdentifier($table)),
            ['role' => '%"ROLE_ADMIN"%', 'id' => $excluded->getId()->toBinary()],
        );

        return (int) $count;
    }

    /** Remplace le hash par un hash plus récent (appelé automatiquement par Symfony). */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(\sprintf('Instances de "%s" non gérées.', $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->flush();
    }
}
