<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Entity\User;
use App\Exception\AdminGuardException;
use App\Repository\UserRepository;

/** Garde-fous du CRUD utilisateur : il doit toujours rester au moins un administrateur. */
final class UserAdminGuard
{
    public function __construct(
        private readonly UserRepository $users,
    ) {
    }

    /**
     * À appeler avant l'enregistrement d'un utilisateur modifié.
     *
     * @throws AdminGuardException
     */
    public function assertCanUpdate(User $current, User $edited): void
    {
        if ($this->isSame($current, $edited) && !\in_array('ROLE_ADMIN', $edited->getRoles(), true)) {
            throw new AdminGuardException('Vous ne pouvez pas vous retirer le rôle administrateur.');
        }
        if (!\in_array('ROLE_ADMIN', $edited->getRoles(), true) && 0 === $this->users->countAdminsExcept($edited)) {
            throw new AdminGuardException('Modification refusée : il doit rester au moins un administrateur.');
        }
    }

    /** @throws AdminGuardException */
    public function assertCanDelete(User $current, User $edited): void
    {
        if ($this->isSame($current, $edited)) {
            throw new AdminGuardException('Vous ne pouvez pas supprimer votre propre compte.');
        }
        if (!$edited->getOrders()->isEmpty()) {
            throw new AdminGuardException('Cet utilisateur a des commandes : il ne peut pas être supprimé.');
        }
        if (0 === $this->users->countAdminsExcept($edited)) {
            throw new AdminGuardException('Suppression refusée : il doit rester au moins un administrateur.');
        }
    }

    private function isSame(User $a, User $b): bool
    {
        return $a->getId()->equals($b->getId());
    }
}
