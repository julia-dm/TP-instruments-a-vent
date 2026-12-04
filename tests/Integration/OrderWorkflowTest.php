<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Embeddable\ShippingAddress;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Enum\ShippingCountry;
use App\Workflow\OrderStatusMarkingStore;
use App\Workflow\OrderTransitionContext;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Workflow\Exception\LogicException as WorkflowLogicException;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\WorkflowInterface;

/** Définition du workflow `order_process`, matrice des transitions et garde `checkout` (sans base de données). */
final class OrderWorkflowTest extends KernelTestCase
{
    private function workflow(): WorkflowInterface
    {
        return static::getContainer()->get('state_machine.order_process');
    }

    private function adresse(): ShippingAddress
    {
        return new ShippingAddress('Jean Dupont', '12 rue des Flûtes', null, '75001', 'Paris', ShippingCountry::France);
    }

    private function commandeAuStatut(OrderStatus $statut): Order
    {
        $order = new Order(new User());
        $order->shipTo($this->adresse());
        $produit = (new Product())->setName('Flûte')->setPriceInCents(1999)->setStock(5)->setIsActive(true);
        OrderItem::snapshot($order, $produit, 1);
        (new OrderStatusMarkingStore())->setMarking($order, new Marking([$statut->value => 1]));

        return $order;
    }

    public function testLesPlacesCorrespondentAuxCasDeLEnum(): void
    {
        $places = array_keys($this->workflow()->getDefinition()->getPlaces());
        $attendues = array_map(static fn (OrderStatus $s): string => $s->value, OrderStatus::cases());

        sort($places);
        sort($attendues);
        self::assertSame($attendues, $places, 'Les places du workflow doivent être exactement les cas de OrderStatus.');
    }

    public function testLeMarkingInitialEstCart(): void
    {
        self::assertSame(['cart'], $this->workflow()->getDefinition()->getInitialPlaces());
    }

    public function testLesCinqTransitionsOntLesBonsOrigineEtDestination(): void
    {
        // Une state_machine éclate « from: [a, b] » en une transition par origine : on regroupe par nom.
        $transitions = [];
        foreach ($this->workflow()->getDefinition()->getTransitions() as $t) {
            $transitions[$t->getName()]['from'] = array_merge($transitions[$t->getName()]['from'] ?? [], $t->getFroms());
            $transitions[$t->getName()]['to'] = array_values(array_unique(array_merge($transitions[$t->getName()]['to'] ?? [], $t->getTos())));
        }
        foreach ($transitions as &$definition) {
            sort($definition['from']);
        }
        unset($definition);
        ksort($transitions);

        self::assertSame([
            'cancel' => ['from' => ['cart', 'pending_payment'], 'to' => ['cancelled']],
            'checkout' => ['from' => ['cart'], 'to' => ['pending_payment']],
            'pay' => ['from' => ['pending_payment'], 'to' => ['paid']],
            'refund' => ['from' => ['paid', 'shipped'], 'to' => ['refunded']],
            'ship' => ['from' => ['paid'], 'to' => ['shipped']],
        ], $transitions);
    }

    /** @return iterable<string, array{OrderStatus, list<string>}> */
    public static function transitionsAutoriseesParStatut(): iterable
    {
        yield 'cart' => [OrderStatus::Cart, ['checkout', 'cancel']];
        yield 'pending_payment' => [OrderStatus::PendingPayment, ['pay', 'cancel']];
        yield 'paid' => [OrderStatus::Paid, ['ship', 'refund']];
        yield 'shipped' => [OrderStatus::Shipped, ['refund']];
        yield 'cancelled' => [OrderStatus::Cancelled, []];
        yield 'refunded' => [OrderStatus::Refunded, []];
    }

    /** @param list<string> $autorisees */
    #[\PHPUnit\Framework\Attributes\DataProvider('transitionsAutoriseesParStatut')]
    public function testMatriceDesTransitionsPossiblesParStatut(OrderStatus $statut, array $autorisees): void
    {
        $workflow = $this->workflow();
        $order = $this->commandeAuStatut($statut);

        foreach (['checkout', 'pay', 'ship', 'cancel', 'refund'] as $transition) {
            self::assertSame(
                \in_array($transition, $autorisees, true),
                $workflow->can($order, $transition),
                \sprintf('Transition « %s » depuis « %s » : résultat inattendu.', $transition, $statut->value),
            );
        }
    }

    public function testUneTransitionRefuseeLeveUneExceptionEtLaisseLeStatut(): void
    {
        $order = $this->commandeAuStatut(OrderStatus::Cart);

        try {
            $this->workflow()->apply($order, 'ship');
            self::fail('La transition ship depuis cart doit être refusée.');
        } catch (WorkflowLogicException) {
            self::assertSame(OrderStatus::Cart, $order->getStatus());
        }
    }

    public function testLeParcoursNominalPassePartLesBonsStatuts(): void
    {
        $workflow = $this->workflow();
        $order = $this->commandeAuStatut(OrderStatus::Cart);

        $workflow->apply($order, 'checkout');
        self::assertSame(OrderStatus::PendingPayment, $order->getStatus());
        self::assertNotNull($order->getPlacedAt());
        // `pay` hors fixtures exige OrderTransitioner (transaction) : ici on déclare l'origine « fixtures ».
        $workflow->apply($order, 'pay', [OrderTransitionContext::SOURCE => OrderTransitionContext::SOURCE_FIXTURES]);
        self::assertSame(OrderStatus::Paid, $order->getStatus());
        $workflow->apply($order, 'ship');
        self::assertSame(OrderStatus::Shipped, $order->getStatus());
        // `refund` remet le stock en place dans une transaction (StockRestorer) : même déclaration d'origine.
        $workflow->apply($order, 'refund', [OrderTransitionContext::SOURCE => OrderTransitionContext::SOURCE_FIXTURES]);
        self::assertSame(OrderStatus::Refunded, $order->getStatus());
    }

    public function testPayHorsTransactionEtHorsFixturesEstRefuseParLaGardeDuStock(): void
    {
        $order = $this->commandeAuStatut(OrderStatus::PendingPayment);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('transaction active');

        $this->workflow()->apply($order, 'pay');
    }

    public function testGardeCheckoutBloqueUneCommandeVideSansAdresse(): void
    {
        $order = new Order(new User());

        $blocages = $this->workflow()->buildTransitionBlockerList($order, 'checkout');

        $codes = [];
        $messages = [];
        foreach ($blocages as $b) {
            $codes[] = $b->getCode();
            $messages[] = $b->getMessage();
        }
        self::assertFalse($this->workflow()->can($order, 'checkout'));
        self::assertEqualsCanonicalizing(['order.empty', 'order.total', 'order.address'], $codes);
        self::assertContains('La commande ne contient aucun article.', $messages);
        self::assertContains('Le total de la commande doit être supérieur à zéro.', $messages);
        self::assertContains('L\'adresse de livraison est obligatoire.', $messages);
    }

    public function testGardeCheckoutBloqueUneCommandeSansAdresse(): void
    {
        $order = new Order(new User());
        $produit = (new Product())->setName('Flûte')->setPriceInCents(1999)->setStock(5)->setIsActive(true);
        OrderItem::snapshot($order, $produit, 1);

        $blocages = $this->workflow()->buildTransitionBlockerList($order, 'checkout');

        self::assertCount(1, $blocages);
        $codes = array_map(static fn ($b): string => $b->getCode(), iterator_to_array($blocages));
        self::assertSame(['order.address'], array_values($codes));
    }

    public function testGardeCheckoutBloqueUneCommandeSansLigne(): void
    {
        $order = new Order(new User());
        $order->shipTo($this->adresse());

        $codes = array_map(static fn ($b): string => $b->getCode(), iterator_to_array($this->workflow()->buildTransitionBlockerList($order, 'checkout')));

        self::assertEqualsCanonicalizing(['order.empty', 'order.total'], array_values($codes));
        self::assertFalse($this->workflow()->can($order, 'checkout'));
    }

    public function testGardeCheckoutAutoriseUneCommandeComplete(): void
    {
        self::assertTrue($this->workflow()->can($this->commandeAuStatut(OrderStatus::Cart), 'checkout'));
    }
}
