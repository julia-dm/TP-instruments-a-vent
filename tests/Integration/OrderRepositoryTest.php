<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Embeddable\ShippingAddress;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\ShippingCountry;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Repository\OrderRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderRepositoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private ClockInterface $horlogeInitiale;

    protected function setUp(): void
    {
        $this->horlogeInitiale = Clock::get();
    }

    protected function tearDown(): void
    {
        Clock::set($this->horlogeInitiale);
        parent::tearDown();
    }

    private function depot(): OrderRepository
    {
        return static::getContainer()->get(OrderRepository::class);
    }

    private function produit(): Product
    {
        return ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'priceInCents' => 5000, 'stock' => 5]);
    }

    /**
     * @param list<string> $transitions
     */
    private function commande(User $client, array $transitions, ?string $date = null, ?ShippingAddress $adresse = null): Order
    {
        if (null !== $date) {
            // DatePoint (chaîne passée à MockClock) est relatif à l'horloge courante : on part de l'heure réelle.
            Clock::set(new MockClock(new \DateTimeImmutable($date)));
        }

        return OrderFactory::new()
            ->withLines([[$this->produit(), 1]])
            ->withShippingAddress($adresse)
            ->withTransitions($transitions)
            ->create(['customer' => $client])
        ;
    }

    /**
     * @param list<Order> $commandes
     *
     * @return list<string>
     */
    private function references(array $commandes): array
    {
        return array_map(static fn (Order $o): string => $o->getReference(), $commandes);
    }

    public function testListeDesCommandesPasseesExclutLesPaniers(): void
    {
        $client = UserFactory::createOne();
        $this->commande($client, []);
        $enAttente = $this->commande($client, ['checkout']);
        $payee = $this->commande($client, ['checkout', 'pay']);
        $annulee = $this->commande($client, ['checkout', 'cancel']);

        $liste = $this->depot()->findPlacedByCustomer($client);

        self::assertEqualsCanonicalizing(
            $this->references([$enAttente, $payee, $annulee]),
            $this->references($liste),
            'Seules les commandes hors « cart » doivent être listées.',
        );
    }

    public function testListeIsoleLesClients(): void
    {
        $moi = UserFactory::createOne();
        $autre = UserFactory::createOne();
        $mienne = $this->commande($moi, ['checkout']);
        $this->commande($autre, ['checkout']);

        $liste = $this->depot()->findPlacedByCustomer($moi);

        self::assertSame([$mienne->getReference()], $this->references($liste));
    }

    public function testListeTrieeParDateDePassageDecroissante(): void
    {
        $client = UserFactory::createOne();
        $ancienne = $this->commande($client, ['checkout'], '-10 days 10:00');
        $recente = $this->commande($client, ['checkout'], '-1 day 10:00');
        $milieu = $this->commande($client, ['checkout'], '-5 days 10:00');

        $liste = $this->depot()->findPlacedByCustomer($client);

        self::assertSame($this->references([$recente, $milieu, $ancienne]), $this->references($liste));
    }

    public function testListeVideSansCommande(): void
    {
        self::assertSame([], $this->depot()->findPlacedByCustomer(UserFactory::createOne()));
    }

    public function testRechercheParIdentifiantEtClient(): void
    {
        $moi = UserFactory::createOne();
        $autre = UserFactory::createOne();
        $mienne = $this->commande($moi, ['checkout']);

        self::assertSame($mienne->getReference(), $this->depot()->findOneByIdAndCustomer($mienne->getId(), $moi)?->getReference());
        self::assertNull($this->depot()->findOneByIdAndCustomer($mienne->getId(), $autre), 'Une commande d\'un autre client doit rester introuvable.');
        self::assertNull($this->depot()->findOneByIdAndCustomer(\Symfony\Component\Uid\Uuid::v7(), $moi));
    }

    public function testDerniereAdresseDeLivraisonNulleSansCommande(): void
    {
        self::assertNull($this->depot()->findLatestShippingAddress(UserFactory::createOne()));
    }

    public function testDerniereAdresseDeLivraisonEstCelleDeLaCommandeLaPlusRecente(): void
    {
        $client = UserFactory::createOne();
        $autre = UserFactory::createOne();
        $this->commande($client, ['checkout'], '-10 days', new ShippingAddress('Ancienne', '1 rue A', null, '75001', 'Paris', ShippingCountry::France));
        $this->commande($client, ['checkout'], '-2 days', new ShippingAddress('Récente', '2 rue B', 'Bât. 2', '1000', 'Bruxelles', ShippingCountry::Belgique));
        $this->commande($autre, ['checkout'], '-1 day', new ShippingAddress('Autre client', '3 rue C', null, '8001', 'Zurich', ShippingCountry::Suisse));
        static::getContainer()->get(EntityManagerInterface::class)->clear();

        $adresse = $this->depot()->findLatestShippingAddress($client);

        self::assertNotNull($adresse);
        self::assertSame('Récente', $adresse->getFullName());
        self::assertSame('Bât. 2', $adresse->getLine2());
        self::assertSame(ShippingCountry::Belgique, $adresse->getCountry());
    }
}
