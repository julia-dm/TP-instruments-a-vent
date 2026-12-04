<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Entity\Product;
use App\Exception\AdminGuardException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;

/** Enregistre un produit modifié dans l'administration avec contrôle de version (verrou optimiste). */
final class ProductAdminUpdater
{
    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * @param bool $requireExpectedVersion vrai pour l'édition par formulaire (version obligatoire) ; faux pour le basculement ajax de « Actif »
     *
     * @throws OptimisticLockException si le produit a changé depuis l'affichage du formulaire
     * @throws AdminGuardException     si la version attendue est absente alors qu'elle est requise
     */
    public function update(Product $product, bool $requireExpectedVersion = true): void
    {
        if ($requireExpectedVersion && !$product->hasExpectedVersion()) {
            throw new AdminGuardException('Modification non enregistrée : la version de la fiche est absente de la requête. Rouvrez la fiche et réessayez.');
        }

        $expected = $product->getExpectedVersion();
        $this->em->lock($product, LockMode::OPTIMISTIC, $expected);
        $this->em->flush();
    }
}
