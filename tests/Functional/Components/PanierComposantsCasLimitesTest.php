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

/** Cas limites des composants Live du panier : identifiants invalides, produit retiré entre le rendu et l'action. */
final class PanierComposantsCasLimitesTest extends WebTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private function produit(int $stock = 5, bool $actif = true): Product
    {
        return ProductFactory::createOne([
            'category' => CategoryFactory::createOne(),
            'stock' => $stock,
            'priceInCents' => 1999,
            'isActive' => $actif,
        ]);
    }

    /** @return array<string, int> */
    private function sessionPanier(KernelBrowser $client): array
    {
        return $client->getRequest()->getSession()->get(CartService::SESSION_KEY) ?? [];
    }

    public function testActionsSurUnIdentifiantInvalideOuInconnuNeModifientPasLePanier(): void
    {
        $client = static::createClient();
        $p = $this->produit();
        $id = $p->getId()->toRfc4122();
        $this->createLiveComponent('AddToCartButtonComponent', ['product' => $p], client: $client)->call('add');

        $panier = $this->createLiveComponent('CartLiveComponent', [], client: $client);
        foreach (['pas-un-uuid', '', '00000000-0000-7000-8000-000000000000', "'; DROP TABLE product; --"] as $mauvais) {
            $panier->call('increment', ['productId' => $mauvais]);
            $panier->call('decrement', ['productId' => $mauvais]);
            $panier->call('remove', ['productId' => $mauvais]);
        }

        self::assertSame([$id => 1], $this->sessionPanier($client), 'Le panier ne doit pas être altéré par des identifiants invalides.');
    }

    public function testAjoutDUnProduitDesactiveEntreLeRenduEtLActionAfficheIndisponible(): void
    {
        $client = static::createClient();
        $p = $this->produit();
        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $p], client: $client);

        self::connexionDbal()->executeStatement(
            'UPDATE product SET is_active = 0 WHERE id = ?',
            [$p->getId()->toBinary()],
        );
        $bouton->call('add');

        self::assertSame([], $this->sessionPanier($client), 'Un produit désactivé ne doit pas entrer au panier.');
        self::assertStringContainsString('Produit indisponible.', $bouton->render()->toString());
    }

    public function testAjoutDUnProduitEpuiseEntreLeRenduEtLActionAfficheIndisponible(): void
    {
        $client = static::createClient();
        $p = $this->produit(stock: 3);
        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $p], client: $client);

        self::connexionDbal()->executeStatement(
            'UPDATE product SET stock = 0 WHERE id = ?',
            [$p->getId()->toBinary()],
        );
        $bouton->call('add');

        self::assertSame([], $this->sessionPanier($client));
        self::assertStringContainsString('Produit indisponible.', $bouton->render()->toString());
    }

    public function testAjoutAuDelaDuStockAfficheLeMessagePlafonne(): void
    {
        $client = static::createClient();
        $p = $this->produit(stock: 2);
        $id = $p->getId()->toRfc4122();
        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $p], client: $client);
        $bouton->set('quantity', 5);

        $bouton->call('add');

        self::assertSame([$id => 2], $this->sessionPanier($client));
        self::assertStringContainsString('Quantité limitée au stock disponible (2).', $bouton->render()->toString());
    }

    public function testQuantiteNegativeEstRefuseeSansEcritureEnSession(): void
    {
        $client = static::createClient();
        $p = $this->produit();
        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $p], client: $client);
        $bouton->set('quantity', -3);

        try {
            $bouton->call('add');
        } catch (\Throwable) {
            // exception de validation levée côté client de test
        }

        self::assertSame([], $this->sessionPanier($client), 'Une quantité négative ne doit rien écrire en session.');
    }

    public function testLePanierAffichePlafonneLaQuantiteQuandLeStockBaisseEntreDeuxRendus(): void
    {
        $client = static::createClient();
        $p = $this->produit(stock: 5);
        $id = $p->getId()->toRfc4122();
        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $p], client: $client);
        $bouton->set('quantity', 4);
        $bouton->call('add');

        self::connexionDbal()->executeStatement(
            'UPDATE product SET stock = 2 WHERE id = ?',
            [$p->getId()->toBinary()],
        );
        $html = html_entity_decode($this->createLiveComponent('CartLiveComponent', [], client: $client)->render()->toString(), \ENT_QUOTES);

        self::assertStringContainsString('a été réduite à 2', $html);
        self::assertSame([$id => 2], $this->sessionPanier($client));
    }

    private static function connexionDbal(): Connection
    {
        $connexion = static::getContainer()->get('doctrine')->getConnection();
        \assert($connexion instanceof Connection);

        return $connexion;
    }
}
