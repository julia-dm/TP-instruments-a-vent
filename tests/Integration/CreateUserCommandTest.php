<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\User;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Commande `app:user:create` : mot de passe jamais en argument (variable d'environnement ou saisie cachée). */
final class CreateUserCommandTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    protected function tearDown(): void
    {
        $this->definirMotDePasse(null);
        parent::tearDown();
    }

    private function definirMotDePasse(?string $valeur): void
    {
        if (null === $valeur) {
            unset($_ENV['APP_USER_PASSWORD'], $_SERVER['APP_USER_PASSWORD']);
            putenv('APP_USER_PASSWORD');

            return;
        }
        $_ENV['APP_USER_PASSWORD'] = $_SERVER['APP_USER_PASSWORD'] = $valeur;
        putenv('APP_USER_PASSWORD='.$valeur);
    }

    private function commande(): CommandTester
    {
        $kernel = self::bootKernel();

        return new CommandTester((new Application($kernel))->find('app:user:create'));
    }

    private function utilisateur(string $email): ?User
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(User::class)->findOneBy(['email' => $email]);
    }

    public function testCreeUnClientAvecLeMotDePasseDeLEnvironnement(): void
    {
        $this->definirMotDePasse('un-mot-de-passe-solide');
        $tester = $this->commande();

        $statut = $tester->execute(['email' => 'Nouveau@Exemple.test']);

        self::assertSame(Command::SUCCESS, $statut);
        $user = $this->utilisateur('nouveau@exemple.test');
        self::assertNotNull($user, 'E-mail normalisé en minuscules.');
        self::assertSame(['ROLE_USER'], $user->getRoles());
        self::assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, 'un-mot-de-passe-solide'));
        self::assertStringNotContainsString('un-mot-de-passe-solide', $tester->getDisplay(), 'Le mot de passe n\'est jamais affiché.');
    }

    public function testCreeUnAdministrateurAvecLOption(): void
    {
        $this->definirMotDePasse('un-mot-de-passe-solide');

        $statut = $this->commande()->execute(['email' => 'chef@exemple.test', '--admin' => true]);

        self::assertSame(Command::SUCCESS, $statut);
        self::assertContains('ROLE_ADMIN', $this->utilisateur('chef@exemple.test')?->getRoles() ?? []);
    }

    public function testRefuseUnEmailInvalide(): void
    {
        $this->definirMotDePasse('un-mot-de-passe-solide');

        $statut = $this->commande()->execute(['email' => 'pas-un-email']);

        self::assertSame(Command::FAILURE, $statut);
    }

    public function testRefuseUnEmailDejaUtilise(): void
    {
        $this->definirMotDePasse('un-mot-de-passe-solide');
        $tester = $this->commande();
        UserFactory::createOne(['email' => 'pris@exemple.test']);

        $statut = $tester->execute(['email' => 'pris@exemple.test']);

        self::assertSame(Command::FAILURE, $statut);
        self::assertStringContainsString('existe déjà', $tester->getDisplay());
    }

    public function testRefuseUnMotDePasseTropCourt(): void
    {
        $this->definirMotDePasse('court');
        $tester = $this->commande();

        $statut = $tester->execute(['email' => 'court@exemple.test']);

        self::assertSame(Command::FAILURE, $statut);
        self::assertNull($this->utilisateur('court@exemple.test'));
    }

    public function testSansMotDePasseNiModeInteractifLaCommandeEchoue(): void
    {
        $tester = $this->commande();

        $statut = $tester->execute(['email' => 'sans@exemple.test'], ['interactive' => false]);

        self::assertSame(Command::FAILURE, $statut);
        self::assertStringContainsString('APP_USER_PASSWORD', $tester->getDisplay());
        self::assertNull($this->utilisateur('sans@exemple.test'));
    }

    public function testLeMotDePasseNEstPasUnArgument(): void
    {
        $commande = (new Application(self::bootKernel()))->find('app:user:create');

        self::assertSame(['email'], array_keys($commande->getDefinition()->getArguments()), 'Seul l\'e-mail est un argument : le mot de passe n\'apparaît jamais dans la ligne de commande.');
    }
}
