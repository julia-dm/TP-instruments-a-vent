<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Dto\Cart\CartLine;
use App\Dto\Cart\CartSummary;
use App\Entity\Product;
use PHPUnit\Framework\TestCase;

final class CartSummaryFingerprintTest extends TestCase
{
    private function produit(int $prix = 1999): Product
    {
        return (new Product())->setName('Flûte')->setPriceInCents($prix)->setStock(10)->setIsActive(true);
    }

    private function ligne(Product $p, int $quantite, ?int $prix = null): CartLine
    {
        $prix ??= $p->getPriceInCents();

        return new CartLine($p, $quantite, $prix, $prix * $quantite, 10);
    }

    /** @param list<CartLine> $lignes */
    private function resume(array $lignes): CartSummary
    {
        $total = array_sum(array_map(static fn (CartLine $l): int => $l->subtotalInCents, $lignes));
        $nombre = array_sum(array_map(static fn (CartLine $l): int => $l->quantity, $lignes));

        return new CartSummary($lignes, $total, $nombre);
    }

    public function testEmpreinteStableSurDeuxAppels(): void
    {
        $a = $this->produit();
        $resume = $this->resume([$this->ligne($a, 2)]);

        self::assertSame($resume->fingerprint(), $resume->fingerprint());
        self::assertSame($resume->fingerprint(), $this->resume([$this->ligne($a, 2)])->fingerprint());
    }

    public function testEmpreinteIndependanteDeLOrdreDesLignes(): void
    {
        $a = $this->produit();
        $b = $this->produit(5000);

        self::assertSame(
            $this->resume([$this->ligne($a, 1), $this->ligne($b, 2)])->fingerprint(),
            $this->resume([$this->ligne($b, 2), $this->ligne($a, 1)])->fingerprint(),
        );
    }

    public function testEmpreinteChangeAvecLaQuantite(): void
    {
        $a = $this->produit();

        self::assertNotSame(
            $this->resume([$this->ligne($a, 1)])->fingerprint(),
            $this->resume([$this->ligne($a, 2)])->fingerprint(),
        );
    }

    public function testEmpreinteChangeAvecLePrixUnitaire(): void
    {
        $a = $this->produit(1999);

        self::assertNotSame(
            $this->resume([$this->ligne($a, 1, 1999)])->fingerprint(),
            $this->resume([$this->ligne($a, 1, 2000)])->fingerprint(),
            'Un centime de différence doit changer l\'empreinte.',
        );
    }

    public function testEmpreinteChangeAvecUneLigneEnPlus(): void
    {
        $a = $this->produit();
        $b = $this->produit(5000);

        self::assertNotSame(
            $this->resume([$this->ligne($a, 1)])->fingerprint(),
            $this->resume([$this->ligne($a, 1), $this->ligne($b, 1)])->fingerprint(),
        );
    }

    public function testEmpreinteChangeAvecUnAutreProduit(): void
    {
        self::assertNotSame(
            $this->resume([$this->ligne($this->produit(), 1)])->fingerprint(),
            $this->resume([$this->ligne($this->produit(), 1)])->fingerprint(),
            'Deux produits distincts (UUID différents) donnent des empreintes différentes.',
        );
    }

    public function testEmpreinteEstUnSha256Hexadecimal(): void
    {
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $this->resume([])->fingerprint());
    }
}
