<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CatalogueTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLaRacineAfficheLaPageDAccueil(): void
    {
        $client = static::createClient();
        $categorie = CategoryFactory::createOne(['name' => 'Clarinettes', 'slug' => 'clarinettes']);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Clarinette en la', 'stock' => 3]);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Clarinette retirée', 'stock' => 3, 'isActive' => false]);

        $crawler = $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertGreaterThan(0, $crawler->filter('main a[href="/catalogue"]')->count(), "L'accueil doit contenir un lien vers /catalogue.");
        self::assertGreaterThan(0, $crawler->filter('main a[href="/catalogue/clarinettes"]')->count(), "L'accueil doit lister les catégories.");
        self::assertSelectorTextContains('main', 'Clarinette en la');
        self::assertSelectorTextNotContains('main', 'Clarinette retirée');
    }

    public function testLAccueilLimiteLesInstrumentsALaUne(): void
    {
        $client = static::createClient();
        ProductFactory::createMany(10, ['category' => CategoryFactory::createOne()]);

        $crawler = $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSame(6, $this->compterProduits($crawler), "L'accueil affiche 6 instruments à la une au plus.");
    }

    public function testLeCatalogueAfficheAuPlusDouzeProduits(): void
    {
        $client = static::createClient();
        ProductFactory::createMany(15, ['category' => CategoryFactory::createOne()]);

        $crawler = $client->request('GET', '/catalogue');

        self::assertResponseIsSuccessful();
        self::assertSame(12, $this->compterProduits($crawler), 'La page 1 doit contenir 12 produits.');

        $crawler = $client->request('GET', '/catalogue?page=2');
        self::assertResponseIsSuccessful('La page 2 existe avec 15 produits.');
        self::assertSame(3, $this->compterProduits($crawler), 'La page 2 doit contenir les 3 produits restants.');
    }

    public function testPageHorsBornesRenvoie404(): void
    {
        $client = static::createClient();
        ProductFactory::createMany(3, ['category' => CategoryFactory::createOne()]);

        $client->request('GET', '/catalogue?page=2');

        self::assertResponseStatusCodeSame(404, 'Une page au-delà de la dernière doit renvoyer 404.');
    }

    public function testPageInvalideNeProvoquePasDErreur500(): void
    {
        $client = static::createClient();
        $client->request('GET', '/catalogue?page=0');

        self::assertLessThan(500, $client->getResponse()->getStatusCode(), 'page=0 ne doit pas produire de 500.');
    }

    public function testFiltreParCategorie(): void
    {
        $client = static::createClient();
        $flutes = CategoryFactory::createOne(['slug' => 'flutes', 'name' => 'Flutes']);
        $oboes = CategoryFactory::createOne(['slug' => 'oboes', 'name' => 'Oboes']);
        ProductFactory::createMany(2, ['category' => $flutes]);
        ProductFactory::createOne(['category' => $oboes, 'name' => 'Hautbois unique']);

        $crawler = $client->request('GET', '/catalogue/oboes');

        self::assertResponseIsSuccessful();
        self::assertSame(1, $this->compterProduits($crawler), 'Seul le produit de la catégorie doit apparaître.');
        self::assertSelectorTextContains('main', 'Hautbois unique');
    }

    public function testCategorieInconnueRenvoie404(): void
    {
        $client = static::createClient();
        $client->request('GET', '/catalogue/inexistante');

        self::assertResponseStatusCodeSame(404);
    }

    public function testFicheProduitActifRepond200(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['name' => 'Saxophone test', 'priceInCents' => 119000]);

        $client->request('GET', '/produit/'.$produit->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Saxophone test');
        self::assertSelectorTextContains('main', '1'."\u{202F}".'190,00');
    }

    public function testFicheProduitInactifRenvoie404(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::new()->inactive()->create();

        $client->request('GET', '/produit/'.$produit->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(404, 'Un produit inactif ne doit pas être consultable.');
    }

    public function testUuidInvalideRenvoie404(): void
    {
        $client = static::createClient();
        $client->request('GET', '/produit/pas-un-uuid');

        self::assertResponseStatusCodeSame(404);
    }

    public function testUuidInconnuRenvoie404(): void
    {
        $client = static::createClient();
        $client->request('GET', '/produit/01900000-0000-7000-8000-000000000000');

        self::assertResponseStatusCodeSame(404);
    }

    private function compterProduits(\Symfony\Component\DomCrawler\Crawler $crawler): int
    {
        return \count(array_unique($crawler->filter('main a[href^="/produit/"]')->extract(['href'])));
    }
}
