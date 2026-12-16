<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Tests\Support\AdminTrait;
use App\Tests\Support\ConnexionTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Content-Security-Policy bloquante (test et prod) : les pages ne doivent contenir ni script inline sans nonce,
 * ni attribut `style="…"`, ni gestionnaire `onclick=…` qu'elle bloquerait.
 */
final class ContentSecurityPolicyTest extends WebTestCase
{
    use AdminTrait;
    use ConnexionTrait;
    use Factories;
    use ResetDatabase;

    /** @return iterable<string, array{string}> */
    public static function pagesPubliques(): iterable
    {
        yield 'accueil' => ['/'];
        yield 'catalogue' => ['/catalogue'];
        yield 'catégorie' => ['/catalogue/csp-categorie'];
        yield 'fiche produit' => ['/produit-csp'];
        yield 'panier' => ['/panier'];
        yield 'connexion' => ['/connexion'];
        yield 'inscription' => ['/inscription'];
        yield 'la maison' => ['/la-maison'];
        yield 'service' => ['/service'];
    }

    #[DataProvider('pagesPubliques')]
    public function testLesPagesPubliquesRespectentLaPolitique(string $url): void
    {
        $client = $this->creerClient();
        $category = CategoryFactory::createOne(['name' => 'CSP catégorie', 'slug' => 'csp-categorie']);
        $product = ProductFactory::createOne(['category' => $category, 'name' => 'Produit CSP']);
        if ('/produit-csp' === $url) {
            $url = '/produit/'.$product->getId()->toRfc4122();
        }

        $client->request('GET', $url);

        self::assertResponseIsSuccessful();
        $html = $client->getResponse()->getContent() ?: '';
        self::assertStringContainsString('<meta name="csp-nonce"', $html, 'Turbo lit le nonce de style dans cette balise.');
        $this->verifierPolitique($client->getResponse()->headers->get('Content-Security-Policy'), $html, $url);
    }

    public function testLesPagesDuBackOfficeNePortentPasDeStyleInline(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);

        foreach (['/admin', '/admin/product', '/admin/order', '/admin/user', '/admin/category'] as $url) {
            $client->request('GET', $url);
            self::assertResponseIsSuccessful($url);
            $this->verifierPolitique($client->getResponse()->headers->get('Content-Security-Policy'), $client->getResponse()->getContent() ?: '', $url);
        }
    }

    private function verifierPolitique(?string $politique, string $html, string $contexte = ''): void
    {
        self::assertNotNull($politique, 'En-tête Content-Security-Policy absent. '.$contexte);
        // font-src vaut 'self' comme default-src : Nelmio l'omet de l'en-tête (même effet).
        // Matomo (matomo.cf2m.tech) est autorisé dans script-src, img-src et connect-src.
        foreach (["default-src 'self'", "img-src 'self' data: https://matomo.cf2m.tech", "connect-src 'self' https://matomo.cf2m.tech", "form-action 'self'", "base-uri 'self'", "object-src 'none'", "frame-ancestors 'self'"] as $directive) {
            self::assertStringContainsString($directive, $politique, $contexte);
        }
        self::assertStringNotContainsString("'unsafe-inline'", $politique, $contexte);
        self::assertStringNotContainsString("'unsafe-eval'", $politique, $contexte);
        self::assertSame(1, preg_match("/script-src 'self' https:\/\/matomo\.cf2m\.tech 'nonce-([^']+)'/", $politique, $script), 'script-src avec nonce. '.$contexte);
        self::assertMatchesRegularExpression("/style-src 'self' 'nonce-[^']+'/", $politique, $contexte);

        // L'importmap ne doit contenir aucune URL `data:` (CSS importée depuis le JS) : `script-src 'self'` la bloquerait.
        self::assertStringNotContainsString('data:application/javascript', $html, 'URL data: dans l\'importmap. '.$contexte);
        self::assertDoesNotMatchRegularExpression('/"[^"]+":\s*"data:/', $html, 'URL data: dans l\'importmap. '.$contexte);

        // Tout <script> sans src porte le nonce de l'en-tête.
        preg_match_all('/<script\b([^>]*)>/i', $html, $balises);
        foreach ($balises[1] as $attributs) {
            self::assertStringContainsString('nonce="'.$script[1].'"', $attributs, 'Script sans nonce valide : '.$attributs.' '.$contexte);
        }
        self::assertDoesNotMatchRegularExpression('/<style\b/i', $html, '<style> inline interdit. '.$contexte);
        self::assertDoesNotMatchRegularExpression('/\sstyle="/i', $html, 'Attribut style inline interdit. '.$contexte);
    }
}
