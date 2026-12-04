<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Embeddable\ShippingAddress;
use App\Entity\Order;
use App\Entity\Product;
use App\Enum\ShippingCountry;
use App\Exception\CartChangedException;
use App\Exception\OrderTotalTooHighException;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\CartService;
use App\Service\OrderPlacer;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Cas limites du passage de commande : produit supprimé entre le panier et le checkout, totaux très élevés. */
final class OrderPlacerCasLimitesTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private Session $session;
    private CartService $cart;
    private OrderPlacer $placer;

    protected function setUp(): void
    {
        self::bootKernel();
        $conteneur = static::getContainer();
        $this->session = new Session(new MockArraySessionStorage());
        $requete = new Request();
        $requete->setSession($this->session);
        $conteneur->get('request_stack')->push($requete);
        $this->cart = $conteneur->get(CartService::class);
        $this->placer = $conteneur->get(OrderPlacer::class);
    }

    private function adresse(): ShippingAddress
    {
        return new ShippingAddress('Jean Dupont', '12 rue des Flûtes', null, '1000', 'Bruxelles', ShippingCountry::Belgique);
    }

    private function produit(int $prix, int $stock = 10): Product
    {
        return ProductFactory::createOne([
            'category' => CategoryFactory::createOne(),
            'priceInCents' => $prix,
            'stock' => $stock,
        ]);
    }

    private function nombreDeCommandes(): int
    {
        static::getContainer()->get(EntityManagerInterface::class)->clear();

        return static::getContainer()->get(EntityManagerInterface::class)->getRepository(Order::class)->count([]);
    }

    public function testUnProduitSupprimeEntreLAffichageEtLeCheckoutRefuseLaCommande(): void
    {
        $client = UserFactory::createOne();
        $garde = $this->produit(1000);
        $supprime = $this->produit(2000);
        $this->cart->add($garde->getId()->toRfc4122());
        $this->cart->add($supprime->getId()->toRfc4122());
        $empreinte = $this->cart->getCart()->fingerprint();

        self::connexionDbal()->executeStatement(
            'DELETE FROM product WHERE id = ?',
            [$supprime->getId()->toBinary()],
        );

        try {
            $this->placer->place($client, $this->adresse(), $empreinte);
            self::fail('Le produit supprimé doit faire échouer le passage de commande.');
        } catch (CartChangedException $e) {
            self::assertNotEmpty($e->getNotices(), 'Un message doit expliquer le retrait du produit.');
        }

        self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande ne doit être créée.');
        self::assertSame(
            [$garde->getId()->toRfc4122() => 1],
            $this->session->get(CartService::SESSION_KEY),
            'Le panier est nettoyé du produit supprimé mais conserve les autres lignes.',
        );
    }

    public function testLeSeulProduitSupprimeDonneUnPanierVideSansCommande(): void
    {
        $client = UserFactory::createOne();
        $produit = $this->produit(1000);
        $this->cart->add($produit->getId()->toRfc4122());
        $empreinte = $this->cart->getCart()->fingerprint();
        self::connexionDbal()->executeStatement('DELETE FROM product WHERE id = ?', [$produit->getId()->toBinary()]);

        $this->expectException(\App\Exception\EmptyCartException::class);
        try {
            $this->placer->place($client, $this->adresse(), $empreinte);
        } finally {
            self::assertSame(0, $this->nombreDeCommandes());
        }
    }

    public function testLeTotalEstExactEnCentimesAvecDesMontantsEleves(): void
    {
        $client = UserFactory::createOne();
        // 3 x 99 999 999 + 7 x 12 345 678 = 386 419 743 centimes : bien au-delà de ce qu'un float 32 bits représente exactement.
        $a = $this->produit(99_999_999);
        $b = $this->produit(12_345_678);
        $this->cart->add($a->getId()->toRfc4122(), 3);
        $this->cart->add($b->getId()->toRfc4122(), 7);

        $order = $this->placer->place($client, $this->adresse(), $this->cart->getCart()->fingerprint());

        self::assertSame(3 * 99_999_999 + 7 * 12_345_678, $order->getTotalInCents());
        self::assertSame(386_419_743, $order->getTotalInCents());
    }

    public function testUnTotalAuDessusDuPlafondEstRefuseSansToucherAuPanier(): void
    {
        // Prix admin maximal (100 000 000 centimes) x 10 x 5 lignes = 5 000 000 000 > plafond métier (4 000 000 000).
        $client = UserFactory::createOne();
        for ($i = 0; $i < 5; ++$i) {
            $this->cart->add($this->produit(100_000_000)->getId()->toRfc4122(), 10);
        }
        $empreinte = $this->cart->getCart()->fingerprint();

        try {
            $this->placer->place($client, $this->adresse(), $empreinte);
            self::fail('Un total de 5 000 000 000 centimes doit être refusé.');
        } catch (OrderTotalTooHighException $e) {
            self::assertStringContainsString('dépasse le maximum autorisé', $e->getMessage());
        }

        self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande ne doit exister en base.');
        self::assertCount(5, $this->session->get(CartService::SESSION_KEY) ?? [], 'Le panier doit être conservé.');
    }

    public function testUnTotalExactementAuPlafondEstAccepte(): void
    {
        $client = UserFactory::createOne();
        for ($i = 0; $i < 4; ++$i) {
            $this->cart->add($this->produit(100_000_000)->getId()->toRfc4122(), 10);
        }
        $order = $this->placer->place($client, $this->adresse(), $this->cart->getCart()->fingerprint());

        self::assertSame(OrderPlacer::MAX_ORDER_TOTAL_IN_CENTS, $order->getTotalInCents());
    }

    private static function connexionDbal(): Connection
    {
        $connexion = static::getContainer()->get('doctrine')->getConnection();
        \assert($connexion instanceof Connection);

        return $connexion;
    }
}
