<?php

declare(strict_types=1);

namespace App\Tests\Integration\Admin;

use App\Enum\OrderStatus;
use App\Factory\UserFactory;
use App\Service\Admin\OrderAdminTransitions;
use App\Service\OrderTransitioner;
use App\Tests\Support\PaiementTrait;
use App\Workflow\OrderTransitionContext;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Workflow\Event\CompletedEvent;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Transitions proposées à l'administrateur : `pay` et `checkout` exclues. */
final class OrderAdminTransitionsTest extends KernelTestCase
{
    use Factories;
    use PaiementTrait;
    use ResetDatabase;

    private function service(): OrderAdminTransitions
    {
        // Instancié à la main : le service n'est pas public en test tant qu'aucun contrôleur ne l'injecte.
        $container = static::getContainer();

        return new OrderAdminTransitions(
            $container->get(OrderTransitioner::class),
            $container->get('state_machine.order_process'),
        );
    }

    /** @return iterable<string, array{0: list<string>, 1: list<string>}> */
    public static function transitionsDisponibles(): iterable
    {
        yield 'cart' => [[], ['cancel']];
        yield 'pending_payment' => [['checkout'], ['cancel']];
        yield 'paid' => [['checkout', 'pay'], ['ship', 'refund']];
        yield 'shipped' => [['checkout', 'pay', 'ship'], ['refund']];
        yield 'cancelled' => [['checkout', 'cancel'], []];
        yield 'refunded' => [['checkout', 'pay', 'refund'], []];
    }

    /**
     * @param list<string> $chemin
     * @param list<string> $attendues
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('transitionsDisponibles')]
    public function testAvailableSelonLeStatut(array $chemin, array $attendues): void
    {
        $order = $this->commande([[$this->produit(), 1]], $chemin);

        self::assertSame($attendues, $this->service()->available($order));
    }

    public function testPayEstRefuseeParLAdministration(): void
    {
        $order = $this->commande([[$this->produit(), 1]], ['checkout']);

        $this->expectException(\InvalidArgumentException::class);

        $this->service()->apply($order, 'pay', UserFactory::new()->admin()->create());
    }

    public function testCheckoutEstRefuseeParLAdministration(): void
    {
        $order = $this->commande([[$this->produit(), 1]], []);

        try {
            $this->service()->apply($order, 'checkout', UserFactory::createOne());
            self::fail('checkout doit être refusée.');
        } catch (\InvalidArgumentException) {
            self::assertSame(OrderStatus::Cart, $order->getStatus());
        }
    }

    public function testShipEstAppliqueeEtPersistee(): void
    {
        $order = $this->commande([[$this->produit(), 1]], ['checkout', 'pay']);

        $this->service()->apply($order, 'ship', UserFactory::createOne());

        self::assertSame('shipped', $this->statutEnBase($order));
    }

    public function testLeContexteTransmisContientLaSourceAdminEtLEmail(): void
    {
        $order = $this->commande([[$this->produit(), 1]], ['checkout', 'pay']);
        $admin = UserFactory::createOne(['email' => 'admin@exemple.test']);
        $contexte = null;
        static::getContainer()->get('event_dispatcher')->addListener(
            'workflow.order_process.completed.ship',
            static function (CompletedEvent $event) use (&$contexte): void {
                $contexte = $event->getContext();
            },
        );

        $this->service()->apply($order, 'ship', $admin);

        self::assertSame(OrderTransitionContext::SOURCE_ADMIN, $contexte[OrderTransitionContext::SOURCE] ?? null);
        self::assertSame('admin@exemple.test', $contexte[OrderTransitionContext::ADMIN] ?? null);
    }
}
