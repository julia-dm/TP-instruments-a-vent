<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Workflow\OrderStatusMarkingStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Workflow\Marking;

final class OrderStatusMarkingStoreTest extends TestCase
{
    private OrderStatusMarkingStore $store;

    protected function setUp(): void
    {
        $this->store = new OrderStatusMarkingStore();
    }

    public function testLectureDuMarkingReflecteLeStatutCourant(): void
    {
        $order = new Order(new User());

        $marking = $this->store->getMarking($order);

        self::assertSame(['cart' => 1], $marking->getPlaces(), 'Une commande neuve doit occuper la place « cart ».');
    }

    public function testEcritureDuMarkingChangeLeStatutViaLaMethodePrivee(): void
    {
        $order = new Order(new User());

        $this->store->setMarking($order, new Marking([OrderStatus::Paid->value => 1]));

        self::assertSame(OrderStatus::Paid, $order->getStatus(), 'Le statut doit être écrit par le marking store.');
        self::assertSame(['paid' => 1], $this->store->getMarking($order)->getPlaces());
    }

    public function testLectureRefuseUnSujetQuiNEstPasUneCommande(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->store->getMarking(new \stdClass());
    }

    public function testEcritureRefuseUnSujetQuiNEstPasUneCommande(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->store->setMarking(new \stdClass(), new Marking(['paid' => 1]));
    }

    public function testEcritureRefusePlusieursPlaces(): void
    {
        $order = new Order(new User());

        try {
            $this->store->setMarking($order, new Marking(['paid' => 1, 'shipped' => 1]));
            self::fail('Une commande ne peut occuper qu\'une seule place.');
        } catch (\LogicException) {
            self::assertSame(OrderStatus::Cart, $order->getStatus(), 'Le statut ne doit pas changer après un refus.');
        }
    }

    public function testEcritureRefuseUnMarkingVide(): void
    {
        $this->expectException(\LogicException::class);

        $this->store->setMarking(new Order(new User()), new Marking([]));
    }

    public function testEcritureRefuseUneValeurHorsEnum(): void
    {
        $this->expectException(\ValueError::class);

        $this->store->setMarking(new Order(new User()), new Marking(['inconnu' => 1]));
    }
}
