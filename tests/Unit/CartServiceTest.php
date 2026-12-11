<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Product;
use App\Enum\CartUpdateStatus;
use App\Repository\ProductRepository;
use App\Service\CartService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Uid\Uuid;

final class CartServiceTest extends TestCase
{
    private Session $session;
    private CartService $cart;
    /** @var array<string, Product> */
    private array $catalogue = [];
    private int $appelsFindByIds = 0;

    protected function setUp(): void
    {
        $this->session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($this->session);
        $stack = new RequestStack();
        $stack->push($request);

        $this->catalogue = [];
        $this->appelsFindByIds = 0;
        $repo = $this->createStub(ProductRepository::class);
        $repo->method('findByIds')->willReturnCallback(function (array $ids): array {
            ++$this->appelsFindByIds;
            $res = [];
            foreach ($ids as $id) {
                if (isset($this->catalogue[$id])) {
                    $res[$id] = $this->catalogue[$id];
                }
            }

            return $res;
        });

        $this->cart = new CartService($stack, $repo);
    }

    private function produit(int $stock = 5, int $prix = 1999, bool $actif = true, string $nom = 'Flûte'): Product
    {
        $p = (new Product())->setName($nom)->setPriceInCents($prix)->setStock($stock)->setIsActive($actif);
        $this->catalogue[$p->getId()->toRfc4122()] = $p;

        return $p;
    }

    private function id(Product $p): string
    {
        return $p->getId()->toRfc4122();
    }

    public function testAjoutNouveauProduitRenvoieAdded(): void
    {
        $p = $this->produit();
        $r = $this->cart->add($this->id($p));

        self::assertSame(CartUpdateStatus::Added, $r->status);
        self::assertSame(1, $r->quantity);
    }

    public function testDeuxAjoutsSontCumules(): void
    {
        $p = $this->produit();
        $this->cart->add($this->id($p), 2);
        $r = $this->cart->add($this->id($p), 1);

        self::assertSame(3, $r->quantity, 'Les quantités doivent se cumuler.');
        self::assertSame(3, $this->cart->count());
    }

    public function testPlafonnementAuStock(): void
    {
        $p = $this->produit(stock: 3);
        $r = $this->cart->add($this->id($p), 5);

        self::assertSame(CartUpdateStatus::Capped, $r->status);
        self::assertSame(3, $r->quantity);
    }

    public function testAjoutRenvoieLeNombreDUnitesReellementAjoutees(): void
    {
        $p = $this->produit(stock: 100);
        self::assertSame(8, $this->cart->add($this->id($p), 8)->added);
        self::assertSame(2, $this->cart->add($this->id($p), 5)->added, 'Plafonné à 10 : 2 unités ajoutées.');
        self::assertSame(0, $this->cart->add($this->id($p), 1)->added, 'Ligne déjà au maximum.');
    }

    public function testPlafonnementADix(): void
    {
        $p = $this->produit(stock: 100);
        $this->cart->add($this->id($p), 8);
        $r = $this->cart->add($this->id($p), 8);

        self::assertSame(CartUpdateStatus::Capped, $r->status);
        self::assertSame(10, $r->quantity);
    }

    public function testQuantiteExactementAuMaximumEstAdded(): void
    {
        $p = $this->produit(stock: 10);
        self::assertSame(CartUpdateStatus::Added, $this->cart->add($this->id($p), 10)->status);
    }

    /** @return iterable<string, array{int}> */
    public static function quantitesInvalides(): iterable
    {
        yield 'zéro' => [0];
        yield 'négative' => [-3];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('quantitesInvalides')]
    public function testAjoutQuantiteNonPositiveLeveUneException(int $quantite): void
    {
        $p = $this->produit();
        $this->expectException(\InvalidArgumentException::class);
        $this->cart->add($this->id($p), $quantite);
    }

    public function testAjoutUuidInvalideEstIndisponible(): void
    {
        $r = $this->cart->add('pas-un-uuid');

        self::assertSame(CartUpdateStatus::Unavailable, $r->status);
        self::assertFalse($this->session->has(CartService::SESSION_KEY), 'La session ne doit pas être modifiée.');
    }

    public function testAjoutProduitInconnuEstIndisponible(): void
    {
        $r = $this->cart->add(Uuid::v7()->toRfc4122());

        self::assertSame(CartUpdateStatus::Unavailable, $r->status);
        self::assertFalse($this->session->has(CartService::SESSION_KEY));
    }

    public function testAjoutProduitInactifEstIndisponible(): void
    {
        $p = $this->produit(actif: false);

        self::assertSame(CartUpdateStatus::Unavailable, $this->cart->add($this->id($p))->status);
        self::assertFalse($this->session->has(CartService::SESSION_KEY));
    }

    public function testAjoutProduitEnRuptureEstIndisponible(): void
    {
        $p = $this->produit(stock: 0);

        self::assertSame(CartUpdateStatus::Unavailable, $this->cart->add($this->id($p))->status);
        self::assertFalse($this->session->has(CartService::SESSION_KEY));
    }

    public function testLaCinquanteEtUniemeLigneEstRefusee(): void
    {
        for ($i = 0; $i < CartService::MAX_LINES; ++$i) {
            self::assertSame(CartUpdateStatus::Added, $this->cart->add($this->id($this->produit()))->status);
        }
        $avant = $this->session->get(CartService::SESSION_KEY);

        $r = $this->cart->add($this->id($this->produit()));

        self::assertSame(CartUpdateStatus::Unavailable, $r->status);
        self::assertSame($avant, $this->session->get(CartService::SESSION_KEY), 'La session doit rester inchangée.');
    }

    public function testUneLigneExistanteSeCumuleMemeAuMaximumDeLignes(): void
    {
        $premier = $this->produit();
        $this->cart->add($this->id($premier));
        for ($i = 1; $i < CartService::MAX_LINES; ++$i) {
            $this->cart->add($this->id($this->produit()));
        }

        self::assertSame(CartUpdateStatus::Added, $this->cart->add($this->id($premier))->status);
    }

    public function testLaSessionNeContientQueDesCleRfc4122VersEntier(): void
    {
        $p = $this->produit();
        $this->cart->add(strtoupper($this->id($p)), 2);
        $this->cart->add($this->id($p));

        $raw = $this->session->get(CartService::SESSION_KEY);
        self::assertSame([$this->id($p) => 3], $raw, 'Clé RFC 4122 minuscule et valeur int attendues.');
    }

    public function testLectureDefensiveIgnoreLesDonneesCorrompues(): void
    {
        $p = $this->produit();
        $this->session->set(CartService::SESSION_KEY, [
            $this->id($p) => 2,
            'pas-un-uuid' => 4,
            Uuid::v7()->toRfc4122() => '3',
            Uuid::v7()->toRfc4122() => 0,
            Uuid::v7()->toRfc4122() => 1.5,
        ]);

        self::assertSame(2, $this->cart->count());
    }

    public function testSessionCorrompueNonTableauEstIgnoree(): void
    {
        $this->session->set(CartService::SESSION_KEY, 'n\'importe quoi');

        self::assertSame(0, $this->cart->count());
        self::assertTrue($this->cart->getCart()->isEmpty());
    }

    public function testSetQuantityZeroSupprimeLaLigne(): void
    {
        $p = $this->produit();
        $this->cart->add($this->id($p), 2);
        $r = $this->cart->setQuantity($this->id($p), 0);

        self::assertSame(CartUpdateStatus::Removed, $r->status);
        self::assertSame(0, $this->cart->count());
    }

    public function testSetQuantiteNegativeLeveUneException(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->cart->setQuantity(Uuid::v7()->toRfc4122(), -1);
    }

    public function testSetQuantiteMetAJourEtPlafonne(): void
    {
        $p = $this->produit(stock: 4);
        $this->cart->add($this->id($p));

        $r = $this->cart->setQuantity($this->id($p), 3);
        self::assertSame(CartUpdateStatus::Updated, $r->status);
        self::assertSame(3, $r->quantity);

        $r = $this->cart->setQuantity($this->id($p), 9);
        self::assertSame(CartUpdateStatus::Capped, $r->status);
        self::assertSame(4, $r->quantity);
    }

    public function testSetQuantiteSurLigneAbsenteEstIndisponible(): void
    {
        $p = $this->produit();

        self::assertSame(CartUpdateStatus::Unavailable, $this->cart->setQuantity($this->id($p), 2)->status);
        self::assertFalse($this->session->has(CartService::SESSION_KEY));
    }

    public function testRemoveEtClear(): void
    {
        $a = $this->produit();
        $b = $this->produit();
        $this->cart->add($this->id($a));
        $this->cart->add($this->id($b), 2);

        $this->cart->remove($this->id($a));
        self::assertSame(2, $this->cart->count());

        $this->cart->clear();
        self::assertSame(0, $this->cart->count());
        self::assertFalse($this->session->has(CartService::SESSION_KEY));
    }

    public function testCountEstLaSommeDesQuantites(): void
    {
        $this->cart->add($this->id($this->produit()), 2);
        $this->cart->add($this->id($this->produit()), 3);

        self::assertSame(5, $this->cart->count());
        self::assertFalse($this->cart->isEmpty());
    }

    public function testCountNeDemarrePasLaSessionSiAucuneNExiste(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $request = new Request(); // pas de cookie de session : hasPreviousSession() est faux
        $request->setSession($session);
        $stack = new RequestStack();
        $stack->push($request);
        $cart = new CartService($stack, $this->createStub(ProductRepository::class));

        self::assertSame(0, $cart->count());
        self::assertFalse($session->isStarted(), 'count() ne doit pas démarrer de session.');
    }

    public function testGetCartCalculeLeTotalEnCentimesEntiers(): void
    {
        $a = $this->produit(prix: 1999);
        $b = $this->produit(prix: 33333);
        $this->cart->add($this->id($a), 3);
        $this->cart->add($this->id($b), 2);

        $this->appelsFindByIds = 0;
        $resume = $this->cart->getCart();

        self::assertSame(3 * 1999 + 2 * 33333, $resume->totalInCents);
        self::assertSame(5, $resume->itemCount);
        self::assertSame(5997, $resume->lines[0]->subtotalInCents);
        self::assertSame(1, $this->appelsFindByIds, 'Un seul appel à findByIds attendu.');
    }

    public function testGetCartConserveLOrdreDInsertion(): void
    {
        $a = $this->produit(nom: 'A');
        $b = $this->produit(nom: 'B');
        $c = $this->produit(nom: 'C');
        foreach ([$c, $a, $b] as $p) {
            $this->cart->add($this->id($p));
        }

        $noms = array_map(static fn ($l) => $l->product->getName(), $this->cart->getCart()->lines);
        self::assertSame(['C', 'A', 'B'], $noms);
    }

    public function testGetCartRetireUnProduitDesactiveAvecMessage(): void
    {
        $a = $this->produit(nom: 'Garde');
        $b = $this->produit(nom: 'Retiré');
        $this->cart->add($this->id($a));
        $this->cart->add($this->id($b));
        $b->setIsActive(false);

        $resume = $this->cart->getCart();

        self::assertCount(1, $resume->lines);
        self::assertCount(1, $resume->notices);
        self::assertStringContainsString('Retiré', $resume->notices[0]);
        self::assertSame([$this->id($a) => 1], $this->session->get(CartService::SESSION_KEY), 'La session doit être mise à jour.');
        self::assertSame([], $this->cart->getCart()->notices, 'Le message ne doit apparaître qu\'une fois.');
    }

    public function testGetCartRetireUnProduitSupprime(): void
    {
        $a = $this->produit();
        $this->cart->add($this->id($a));
        unset($this->catalogue[$this->id($a)]);

        $resume = $this->cart->getCart();

        self::assertTrue($resume->isEmpty());
        self::assertCount(1, $resume->notices);
        self::assertFalse($this->session->has(CartService::SESSION_KEY));
    }

    public function testGetCartReduitLaQuantiteAuStock(): void
    {
        $a = $this->produit(stock: 8, prix: 1000);
        $this->cart->add($this->id($a), 6);
        $a->setStock(2);

        $resume = $this->cart->getCart();

        self::assertSame(2, $resume->lines[0]->quantity);
        self::assertSame(2000, $resume->totalInCents);
        self::assertCount(1, $resume->notices);
        self::assertSame([$this->id($a) => 2], $this->session->get(CartService::SESSION_KEY));
    }

    public function testGetCartPanierVideNAppellePasLeRepository(): void
    {
        $resume = $this->cart->getCart();

        self::assertTrue($resume->isEmpty());
        self::assertSame(0, $resume->totalInCents);
        self::assertSame(0, $this->appelsFindByIds);
    }
}
