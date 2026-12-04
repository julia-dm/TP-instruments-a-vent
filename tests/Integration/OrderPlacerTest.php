<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Embeddable\ShippingAddress;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Enum\ShippingCountry;
use App\Exception\CartChangedException;
use App\Exception\EmptyCartException;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\CartService;
use App\Service\OrderPlacer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderPlacerTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private Session $session;
    private CartService $cart;
    private OrderPlacer $placer;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $conteneur = static::getContainer();

        $this->session = new Session(new MockArraySessionStorage());
        $requete = new Request();
        $requete->setSession($this->session);
        $conteneur->get('request_stack')->push($requete);

        $this->em = $conteneur->get(EntityManagerInterface::class);
        $this->cart = $conteneur->get(CartService::class);
        $this->placer = $conteneur->get(OrderPlacer::class);
    }

    private function adresse(): ShippingAddress
    {
        return new ShippingAddress('Jean Dupont', '12 rue des Flûtes', 'Bât. B', '1000', 'Bruxelles', ShippingCountry::Belgique);
    }

    private function produit(int $prix, ?string $image = null, string $nom = 'Instrument'): Product
    {
        return ProductFactory::createOne([
            'category' => CategoryFactory::createOne(),
            'name' => $nom,
            'priceInCents' => $prix,
            'stock' => 10,
            'imageFilename' => $image,
        ]);
    }

    private function nombreDeCommandes(): int
    {
        $this->em->clear();

        return $this->em->getRepository(Order::class)->count([]);
    }

    public function testPlacementNominalCreeUneCommandeEnAttenteDePaiement(): void
    {
        $client = UserFactory::createOne();
        $a = $this->produit(123456, 'flute.jpg', 'Flûte A');
        $b = $this->produit(1999, null, 'Clarinette B');
        $this->cart->add($a->getId()->toRfc4122(), 2);
        $this->cart->add($b->getId()->toRfc4122(), 3);
        $empreinte = $this->cart->getCart()->fingerprint();

        $order = $this->placer->place($client, $this->adresse(), $empreinte);
        $id = $order->getId();

        $this->em->clear();
        $relue = $this->em->find(Order::class, $id);
        \assert($relue instanceof Order);
        self::assertSame(OrderStatus::PendingPayment, $relue->getStatus(), 'La commande doit être persistée en pending_payment.');
        self::assertNotNull($relue->getPlacedAt(), 'placedAt doit être renseigné.');
        self::assertSame(2 * 123456 + 3 * 1999, $relue->getTotalInCents(), 'Total exact en centimes : 246 912 + 5 997.');
        self::assertSame(252909, $relue->getTotalInCents());
        self::assertCount(2, $relue->getItems());
        self::assertSame('Bruxelles', $relue->getShippingAddress()?->getCity());
        self::assertSame(ShippingCountry::Belgique, $relue->getShippingAddress()->getCountry());

        $lignes = [];
        foreach ($relue->getItems() as $item) {
            $lignes[$item->getProductName()] = $item;
        }
        self::assertSame(123456, $lignes['Flûte A']->getUnitPriceInCents());
        self::assertSame(2, $lignes['Flûte A']->getQuantity());
        self::assertSame('flute.jpg', $lignes['Flûte A']->getProductImage());
        self::assertNull($lignes['Clarinette B']->getProductImage());
        self::assertSame(1999, $lignes['Clarinette B']->getUnitPriceInCents());

        self::assertNull($this->session->get(CartService::SESSION_KEY), 'Le panier doit être vidé après la commande.');
        self::assertTrue($this->cart->isEmpty());
    }

    public function testLeSnapshotResteFigeQuandLeProduitChangeApres(): void
    {
        $client = UserFactory::createOne();
        $produit = $this->produit(5000, 'avant.jpg', 'Avant');
        $this->cart->add($produit->getId()->toRfc4122(), 1);
        $order = $this->placer->place($client, $this->adresse(), $this->cart->getCart()->fingerprint());
        $id = $order->getId();

        $produit->setName('Après')->setPriceInCents(9999)->setImageFilename('apres.jpg');
        $this->em->flush();
        $this->em->clear();

        $relue = $this->em->find(Order::class, $id);
        \assert($relue instanceof Order);
        $item = $relue->getItems()[0];
        self::assertSame('Avant', $item->getProductName());
        self::assertSame(5000, $item->getUnitPriceInCents());
        self::assertSame('avant.jpg', $item->getProductImage());
        self::assertSame(5000, $relue->getTotalInCents());
    }

    public function testPanierVideLeveEmptyCartException(): void
    {
        $client = UserFactory::createOne();

        try {
            $this->placer->place($client, $this->adresse(), 'nimporte-quoi');
            self::fail('Un panier vide doit être refusé.');
        } catch (EmptyCartException) {
            self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande ne doit être créée.');
        }
    }

    public function testEmpreinteDifferenteApresChangementDePrixEstRefusee(): void
    {
        $client = UserFactory::createOne();
        $produit = $this->produit(5000);
        $this->cart->add($produit->getId()->toRfc4122(), 2);
        $empreinteAffichee = $this->cart->getCart()->fingerprint();

        $produit->setPriceInCents(5001);
        $this->em->flush();

        try {
            $this->placer->place($client, $this->adresse(), $empreinteAffichee);
            self::fail('Le prix a changé depuis l\'affichage : la commande doit être refusée.');
        } catch (CartChangedException) {
            self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande ne doit être créée.');
            self::assertSame([$produit->getId()->toRfc4122() => 2], $this->session->get(CartService::SESSION_KEY), 'Le panier doit rester intact.');
        }
    }

    public function testEmpreinteArbitraireEstRefusee(): void
    {
        $client = UserFactory::createOne();
        $produit = $this->produit(5000);
        $this->cart->add($produit->getId()->toRfc4122(), 1);

        $this->expectException(CartChangedException::class);

        $this->placer->place($client, $this->adresse(), str_repeat('0', 64));
    }

    public function testProduitDevenuInactifRefuseLaCommandeEtConserveLesAutresLignes(): void
    {
        $client = UserFactory::createOne();
        $reste = $this->produit(5000, null, 'Reste');
        $retire = $this->produit(7000, null, 'Retiré');
        $this->cart->add($reste->getId()->toRfc4122(), 1);
        $this->cart->add($retire->getId()->toRfc4122(), 1);
        $empreinteAffichee = $this->cart->getCart()->fingerprint();

        $retire->setIsActive(false);
        $this->em->flush();

        try {
            $this->placer->place($client, $this->adresse(), $empreinteAffichee);
            self::fail('Un produit devenu inactif doit bloquer la commande.');
        } catch (CartChangedException $e) {
            self::assertNotSame([], $e->getNotices(), 'Le client doit être informé du produit retiré.');
            self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande ne doit être créée.');
            self::assertSame([$reste->getId()->toRfc4122() => 1], $this->session->get(CartService::SESSION_KEY), 'Seule la ligne indisponible est retirée du panier.');
        }
    }

    public function testSeulProduitDevenuInactifDonneUnPanierVide(): void
    {
        $client = UserFactory::createOne();
        $produit = $this->produit(5000);
        $this->cart->add($produit->getId()->toRfc4122(), 1);
        $empreinteAffichee = $this->cart->getCart()->fingerprint();

        $produit->setIsActive(false);
        $this->em->flush();

        $this->expectException(EmptyCartException::class);

        $this->placer->place($client, $this->adresse(), $empreinteAffichee);
    }

    public function testStockInsuffisantApresAffichageEstRefuse(): void
    {
        $client = UserFactory::createOne();
        $produit = $this->produit(5000);
        $this->cart->add($produit->getId()->toRfc4122(), 5);
        $empreinteAffichee = $this->cart->getCart()->fingerprint();

        $produit->setStock(2);
        $this->em->flush();

        try {
            $this->placer->place($client, $this->adresse(), $empreinteAffichee);
            self::fail('Le stock a baissé : la commande doit être refusée.');
        } catch (CartChangedException) {
            self::assertSame(0, $this->nombreDeCommandes());
        }
    }

    public function testLeClientDeLaCommandeEstCelDonneEnArgument(): void
    {
        /** @var User $client */
        $client = UserFactory::createOne();
        $produit = $this->produit(5000);
        $this->cart->add($produit->getId()->toRfc4122(), 1);

        $order = $this->placer->place($client, $this->adresse(), $this->cart->getCart()->fingerprint());

        self::assertSame($client->getId()->toRfc4122(), $order->getCustomer()->getId()->toRfc4122());
    }
}
