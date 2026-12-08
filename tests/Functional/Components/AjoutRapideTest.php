<?php

declare(strict_types=1);

namespace App\Tests\Functional\Components;

use App\Entity\Product;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AjoutRapideTest extends WebTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private function produit(int $stock = 5, bool $actif = true): Product
    {
        return ProductFactory::createOne([
            'category' => CategoryFactory::createOne(),
            'stock' => $stock,
            'isActive' => $actif,
        ]);
    }

    public function testCarteDuCatalogueContientLeBoutonCompact(): void
    {
        $client = static::createClient();
        $p = $this->produit();

        $client->request('GET', '/catalogue');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.card .add-to-cart--compact button.btn-quick');
        self::assertSelectorExists(\sprintf('button[aria-label="Ajouter %s au panier"]', $p->getName()));
    }

    public function testAjoutCompactEmetCartUpdatedEtConfirme(): void
    {
        $client = static::createClient();
        $p = $this->produit();

        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $p, 'compact' => true], client: $client);
        self::assertCount(0, $bouton->render()->crawler()->filter('input'), 'Aucun champ quantité en variante compacte.');
        self::assertStringNotContainsString('is-added', $bouton->render()->toString());

        $bouton->call('add');

        $this->assertComponentEmitEvent($bouton, 'cart:updated');
        self::assertCount(1, $bouton->render()->crawler()->filter('button.btn-quick.is-added'));
        self::assertSame([$p->getId()->toRfc4122() => 1], $client->getRequest()->getSession()->get('cart'));
    }

    public function testRuptureDesactiveLeBouton(): void
    {
        $client = static::createClient();
        $p = $this->produit(stock: 0);

        $crawler = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $p, 'compact' => true], client: $client)->render()->crawler();

        self::assertCount(1, $crawler->filter('button.btn-quick[disabled]'));
        self::assertStringContainsString('Rupture', $crawler->filter('button')->text());
    }

    public function testFicheProduitInchangee(): void
    {
        $client = static::createClient();
        $p = $this->produit();

        $crawler = $client->request('GET', '/produit/'.$p->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.add-to-cart', 'Ajouter au panier');
        self::assertCount(1, $crawler->filter('.add-to-cart input[type="number"]'));
        self::assertCount(0, $crawler->filter('.add-to-cart--compact'));
    }

    private function selecteur(Product $p, \Symfony\Bundle\FrameworkBundle\KernelBrowser $client): \Symfony\UX\LiveComponent\Test\TestLiveComponent
    {
        return $this->createLiveComponent('AddToCartButtonComponent', ['product' => $p, 'compact' => true], client: $client);
    }

    public function testSelecteurIncrementeEtDecremente(): void
    {
        $client = static::createClient();
        $p = $this->produit(stock: 8);
        $c = $this->selecteur($p, $client);

        self::assertSame('1', $c->render()->crawler()->filter('output.quick-qty-value')->text());
        self::assertCount(1, $c->render()->crawler()->filter('button[aria-label="Diminuer la quantité"][aria-disabled="true"]'));

        $c->call('increment')->call('increment');
        self::assertSame('3', $c->render()->crawler()->filter('output.quick-qty-value')->text());
        self::assertCount(0, $c->render()->crawler()->filter('[aria-disabled="true"]'));

        $c->call('decrement')->call('decrement')->call('decrement');
        self::assertSame('1', $c->render()->crawler()->filter('output.quick-qty-value')->text());
    }

    public function testBorneHauteEstLeResteAjoutable(): void
    {
        $client = static::createClient();
        $p = $this->produit(stock: 3);
        $c = $this->selecteur($p, $client);

        $c->call('increment')->call('increment')->call('increment')->call('increment');
        $crawler = $c->render()->crawler();
        self::assertSame('3', $crawler->filter('output.quick-qty-value')->text());
        self::assertCount(1, $crawler->filter('button[aria-label="Augmenter la quantité"][aria-disabled="true"]'));
    }

    public function testSelecteurLibreMemeAvecUneLigneDejaRemplie(): void
    {
        $client = static::createClient();
        $p = $this->produit(stock: 5);
        $c = $this->selecteur($p, $client);
        $c->call('increment')->call('increment')->call('add'); // 3 au panier

        $c->call('increment')->call('increment')->call('increment')->call('increment');
        $crawler = $c->render()->crawler();
        self::assertSame('5', $crawler->filter('output.quick-qty-value')->text(), 'Borne haute = min(stock, 10), pas le reste.');
        self::assertCount(1, $crawler->filter('button[aria-label="Augmenter la quantité"][aria-disabled="true"]'));
        self::assertCount(0, $crawler->filter('button[aria-label="Diminuer la quantité"][aria-disabled="true"]'));
        self::assertStringNotContainsString('Maximum atteint', $crawler->text());
    }

    public function testPlafondDeDixSurStockEleve(): void
    {
        $client = static::createClient();
        $p = $this->produit(stock: 50);
        $c = $this->selecteur($p, $client);

        for ($i = 0; $i < 15; ++$i) {
            $c->call('increment');
        }
        self::assertSame('10', $c->render()->crawler()->filter('output.quick-qty-value')->text());
    }

    public function testAjoutDeNUnitesMetLaSessionAJourEtRevientAUn(): void
    {
        $client = static::createClient();
        $p = $this->produit(stock: 20);
        $c = $this->selecteur($p, $client);

        $c->call('increment')->call('increment')->call('increment');
        $c->call('add');

        $this->assertComponentEmitEvent($c, 'cart:updated');
        self::assertSame([$p->getId()->toRfc4122() => 4], $client->getRequest()->getSession()->get('cart'));
        self::assertSame('1', $c->render()->crawler()->filter('output.quick-qty-value')->text());
        self::assertCount(1, $c->render()->crawler()->filter('button[aria-label="Augmenter la quantité"]'));
    }

    public function testValeurTrafiqueeAuDelaDuStockEstRamenee(): void
    {
        $client = static::createClient();
        $p = $this->produit(stock: 5);
        $c = $this->selecteur($p, $client);

        $c->set('quantity', 9)->call('add');
        self::assertSame([$p->getId()->toRfc4122() => 5], $client->getRequest()->getSession()->get('cart'));
    }

    public function testSelecteurEtBoutonJamaisBloquesParLeContenuDuPanier(): void
    {
        $client = static::createClient();
        $p = $this->produit(stock: 2);
        $c = $this->selecteur($p, $client);
        $c->call('add')->call('add'); // ligne au maximum

        $crawler = $c->render()->crawler();
        self::assertCount(1, $crawler->filter('.quick-qty'));
        self::assertCount(0, $crawler->filter('button[disabled]'));
        self::assertStringNotContainsString('Maximum atteint', $crawler->text());
    }

    public function testAjoutPlafonneADixAfficheLeMessageDeLimite(): void
    {
        $client = static::createClient();
        $p = $this->produit(stock: 50);
        $c = $this->selecteur($p, $client);
        $c->set('quantity', 8)->call('add');
        $c->set('quantity', 5)->call('add');

        self::assertSame([$p->getId()->toRfc4122() => 10], $client->getRequest()->getSession()->get('cart'));
        $crawler = $c->render()->crawler();
        self::assertStringContainsString('Limite de 10 par article atteinte : quantité ajustée à 10 dans le panier.', $crawler->filter('.quick-message')->text());
        self::assertCount(0, $crawler->filter('.quick-message.form-error'));
        self::assertCount(1, $crawler->filter('button.btn-quick.is-added'), 'Des unités ont été ajoutées.');
    }

    public function testAjoutPlafonneAuStockAfficheLeMessageDeStock(): void
    {
        $client = static::createClient();
        $p = $this->produit(stock: 4);
        $c = $this->selecteur($p, $client);
        $c->set('quantity', 3)->call('add');
        $c->set('quantity', 3)->call('add');

        self::assertSame([$p->getId()->toRfc4122() => 4], $client->getRequest()->getSession()->get('cart'));
        self::assertStringContainsString('Quantité limitée au stock disponible (4).', $c->render()->crawler()->filter('.quick-message')->text());
    }

    public function testLigneDejaAuMaximumNAjouteRienEtNeConfirmePas(): void
    {
        $client = static::createClient();
        $p = $this->produit(stock: 2);
        $c = $this->selecteur($p, $client);
        $c->set('quantity', 2)->call('add');
        $c->call('add');

        self::assertSame([$p->getId()->toRfc4122() => 2], $client->getRequest()->getSession()->get('cart'));
        $crawler = $c->render()->crawler();
        self::assertStringContainsString('Cet article est déjà au maximum dans votre panier (2).', $crawler->filter('.quick-message')->text());
        self::assertCount(0, $crawler->filter('button.btn-quick.is-added-b'), 'Pas de nouvelle confirmation.');
        self::assertCount(0, $crawler->filter('button[disabled]'));
    }

    public function testLigneDejaAuMaximumDeDixMessageNeutre(): void
    {
        $client = static::createClient();
        $p = $this->produit(stock: 50);
        $c = $this->selecteur($p, $client);
        $c->set('quantity', 10)->call('add')->call('add');

        self::assertStringContainsString('Cet article est déjà au maximum dans votre panier (10).', $c->render()->crawler()->filter('.quick-message')->text());
    }

    public function testValeurTrafiqueeAuDessusDuPlafondEstRefusee(): void
    {
        $client = static::createClient();
        $p = $this->produit(stock: 50);
        $c = $this->selecteur($p, $client);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException::class);
        $c->set('quantity', 11)->call('add');
    }

    public function testRuptureSansSelecteur(): void
    {
        $client = static::createClient();
        $p = $this->produit(stock: 0);

        self::assertCount(0, $this->selecteur($p, $client)->render()->crawler()->filter('.quick-qty'));
    }

    public function testFicheProduitSansSelecteurCompact(): void
    {
        $client = static::createClient();
        $p = $this->produit();

        $client->request('GET', '/produit/'.$p->getId()->toRfc4122());
        self::assertSelectorNotExists('.quick-qty');
    }
}
