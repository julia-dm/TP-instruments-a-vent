<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Filtres du catalogue : prix, disponibilité, tri, catégorie, pagination et cas d'erreur. */
final class CatalogueFiltresTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testFiltreParPrixMinimumEtMaximumEnEuros(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['name' => 'Bon marché', 'priceInCents' => 9_000]);
        ProductFactory::createOne(['name' => 'Milieu de gamme', 'priceInCents' => 50_000]);
        ProductFactory::createOne(['name' => 'Haut de gamme', 'priceInCents' => 200_000]);

        $crawler = $client->request('GET', '/catalogue?prix_min=100&prix_max=1000');

        self::assertResponseIsSuccessful();
        self::assertSame(['Milieu de gamme'], $this->noms($crawler));
    }

    public function testLesBornesDePrixSontInclusives(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['name' => 'Pile 100', 'priceInCents' => 10_000]);
        ProductFactory::createOne(['name' => 'Pile 200', 'priceInCents' => 20_000]);

        $crawler = $client->request('GET', '/catalogue?prix_min=100&prix_max=200');

        self::assertCount(2, $this->noms($crawler));
    }

    public function testFiltreEnStockUniquement(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['name' => 'Disponible', 'stock' => 3]);
        ProductFactory::createOne(['name' => 'Épuisé', 'stock' => 0]);

        $crawler = $client->request('GET', '/catalogue?dispo=1');

        self::assertSame(['Disponible'], $this->noms($crawler));
        self::assertCount(2, $this->noms($client->request('GET', '/catalogue')), 'Sans filtre, les ruptures restent visibles.');
    }

    public function testTriParPrixCroissantEtDecroissant(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['name' => 'B moyen', 'priceInCents' => 20_000, 'stock' => 1]);
        ProductFactory::createOne(['name' => 'A bas', 'priceInCents' => 10_000, 'stock' => 1]);
        ProductFactory::createOne(['name' => 'C haut', 'priceInCents' => 30_000, 'stock' => 1]);

        self::assertSame(['A bas', 'B moyen', 'C haut'], $this->noms($client->request('GET', '/catalogue?tri=prix_asc')));
        self::assertSame(['C haut', 'B moyen', 'A bas'], $this->noms($client->request('GET', '/catalogue?tri=prix_desc')));
    }

    public function testTriParNouveautes(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['name' => 'Ancien', 'stock' => 0]);
        usleep(1_100_000);
        ProductFactory::createOne(['name' => 'Récent', 'stock' => 0]);

        self::assertSame(['Récent', 'Ancien'], $this->noms($client->request('GET', '/catalogue?tri=nouveautes')));
    }

    public function testLesFiltresSeCombinentAvecLaCategorie(): void
    {
        $client = static::createClient();
        $flutes = CategoryFactory::createOne(['slug' => 'flutes', 'name' => 'Flûtes']);
        $oboes = CategoryFactory::createOne(['slug' => 'oboes', 'name' => 'Hautbois']);
        ProductFactory::createOne(['category' => $flutes, 'name' => 'Flûte bon marché', 'priceInCents' => 10_000, 'stock' => 2]);
        ProductFactory::createOne(['category' => $flutes, 'name' => 'Flûte chère', 'priceInCents' => 90_000, 'stock' => 2]);
        ProductFactory::createOne(['category' => $oboes, 'name' => 'Hautbois bon marché', 'priceInCents' => 10_000, 'stock' => 2]);

        $crawler = $client->request('GET', '/catalogue/flutes?prix_max=500&dispo=1');

        self::assertResponseIsSuccessful();
        self::assertSame(['Flûte bon marché'], $this->noms($crawler));
    }

    public function testLesPastillesDeCategorieConserventLesFiltres(): void
    {
        $client = static::createClient();
        CategoryFactory::createOne(['slug' => 'flutes', 'name' => 'Flûtes', 'position' => 1]);
        CategoryFactory::createOne(['slug' => 'oboes', 'name' => 'Hautbois', 'position' => 2]);

        $crawler = $client->request('GET', '/catalogue/flutes?prix_max=500&tri=prix_desc');

        $liens = $crawler->filter('.category-pills a')->extract(['href']);
        self::assertSame(['/catalogue?prix_max=500&tri=prix_desc', '/catalogue/flutes?prix_max=500&tri=prix_desc', '/catalogue/oboes?prix_max=500&tri=prix_desc'], $liens);
        self::assertSame('Flûtes', trim($crawler->filter('.category-pills a.is-active')->text()));
    }

    public function testLaPaginationConserveLesFiltres(): void
    {
        $client = static::createClient();
        ProductFactory::createMany(14, ['stock' => 2, 'priceInCents' => 50_000]);
        ProductFactory::createMany(3, ['stock' => 0, 'priceInCents' => 50_000]);

        $crawler = $client->request('GET', '/catalogue?dispo=1&prix_max=1000&tri=prix_asc');

        self::assertResponseIsSuccessful();
        $suivant = $crawler->filter('.pagination a[rel="next"]');
        self::assertCount(1, $suivant);
        self::assertSame('/catalogue?prix_max=1000&dispo=1&tri=prix_asc&page=2', $suivant->attr('href'));

        $crawler = $client->click($suivant->link());
        self::assertResponseIsSuccessful();
        self::assertCount(2, $this->noms($crawler), 'La page 2 contient les 2 produits en stock restants.');
        self::assertStringContainsString('dispo=1', (string) $crawler->filter('.pagination a[rel="prev"]')->attr('href'));
    }

    public function testEtatVideAvecReinitialisation(): void
    {
        $client = static::createClient();
        $categorie = CategoryFactory::createOne(['slug' => 'flutes', 'name' => 'Flûtes']);
        ProductFactory::createOne(['category' => $categorie, 'priceInCents' => 10_000]);

        $crawler = $client->request('GET', '/catalogue/flutes?prix_min=5000');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Aucun instrument ne correspond à ces critères.');
        self::assertSelectorTextNotContains('main', 'Aucun instrument disponible pour le moment.');
        self::assertCount(0, $crawler->filter('.grid'));
        self::assertSame('/catalogue/flutes', $crawler->filter('.empty-state a')->attr('href'));
    }

    public function testSansFiltreLeCatalogueVideGardeLeMessageHabituel(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/catalogue');

        self::assertSelectorTextContains('main', 'Aucun instrument disponible pour le moment.');
        self::assertCount(0, $crawler->filter('.empty-state'));
        self::assertCount(0, $crawler->filter('.active-filters'));
    }

    public function testLesFiltresActifsSontRetirablesUnParUn(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['stock' => 1, 'priceInCents' => 10_000]);

        $crawler = $client->request('GET', '/catalogue?prix_min=10&dispo=1');

        $liens = $crawler->filter('.active-filters a')->extract(['href']);
        self::assertSame(['/catalogue?dispo=1', '/catalogue?prix_min=10'], $liens);
        self::assertSelectorExists('.filter-actions a.btn-secondary');
    }

    public function testLeNombreDeResultatsEstAffiche(): void
    {
        $client = static::createClient();
        ProductFactory::createMany(3, ['stock' => 1]);

        $client->request('GET', '/catalogue?dispo=1');

        self::assertSelectorTextContains('.results-count', '3 instruments');
    }

    public function testLesProduitsInactifsRestentExclusAvecLesFiltres(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['name' => 'Visible', 'stock' => 2, 'priceInCents' => 10_000]);
        ProductFactory::createOne(['name' => 'Retiré', 'stock' => 2, 'priceInCents' => 10_000, 'isActive' => false]);

        $crawler = $client->request('GET', '/catalogue?prix_max=1000&dispo=1&tri=prix_asc');

        self::assertSame(['Visible'], $this->noms($crawler));
    }

    public function testChampsDePrixVidesAcceptes(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['name' => 'Seul']);

        $crawler = $client->request('GET', '/catalogue?prix_min=&prix_max=&tri=pertinence');

        self::assertResponseIsSuccessful();
        self::assertSame(['Seul'], $this->noms($crawler));
    }

    public function testMinSuperieurAMaxAfficheUnMessageEtLEtatVide(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['priceInCents' => 20_000]);

        $crawler = $client->request('GET', '/catalogue?prix_min=500&prix_max=100');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorTextContains('.filters-error', 'Le prix minimum est supérieur au prix maximum.');
        self::assertSame('500', $crawler->filter('input[name="prix_min"]')->attr('value'));
        self::assertSame('100', $crawler->filter('input[name="prix_max"]')->attr('value'));
        self::assertSelectorTextContains('main', 'Aucun instrument ne correspond à ces critères.');
        self::assertCount(0, $crawler->filter('.grid'));
        self::assertSame('/catalogue', $crawler->filter('.empty-state a')->attr('href'));
        self::assertSelectorExists('.filter-actions a.btn-secondary');
    }

    public function testLesChampsDePrixPortentLesContraintesHtml(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/catalogue');

        foreach (['prix_min', 'prix_max'] as $nom) {
            $champ = $crawler->filter('input[name="'.$nom.'"]');
            self::assertSame('number', $champ->attr('type'));
            self::assertSame('0', $champ->attr('min'));
            self::assertSame('100000', $champ->attr('max'));
            self::assertSame('1', $champ->attr('step'));
            self::assertSame('numeric', $champ->attr('inputmode'));
        }
        self::assertSelectorNotExists('.filters-error');
    }

    /** @return iterable<string, array{string}> */
    public static function parametresInvalides(): iterable
    {
        yield 'prix non numérique' => ['prix_min=abc'];
        yield 'prix décimal' => ['prix_max=12.5'];
        yield 'prix négatif' => ['prix_min=-5'];
        yield 'prix au-delà de la borne' => ['prix_max=100001'];
        yield 'prix gigantesque' => ['prix_max=99999999999999999999'];
        yield 'prix en notation scientifique' => ['prix_max=1e3'];
        yield 'tri inconnu' => ['tri=aleatoire'];
        yield 'tri tableau' => ['tri[]=prix_asc'];
        yield 'dispo invalide' => ['dispo=peut-etre'];
        yield 'prix tableau' => ['prix_min[]=1'];
    }

    #[DataProvider('parametresInvalides')]
    public function testUnParametreInvalideDonneUneErreurClienteJamaisUne500(string $query): void
    {
        $client = static::createClient();
        ProductFactory::createOne();

        $client->request('GET', '/catalogue?'.$query);

        self::assertSame(404, $client->getResponse()->getStatusCode(), $query);
    }

    /** @return list<string> */
    private function noms(Crawler $crawler): array
    {
        return $crawler->filter('.grid .card-title')->each(static fn (Crawler $n): string => trim($n->text()));
    }
}
