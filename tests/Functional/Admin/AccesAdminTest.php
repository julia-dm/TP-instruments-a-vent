<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Support\AdminTrait;
use App\Tests\Support\ConnexionTrait;
use App\Tests\Support\PaiementTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Contrôle d'accès du back-office et tableau de bord. */
final class AccesAdminTest extends WebTestCase
{
    use AdminTrait;
    use ConnexionTrait;
    use Factories;
    use PaiementTrait;
    use ResetDatabase;

    /** @return iterable<string, array{string}> */
    public static function urlsAdmin(): iterable
    {
        yield 'tableau de bord' => ['/admin'];
        yield 'liste des catégories' => ['/admin/category'];
        yield 'liste des produits' => ['/admin/product'];
        yield 'liste des utilisateurs' => ['/admin/user'];
        yield 'liste des commandes' => ['/admin/order'];
        yield 'nouveau produit' => ['/admin/product/new'];
    }

    #[DataProvider('urlsAdmin')]
    public function testUnAnonymeEstRedirigeVersLaConnexion(string $url): void
    {
        $client = $this->creerClient();
        $client->request('GET', $url);

        self::assertResponseRedirects('http://localhost/connexion', 302, 'Un anonyme doit être redirigé vers la connexion.');
    }

    #[DataProvider('urlsAdmin')]
    public function testUnClientSimpleReçoitUne403(string $url): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => 'client@test.local', 'plainPassword' => 'secret-123']);
        $this->seConnecter($client, 'client@test.local', 'secret-123');

        $client->request('GET', $url);

        self::assertResponseStatusCodeSame(403, 'ROLE_USER ne doit pas accéder à l\'administration.');
    }

    #[DataProvider('urlsAdmin')]
    public function testUnAdministrateurAccedeALaPage(string $url): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);

        $client->request('GET', $url);

        self::assertResponseIsSuccessful('Un administrateur doit accéder à '.$url.'.');
    }

    public function testUneUrlCrudDirecteAvecIdentifiantEstProtegee(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => 'client@test.local', 'plainPassword' => 'secret-123']);
        $produit = ProductFactory::createOne(['category' => CategoryFactory::createOne()]);
        $this->seConnecter($client, 'client@test.local', 'secret-123');

        $client->request('GET', $this->urlAdmin('product', 'edit', $produit->getId()->toRfc4122()));

        self::assertResponseStatusCodeSame(403, 'L\'édition directe d\'un produit doit être refusée au client.');
    }

    public function testLeTableauDeBordAfficheLesTroisCompteurs(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $produitA = $this->produit(stock: 0, nom: 'Rupture A');
        $this->produit(stock: 0, nom: 'Rupture B');
        $this->produit(stock: 4, nom: 'Disponible');
        $this->produit(stock: 0, nom: 'Inactif', actif: false);
        $this->commande([[$produitA, 1]], ['checkout']);
        $this->commande([[$produitA, 1]], ['checkout']);
        $this->commande([[$produitA, 1]], ['checkout', 'pay']);

        $crawler = $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        $cartes = $crawler->filter('a.card');
        self::assertCount(3, $cartes, 'Trois compteurs attendus.');
        $textes = $cartes->each(static fn ($c): string => (string) preg_replace('/\s+/', ' ', trim($c->text())));
        self::assertContains('1 Commandes à expédier', $textes, 'Une commande payée.');
        self::assertContains('2 Commandes en attente de paiement', $textes, 'Deux commandes en attente.');
        self::assertContains('2 Produits en rupture de stock', $textes, 'Deux produits actifs en rupture (l\'inactif est exclu).');
    }

    public function testUnPatchSurUneActionDeTransitionRenvoie405(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = \App\Factory\OrderFactory::createOne()->getId()->toRfc4122();

        $client->request('PATCH', '/admin/order/'.$id.'/ship');

        self::assertResponseStatusCodeSame(405, 'PATCH ne doit pas déclencher une transition.');
    }

    public function testUnGetSurLActionExpedierRenvoie405(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = \App\Factory\OrderFactory::createOne()->getId()->toRfc4122();

        $client->request('GET', '/admin/order/'.$id.'/ship');

        self::assertResponseStatusCodeSame(405, 'GET ne doit pas déclencher une transition.');
    }

    public function testLeKitUiDEasyAdminEstRefuseAUnClientSimple(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => 'client@test.local', 'plainPassword' => 'secret-123']);
        $this->seConnecter($client, 'client@test.local', 'secret-123');

        $client->request('GET', '/admin/_ea_ui_kit');

        self::assertResponseStatusCodeSame(403, 'ROLE_USER ne doit pas voir le kit UI.');
    }
}
