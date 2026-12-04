<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Factory\UserFactory;
use App\Tests\Support\ConnexionTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Durcissements issus de l'audit : pagination, cache navigateur, route Liip runtime. */
final class SecuriteDurcissementTest extends WebTestCase
{
    use ConnexionTrait;
    use Factories;
    use ResetDatabase;

    /** @return iterable<string, array{string}> */
    public static function pagesInvalides(): iterable
    {
        yield 'entier maximal' => ['9223372036854775807'];
        yield 'dépassement d\'entier' => ['99999999999999999999'];
        yield 'au-dessus de la borne' => ['10001'];
    }

    #[DataProvider('pagesInvalides')]
    public function testUnePageAbsurdeDonneUneErreurClienteEtJamaisUne500(string $page): void
    {
        $client = $this->creerClient();
        $client->request('GET', '/catalogue?page='.$page);

        self::assertGreaterThanOrEqual(400, $client->getResponse()->getStatusCode());
        self::assertLessThan(500, $client->getResponse()->getStatusCode());
    }

    public function testLeMetaTurboNoCacheEstAbsentPourUnAnonymeEtPresentPourUnConnecte(): void
    {
        $client = $this->creerClient();
        $client->request('GET', '/catalogue');
        self::assertSelectorNotExists('meta[name="turbo-cache-control"]');

        UserFactory::createOne(['email' => 'u@test.local', 'plainPassword' => 'motdepasse-1']);
        $this->seConnecter($client, 'u@test.local', 'motdepasse-1');
        $client->request('GET', '/catalogue');
        self::assertSelectorExists('meta[name="turbo-cache-control"][content="no-cache"]');
    }

    public function testLesPagesDeCompteEtDePaiementNeSontJamaisMisesEnCache(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => 'u@test.local', 'plainPassword' => 'motdepasse-1']);
        $this->seConnecter($client, 'u@test.local', 'motdepasse-1');

        foreach (['/compte/commandes', '/commande'] as $url) {
            $client->request('GET', $url);
            self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'), $url);
        }
    }

    public function testLaRouteLiipRuntimeNexistePlusMaisLaRouteFilterOui(): void
    {
        $routes = static::getContainer()->get('router')->getRouteCollection();

        self::assertNull($routes->get('liip_imagine_filter_runtime'));
        self::assertNotNull($routes->get('liip_imagine_filter'));
    }
}
