<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Category;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class EntitesTest extends TestCase
{
    public function testEmailDeUserNormaliseEnMinusculesSansEspaces(): void
    {
        $user = (new User())->setEmail('  Jean.DUPONT@Exemple.COM ');

        self::assertSame('jean.dupont@exemple.com', $user->getEmail());
        self::assertSame('jean.dupont@exemple.com', $user->getUserIdentifier());
    }

    public function testRolesContiennentToujoursRoleUser(): void
    {
        $user = new User();

        self::assertSame(['ROLE_USER'], $user->getRoles());
        self::assertSame(['ROLE_ADMIN', 'ROLE_USER'], $user->setRoles(['ROLE_ADMIN'])->getRoles());
    }

    public function testSnapshotCopieNomImagePrixEtQuantite(): void
    {
        $produit = $this->produit('Flûte A', 63000, 'flute.jpg');
        $order = new Order(new User());

        $ligne = OrderItem::snapshot($order, $produit, 2);

        self::assertSame('Flûte A', $ligne->getProductName());
        self::assertSame('flute.jpg', $ligne->getProductImage());
        self::assertSame(63000, $ligne->getUnitPriceInCents());
        self::assertSame(2, $ligne->getQuantity());
        self::assertSame($produit, $ligne->getProduct());
    }

    public function testSnapshotResteFigeQuandLeProduitChange(): void
    {
        $produit = $this->produit('Flûte A', 63000, 'flute.jpg');
        $ligne = OrderItem::snapshot(new Order(new User()), $produit, 1);

        $produit->setName('Flûte B')->setPriceInCents(99900)->setImageFilename('autre.jpg');

        self::assertSame('Flûte A', $ligne->getProductName(), 'Le nom doit rester celui de l\'achat.');
        self::assertSame(63000, $ligne->getUnitPriceInCents(), 'Le prix doit rester celui de l\'achat.');
        self::assertSame('flute.jpg', $ligne->getProductImage(), 'L\'image doit rester celle de l\'achat.');
    }

    public function testSnapshotRefuseUneQuantiteInferieureAUn(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        OrderItem::snapshot(new Order(new User()), $this->produit('X', 100, null), 0);
    }

    public function testTotalDeCommandeEnCentimesSansArrondi(): void
    {
        $order = new Order(new User());
        OrderItem::snapshot($order, $this->produit('A', 1290, null), 3);
        OrderItem::snapshot($order, $this->produit('B', 1, null), 7);

        self::assertSame(3877, $order->getTotalInCents(), '3 x 1290 + 7 x 1 = 3877 centimes.');
    }

    private function produit(string $nom, int $prix, ?string $image): Product
    {
        return (new Product())
            ->setCategory(new Category())
            ->setName($nom)
            ->setDescription('Description')
            ->setPriceInCents($prix)
            ->setStock(5)
            ->setImageFilename($image)
            ->setIsActive(true);
    }
}
