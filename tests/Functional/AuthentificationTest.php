<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Factory\UserFactory;
use App\Tests\Support\ConnexionTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AuthentificationTest extends WebTestCase
{
    use ConnexionTrait;
    use Factories;
    use ResetDatabase;

    public function testLaPageDeConnexionRepond200(): void
    {
        $client = $this->creerClient();
        $client->request('GET', '/connexion');

        self::assertResponseIsSuccessful('La page de connexion doit répondre 200.');
    }

    public function testConnexionReussieDonneAccesAuCompteAvecLEmail(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => 'jean@exemple.test', 'plainPassword' => 'secret-123']);

        $this->seConnecter($client, 'jean@exemple.test', 'secret-123');
        self::assertResponseRedirects(null, 302, 'Une connexion réussie doit rediriger.');

        $client->request('GET', '/compte');
        self::assertResponseIsSuccessful('Le compte doit être accessible une fois connecté.');
        self::assertSelectorTextContains('dd', 'jean@exemple.test', 'L\'e-mail doit être affiché.');
    }

    public function testMauvaisMotDePasseAfficheIdentifiantsInvalides(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => 'jean@exemple.test', 'plainPassword' => 'secret-123']);

        $this->seConnecter($client, 'jean@exemple.test', 'mauvais');
        $client->followRedirect();

        self::assertSelectorTextContains('.flash-error', 'Identifiants invalides.', 'Le message d\'erreur est attendu.');
    }

    public function testUtilisateurConnecteEstRedirigeDepuisConnexionEtInscription(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => 'jean@exemple.test', 'plainPassword' => 'secret-123']);
        $this->seConnecter($client, 'jean@exemple.test', 'secret-123');

        foreach (['/connexion', '/inscription'] as $url) {
            $client->request('GET', $url);
            self::assertResponseRedirects('/catalogue', 302, \sprintf('%s doit rediriger un utilisateur connecté.', $url));
        }
    }

    public function testCompteAnonymeRedirigeVersConnexion(): void
    {
        $client = $this->creerClient();
        $client->request('GET', '/compte');

        self::assertResponseRedirects('http://localhost/connexion', 302, 'Un anonyme doit être renvoyé vers la connexion.');
    }

    public function testDeconnexionEnGetRefusee(): void
    {
        $client = $this->creerClient();
        $client->request('GET', '/deconnexion');

        self::assertResponseStatusCodeSame(405, 'La déconnexion est limitée à POST.');
    }

    public function testDeconnexionEnPostAvecJetonValideDeconnecte(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => 'jean@exemple.test', 'plainPassword' => 'secret-123']);
        $this->seConnecter($client, 'jean@exemple.test', 'secret-123');

        $this->posterAvecCsrf($client, '/deconnexion', ['_csrf_token' => self::JETON_CSRF]);
        self::assertResponseRedirects(null, 302, 'La déconnexion doit rediriger.');

        $client->request('GET', '/compte');
        self::assertResponseRedirects('http://localhost/connexion', 302, 'Après déconnexion, /compte est interdit.');
    }
}
