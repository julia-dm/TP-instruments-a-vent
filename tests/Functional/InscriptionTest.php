<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Factory\UserFactory;
use App\Tests\Support\ConnexionTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class InscriptionTest extends WebTestCase
{
    use ConnexionTrait;
    use Factories;
    use ResetDatabase;

    /** @param array<string, mixed> $champs */
    private function inscrire(KernelBrowser $client, array $champs): void
    {
        $this->posterAvecCsrf($client, '/inscription', ['registration_form' => $champs + ['_token' => self::JETON_CSRF]]);
    }

    private function compterUtilisateurs(): int
    {
        return static::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->count([]);
    }

    public function testInscriptionValideCreeLeCompteEtConnecte(): void
    {
        $client = $this->creerClient();
        $this->inscrire($client, [
            'email' => '  Marie@Exemple.TEST ',
            'plainPassword' => ['first' => 'motdepasse1', 'second' => 'motdepasse1'],
        ]);

        self::assertResponseRedirects('/catalogue', 302, 'Une inscription valide doit rediriger.');

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $user = $em->getRepository(User::class)->findOneBy(['email' => 'marie@exemple.test']);
        self::assertNotNull($user, 'Le compte doit exister avec l\'e-mail normalisé en minuscules.');
        self::assertNotSame('motdepasse1', $user->getPassword(), 'Le mot de passe doit être haché.');
        self::assertSame(
            '[]',
            $em->getConnection()->fetchOne('SELECT roles FROM `user` WHERE email = ?', ['marie@exemple.test']),
            'Aucun rôle ne doit être stocké en base.',
        );
        self::assertContains('ROLE_USER', $user->getRoles());

        $client->followRedirect();
        self::assertSelectorExists('.flash-success', 'Le message flash de bienvenue est attendu.');

        $client->request('GET', '/compte');
        self::assertResponseIsSuccessful('L\'utilisateur doit être connecté après l\'inscription.');
    }

    /** @return iterable<string, array{array<string, mixed>, string|null}> */
    public static function donneesInvalides(): iterable
    {
        $ok = ['first' => 'motdepasse1', 'second' => 'motdepasse1'];
        yield 'email vide' => [['email' => '', 'plainPassword' => $ok], null];
        yield 'mot de passe vide' => [['email' => 'a@b.test', 'plainPassword' => ['first' => '', 'second' => '']], null];
        yield 'email en tableau' => [['email' => ['a'], 'plainPassword' => $ok], null];
        yield 'mots de passe différents' => [['email' => 'a@b.test', 'plainPassword' => ['first' => 'motdepasse1', 'second' => 'autrechose1']], 'identiques'];
        yield 'mot de passe trop court' => [['email' => 'a@b.test', 'plainPassword' => ['first' => 'court', 'second' => 'court']], 'au moins 8'];
        yield 'champ roles injecté' => [['email' => 'a@b.test', 'plainPassword' => $ok, 'roles' => ['ROLE_ADMIN']], null];
    }

    /** @param array<string, mixed> $champs */
    #[\PHPUnit\Framework\Attributes\DataProvider('donneesInvalides')]
    public function testInscriptionInvalideRenvoie422SansCreerDeCompte(array $champs, ?string $messageAttendu): void
    {
        $client = $this->creerClient();
        $this->inscrire($client, $champs);

        self::assertResponseStatusCodeSame(422, 'Une inscription invalide doit renvoyer 422.');
        self::assertSame(0, $this->compterUtilisateurs(), 'Aucun compte ne doit être créé.');
        if (null !== $messageAttendu) {
            self::assertStringContainsString($messageAttendu, (string) $client->getResponse()->getContent());
        }
    }

    public function testEmailDejaPrisAfficheLeMessage(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => 'pris@exemple.test']);
        $this->inscrire($client, [
            'email' => 'PRIS@exemple.test',
            'plainPassword' => ['first' => 'motdepasse1', 'second' => 'motdepasse1'],
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Un compte existe déjà avec cette adresse e-mail.', (string) $client->getResponse()->getContent());
        self::assertSame(1, $this->compterUtilisateurs(), 'Aucun doublon ne doit être créé.');
    }

    public function testLeSixiemePostDInscriptionDansLHeureRenvoie429(): void
    {
        $client = $this->creerClient();
        // Le pool du limiteur est en mémoire : on garde le même noyau entre les requêtes.
        $client->disableReboot();

        for ($i = 1; $i <= 5; ++$i) {
            $this->inscrire($client, ['email' => '', 'plainPassword' => ['first' => '', 'second' => '']]);
            self::assertResponseStatusCodeSame(422, \sprintf('La requête %d doit être acceptée par le limiteur.', $i));
        }

        $this->inscrire($client, ['email' => '', 'plainPassword' => ['first' => '', 'second' => '']]);
        self::assertResponseStatusCodeSame(429, 'La 6e requête doit être limitée.');
    }
}
