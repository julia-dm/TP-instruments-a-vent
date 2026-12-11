<?php

declare(strict_types=1);

namespace App\Tests\Functional\Components;

use App\Entity\Product;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Service\CartService;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class PanierComposantsTest extends WebTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private function produit(int $stock = 5, int $prix = 123456, bool $actif = true): Product
    {
        $p = ProductFactory::createOne([
            'category' => CategoryFactory::createOne(),
            'stock' => $stock,
            'priceInCents' => $prix,
            'isActive' => $actif,
        ]);

        return $p;
    }

    /**
     * @phpstan-impure Le contenu de la session change entre deux appels.
     *
     * @return array<string, int>|null
     */
    private function sessionPanier(KernelBrowser $client): ?array
    {
        return $client->getRequest()->getSession()->get(CartService::SESSION_KEY);
    }

    private function ajouter(KernelBrowser $client, Product $p, int $quantite = 1): void
    {
        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $p], client: $client);
        if (1 !== $quantite) {
            $bouton->set('quantity', $quantite);
        }
        $bouton->call('add');
    }

    // --- AddToCartButton ---

    public function testAjoutRemplitLaSessionEtEmetCartUpdated(): void
    {
        $client = static::createClient();
        $p = $this->produit();

        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $p], client: $client);
        $bouton->call('add');

        self::assertSame([$p->getId()->toRfc4122() => 1], $this->sessionPanier($client), 'Le produit doit être en session.');
        $this->assertComponentEmitEvent($bouton, 'cart:updated');
        self::assertStringContainsString('Ajouté au panier.', $bouton->render()->toString());
    }

    public function testQuantiteZeroEstRefuseeSansEcritureEnSession(): void
    {
        $client = static::createClient();
        $p = $this->produit();

        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $p], client: $client);
        $bouton->set('quantity', 0);
        $this->appelerEtAttendreRefus($bouton);

        self::assertEmpty($this->sessionPanier($client) ?? [], 'Aucune écriture en session attendue.');
    }

    public function testQuantiteOnzeEstRefuseeSansEcritureEnSession(): void
    {
        $client = static::createClient();
        $p = $this->produit(stock: 50);

        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $p], client: $client);
        $bouton->set('quantity', 11);
        $this->appelerEtAttendreRefus($bouton);

        self::assertEmpty($this->sessionPanier($client) ?? [], 'Aucune écriture en session attendue.');
    }

    private function appelerEtAttendreRefus(\Symfony\UX\LiveComponent\Test\TestLiveComponent $bouton): void
    {
        try {
            $bouton->call('add');
        } catch (\Throwable) {
            return; // exception de validation levée par le client (catchExceptions(false))
        }
        self::assertSame(422, $bouton->response()->getStatusCode(), 'La validation doit échouer (422).');
    }

    public function testProduitEnRuptureAfficheSansBouton(): void
    {
        $client = static::createClient();
        $p = $this->produit(stock: 0);

        $html = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $p], client: $client)->render();

        self::assertStringContainsString('Rupture de stock', $html->toString());
        self::assertCount(0, $html->crawler()->filter('button'), 'Aucun bouton d\'ajout attendu.');
    }

    // --- CartLiveComponent ---

    public function testIncrementDecrementEtLimiteBasse(): void
    {
        $client = static::createClient();
        $p = $this->produit(stock: 5);
        $id = $p->getId()->toRfc4122();
        $this->ajouter($client, $p);

        $panier = $this->createLiveComponent('CartLiveComponent', [], client: $client);
        $panier->call('increment', ['productId' => $id]);
        self::assertSame([$id => 2], $this->sessionPanier($client));

        $panier->call('decrement', ['productId' => $id]);
        self::assertSame([$id => 1], $this->sessionPanier($client));

        $panier->call('decrement', ['productId' => $id]);
        self::assertSame([$id => 1], $this->sessionPanier($client), 'decrement sans effet à 1.');
    }

    public function testIncrementPlafonneAuStock(): void
    {
        $client = static::createClient();
        $p = $this->produit(stock: 2);
        $id = $p->getId()->toRfc4122();
        $this->ajouter($client, $p, 2);

        $this->createLiveComponent('CartLiveComponent', [], client: $client)->call('increment', ['productId' => $id]);

        self::assertSame([$id => 2], $this->sessionPanier($client));
    }

    public function testIncrementPlafonneADixEtDecrementResteLibre(): void
    {
        $client = static::createClient();
        $p = $this->produit(stock: 50);
        $id = $p->getId()->toRfc4122();
        $this->ajouter($client, $p, 10);

        $panier = $this->createLiveComponent('CartLiveComponent', [], client: $client);
        $panier->call('increment', ['productId' => $id]);
        self::assertSame([$id => 10], $this->sessionPanier($client), 'Plafonné à 10 par ligne.');

        $panier->call('decrement', ['productId' => $id]);
        self::assertSame([$id => 9], $this->sessionPanier($client), 'La diminution n\'est jamais bloquée.');
    }

    public function testRemoveEtClear(): void
    {
        $client = static::createClient();
        $a = $this->produit();
        $b = $this->produit();
        $this->ajouter($client, $a);
        $this->ajouter($client, $b);

        $panier = $this->createLiveComponent('CartLiveComponent', [], client: $client);
        $panier->call('remove', ['productId' => $a->getId()->toRfc4122()]);
        self::assertSame([$b->getId()->toRfc4122() => 1], $this->sessionPanier($client));
        $this->assertComponentEmitEvent($panier, 'cart:updated');

        $panier->call('clear');
        self::assertEmpty($this->sessionPanier($client));
        self::assertStringContainsString('Votre panier est vide', $panier->render()->toString());
    }

    public function testTotalAfficheFormateAvecLeFiltrePrice(): void
    {
        $client = static::createClient();
        $p = $this->produit(stock: 5, prix: 123456);
        $this->ajouter($client, $p, 3);

        $html = $this->createLiveComponent('CartLiveComponent', [], client: $client)->render()->toString();

        // 3 x 1 234,56 € = 3 703,68 € : doit correspondre au rendu du filtre `price`.
        $attendu = static::getContainer()->get('twig')->createTemplate('{{ 370368|price }}')->render();
        self::assertStringContainsString($attendu, $html, 'Le total doit être formaté par le filtre price.');
        self::assertStringContainsString('3 article', $html);
    }

    public function testMessageAfficheQuandUnProduitEstDesactiveEntreDeuxRendus(): void
    {
        $client = static::createClient();
        $a = $this->produit();
        $b = $this->produit();
        $this->ajouter($client, $a);
        $this->ajouter($client, $b);

        $panier = $this->createLiveComponent('CartLiveComponent', [], client: $client);
        self::assertStringNotContainsString('n\'est plus disponible', $panier->render()->toString());

        self::connexionDbal()->executeStatement(
            'UPDATE product SET is_active = 0 WHERE id = ?',
            [$b->getId()->toBinary()],
        );

        $html = html_entity_decode($panier->refresh()->render()->toString(), \ENT_QUOTES);
        self::assertStringContainsString('n\'est plus disponible', $html);
        self::assertSame([$a->getId()->toRfc4122() => 1], $this->sessionPanier($client));
    }

    // --- CartCounter ---

    public function testLeCompteurReflueLaQuantiteApresUnAjout(): void
    {
        $client = static::createClient();
        $p = $this->produit();
        $this->ajouter($client, $p, 3);

        self::assertStringContainsString('Panier (3)', $this->createLiveComponent('CartCounter', [], client: $client)->render()->toString());

        $this->ajouter($client, $p, 2);
        $html = $this->createLiveComponent('CartCounter', [], client: $client)->emit('cart:updated')->render()->toString();
        self::assertStringContainsString('Panier (5)', $html, 'Le compteur doit se mettre à jour sur cart:updated.');
    }

    private static function connexionDbal(): Connection
    {
        $connexion = static::getContainer()->get('doctrine')->getConnection();
        \assert($connexion instanceof Connection);

        return $connexion;
    }
}
