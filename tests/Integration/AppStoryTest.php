<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Story\AppStory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AppStoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLaStoryChargeUneCommandeDansChaqueEtatPourLeClientDeDemo(): void
    {
        AppStory::load();

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $client = $em->getRepository(User::class)->findOneBy(['email' => AppStory::CLIENT_EMAIL]);
        self::assertNotNull($client, 'Le client de démo doit exister.');

        $statuts = array_map(
            static fn (Order $o): string => $o->getStatus()->value,
            $em->getRepository(Order::class)->findBy(['customer' => $client]),
        );

        foreach ([OrderStatus::PendingPayment, OrderStatus::Paid, OrderStatus::Shipped, OrderStatus::Cancelled, OrderStatus::Refunded] as $attendu) {
            self::assertContains($attendu->value, $statuts, \sprintf('Le client de démo doit avoir une commande « %s ».', $attendu->value));
        }
    }

    public function testLesCommandesDeDemoSontCoherentes(): void
    {
        AppStory::load();

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $commandes = $em->getRepository(Order::class)->findAll();

        self::assertNotEmpty($commandes);
        foreach ($commandes as $order) {
            self::assertNotSame(OrderStatus::Cart, $order->getStatus(), 'Aucune commande de démo ne doit rester en « cart ».');
            self::assertNotNull($order->getPlacedAt());
            self::assertNotNull($order->getShippingAddress());
            $somme = 0;
            foreach ($order->getItems() as $item) {
                $somme += $item->getUnitPriceInCents() * $item->getQuantity();
            }
            self::assertGreaterThan(0, $order->getTotalInCents());
            self::assertSame($somme, $order->getTotalInCents(), 'Le total doit être la somme exacte des lignes en centimes.');
        }
    }
}
