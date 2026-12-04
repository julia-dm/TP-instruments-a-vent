<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Product;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\CartService;
use App\Tests\Support\ConnexionTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class PanierTest extends WebTestCase
{
    use ConnexionTrait;
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private function produit(int $prix = 123456): Product
    {
        return ProductFactory::createOne([
            'category' => CategoryFactory::createOne(),
            'stock' => 5,
            'priceInCents' => $prix,
        ]);
    }

    private function ajouter(KernelBrowser $client, Product $p, int $quantite): void
    {
        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $p], client: $client);
        if (1 !== $quantite) {
            $bouton->set('quantity', $quantite);
        }
        $bouton->call('add');
    }

    public function testPanierAnonymeVideRepond200(): void
    {
        $client = $this->creerClient();
        $client->request('GET', '/panier');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.cart', 'Votre panier est vide');
    }

    public function testPanierAvecArticlesAfficheLignesTotalEtCompteur(): void
    {
        $client = $this->creerClient();
        $a = $this->produit(123456);
        $b = $this->produit(5000);
        $this->ajouter($client, $a, 2);
        $this->ajouter($client, $b, 1);

        $crawler = $client->request('GET', '/panier');

        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('.cart-table tbody tr'), 'Deux lignes attendues.');
        $total = (string) preg_replace('/\s+/u', ' ', $crawler->filter('.cart-table tfoot .price')->text());
        self::assertStringContainsString('2 519,12', $total, 'Total attendu : 2 x 1 234,56 + 50,00.');
        self::assertSelectorTextContains('.cart-table tbody', $a->getName());

        $client->request('GET', '/catalogue');
        self::assertSelectorTextContains('header', 'Panier (3)', 'Le compteur de l\'en-tête doit indiquer 3 articles.');
    }

    public function testLeBoutonDAjoutEstSurLaFicheProduit(): void
    {
        $client = $this->creerClient();
        $p = $this->produit();

        $crawler = $client->request('GET', '/produit/'.$p->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.add-to-cart'), 'La fiche produit doit contenir le composant d\'ajout.');
        self::assertSelectorTextContains('.add-to-cart', 'Ajouter au panier');
    }

    public function testPanierConserveApresConnexion(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => 'jean@exemple.test', 'plainPassword' => 'secret-123']);
        $p = $this->produit();
        $this->ajouter($client, $p, 2);

        $this->seConnecter($client, 'jean@exemple.test', 'secret-123');
        self::assertResponseRedirects();

        $client->request('GET', '/panier');
        self::assertSelectorTextContains('.cart-table tbody', $p->getName(), 'Le panier doit survivre à la connexion.');
        self::assertSame([$p->getId()->toRfc4122() => 2], $client->getRequest()->getSession()->get(CartService::SESSION_KEY));
    }

    public function testPanierVideApresDeconnexion(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => 'jean@exemple.test', 'plainPassword' => 'secret-123']);
        $this->seConnecter($client, 'jean@exemple.test', 'secret-123');
        $p = $this->produit();
        $this->ajouter($client, $p, 2);

        $this->posterAvecCsrf($client, '/deconnexion', ['_csrf_token' => self::JETON_CSRF]);
        self::assertResponseRedirects();

        $client->request('GET', '/panier');
        self::assertSelectorTextContains('.cart', 'Votre panier est vide', 'Le panier doit être vidé à la déconnexion.');
    }
}
