<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class PagesEditorialesTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    /**
     * @return iterable<string, array{string}>
     */
    public static function urls(): iterable
    {
        yield 'La Maison' => ['/la-maison'];
        yield 'Service' => ['/service'];
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function pages(): iterable
    {
        yield 'La Maison' => ['/la-maison', 'La Maison', 'Une certaine idée de la facture des bois'];
        yield 'Service' => ['/service', 'Service', 'entretien et le réglage'];
    }

    #[DataProvider('pages')]
    public function testLaPageRepondEtPorteSonTitre(string $url, string $titre, string $texte): void
    {
        $client = static::createClient();
        $client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('title', $titre);
        self::assertSelectorTextContains('h1', $texte);
        self::assertStringNotContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
    }

    #[DataProvider('urls')]
    public function testLesLiensSontDansLaNavigationEtLePiedDePage(string $url): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', $url);

        self::assertCount(1, $crawler->filter(\sprintf('nav[aria-label="Navigation principale"] a[href="%s"][aria-current="page"]', $url)));
        self::assertCount(1, $crawler->filter(\sprintf('footer a[href="%s"]', $url)));
        self::assertCount(0, $crawler->filter('nav[aria-label="Navigation principale"] a[aria-current="page"]:not([href="'.$url.'"])'));
    }

    public function testLeServiceAfficheLesCoordonneesFictives(): void
    {
        $client = static::createClient();
        $client->request('GET', '/service');

        self::assertSelectorExists('a[href="mailto:atelier@instruments.test"]');
        self::assertSelectorTextContains('main', 'démonstration');
        self::assertSelectorExists('main a[href="/catalogue"]');
    }

    public function testLeBoutonDeThemeEtLeScriptDeTeteSontPresents(): void
    {
        $client = static::createClient();

        foreach (['/', '/la-maison', '/service', '/catalogue'] as $url) {
            $crawler = $client->request('GET', $url);

            self::assertResponseIsSuccessful();
            $bouton = $crawler->filter('[data-controller~="theme"] button[type="button"][aria-pressed]');
            self::assertCount(1, $bouton, $url);
            self::assertSame('Activer le thème sombre', $bouton->attr('aria-label'));
            self::assertCount(1, $crawler->filterXPath('//head/script[contains(text(), "prefers-color-scheme")]'), $url);
        }
    }

    public function testLeScriptDeTeteSePlaceAvantLesFeuillesDeStyle(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');
        $html = (string) $client->getResponse()->getContent();

        $script = strpos($html, "getItem('theme')");
        $feuille = strpos($html, 'rel="stylesheet"');
        self::assertNotFalse($script);
        self::assertNotFalse($feuille);
        self::assertLessThan($feuille, $script);
    }
}
