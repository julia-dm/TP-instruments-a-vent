<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Dto\RegistrationData;
use App\Entity\User;
use App\Exception\EmailAlreadyUsedException;
use App\Factory\UserFactory;
use App\Service\RegistrationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class RegistrationServiceTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function donnees(string $email, string $motDePasse): RegistrationData
    {
        $d = new RegistrationData();
        $d->email = $email;
        $d->plainPassword = $motDePasse;

        return $d;
    }

    public function testInscriptionPersisteUnUtilisateurAuMotDePasseHache(): void
    {
        $service = static::getContainer()->get(RegistrationService::class);

        $user = $service->register($this->donnees('  Nouveau@Exemple.test', 'motdepasse1'));

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $relu = $em->getRepository(User::class)->find($user->getId());
        self::assertNotNull($relu, 'L\'utilisateur doit être en base.');
        self::assertSame('nouveau@exemple.test', $relu->getEmail());
        self::assertNotSame('motdepasse1', $relu->getPassword());
        self::assertTrue(
            static::getContainer()->get('security.user_password_hasher')->isPasswordValid($relu, 'motdepasse1'),
            'Le hash doit correspondre au mot de passe saisi.',
        );
    }

    public function testEmailDejaPrisLeveEmailAlreadyUsedException(): void
    {
        UserFactory::createOne(['email' => 'pris@exemple.test']);
        $service = static::getContainer()->get(RegistrationService::class);

        $this->expectException(EmailAlreadyUsedException::class);

        $service->register($this->donnees('pris@exemple.test', 'motdepasse1'));
    }
}
