<?php

declare(strict_types=1);

namespace App\Tests\Integration\Admin;

use App\Entity\User;
use App\Exception\AdminGuardException;
use App\Factory\UserFactory;
use App\Service\Admin\UserAdminGuard;
use App\Tests\Support\PaiementTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Garde-fous du CRUD utilisateur. */
final class UserAdminGuardTest extends KernelTestCase
{
    use Factories;
    use PaiementTrait;
    use ResetDatabase;

    private function guard(): UserAdminGuard
    {
        return self::getContainer()->get(UserAdminGuard::class);
    }

    public function testUnAdminNePeutPasSeRetirerLeRoleAdmin(): void
    {
        $admin = UserFactory::new()->admin()->create();
        $admin->setRoles([]);

        $this->expectException(AdminGuardException::class);

        $this->guard()->assertCanUpdate($admin, $admin);
    }

    public function testUnAdminPeutSeModifierEnGardantLeRole(): void
    {
        $admin = UserFactory::new()->admin()->create();

        $this->guard()->assertCanUpdate($admin, $admin);

        $this->addToAssertionCount(1);
    }

    public function testUnAdminPeutRetirerLeRoleAdminAUnAutreCompte(): void
    {
        $admin = UserFactory::new()->admin()->create();
        $autre = UserFactory::new()->admin()->create();
        $autre->setRoles([]);

        $this->guard()->assertCanUpdate($admin, $autre);

        $this->addToAssertionCount(1);
    }

    public function testUnAdminNePeutPasSeSupprimer(): void
    {
        $admin = UserFactory::new()->admin()->create();

        $this->expectException(AdminGuardException::class);

        $this->guard()->assertCanDelete($admin, $admin);
    }

    public function testUnUtilisateurAvecDesCommandesNePeutPasEtreSupprime(): void
    {
        $admin = UserFactory::new()->admin()->create();
        $client = UserFactory::createOne();
        $this->commande([[$this->produit(), 1]], ['checkout'], $client);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $client = $em->find(User::class, $client->getId());
        $admin = $em->find(User::class, $admin->getId());
        \assert($client instanceof User && $admin instanceof User);

        try {
            $this->guard()->assertCanDelete($admin, $client);
            self::fail('Un client avec commandes ne doit pas être supprimable.');
        } catch (AdminGuardException $e) {
            self::assertStringContainsString('commandes', $e->getMessage());
        }
    }

    public function testUnUtilisateurSansCommandeEstSupprimablePourUnAutreAdmin(): void
    {
        $admin = UserFactory::new()->admin()->create();
        $client = UserFactory::createOne();

        $this->guard()->assertCanDelete($admin, $client);

        $this->addToAssertionCount(1);
    }

    public function testLeDernierAdminNePeutPasPerdreLeRoleAdmin(): void
    {
        $dernier = UserFactory::new()->admin()->create();
        $dernier->setRoles([]);
        // Administrateur courant « fantôme » : non administrateur en base, donc non compté
        $courant = UserFactory::createOne();

        $this->expectException(AdminGuardException::class);
        $this->expectExceptionMessage('il doit rester au moins un administrateur');

        $this->guard()->assertCanUpdate($courant, $dernier);
    }

    public function testLeDernierAdminNePeutPasEtreSupprime(): void
    {
        $dernier = UserFactory::new()->admin()->create();
        $courant = UserFactory::createOne();

        $this->expectException(AdminGuardException::class);
        $this->expectExceptionMessage('Suppression refusée : il doit rester au moins un administrateur.');

        $this->guard()->assertCanDelete($courant, $dernier);
    }

    public function testUnAdminPeutEtreSupprimeQuandUnAutreExiste(): void
    {
        $courant = UserFactory::new()->admin()->create();
        $autre = UserFactory::new()->admin()->create();

        $this->guard()->assertCanDelete($courant, $autre);

        $this->addToAssertionCount(1);
    }
}
