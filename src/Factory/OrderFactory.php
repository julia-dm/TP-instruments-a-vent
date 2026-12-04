<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Embeddable\ShippingAddress;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Enum\ShippingCountry;
use App\Workflow\OrderTransitionContext;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Une commande n'a pas de setStatus() : elle naît à l'état `cart` et avance uniquement par les
 * transitions du workflow `order_process` (withTransitions), appliquées avant la persistance.
 * Les lignes sont créées via OrderItem::snapshot() ; le total est recalculé par l'entité (centimes).
 * Le contexte `source = fixtures` est transmis à apply() : le subscriber de `pay`
 * (OrderPaidSubscriber) l'ignore pour ne pas envoyer d'e-mails ni toucher aux stocks de démo.
 *
 * @extends PersistentObjectFactory<Order>
 */
final class OrderFactory extends PersistentObjectFactory
{
    public function __construct(
        #[Target('order_process')]
        private readonly WorkflowInterface $orderWorkflow,
    ) {
        parent::__construct();
    }

    public static function class(): string
    {
        return Order::class;
    }

    /**
     * @param list<array{0: Product, 1: int}> $lignes paires [produit, quantité]
     */
    public function withLines(array $lignes): static
    {
        return $this->with(['lines' => $lignes]);
    }

    /** Adresse de livraison ; par défaut, une adresse française générée par Faker. */
    public function withShippingAddress(?ShippingAddress $address = null): static
    {
        return $this->with(['shippingAddress' => $address ?? self::fakeAddress()]);
    }

    /**
     * @param list<string> $transitions transitions du workflow appliquées dans l'ordre (ex. ['checkout', 'pay'])
     */
    public function withTransitions(array $transitions): static
    {
        return $this->with(['transitions' => $transitions]);
    }

    protected function defaults(): array|callable
    {
        return [
            'customer' => UserFactory::new(),
            'lines' => [],
            'transitions' => [],
            'shippingAddress' => self::fakeAddress(),
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(function (array $a): Order {
            $order = new Order($a['customer']);
            $order->shipTo($a['shippingAddress']);
            foreach ($a['lines'] as [$produit, $quantite]) {
                OrderItem::snapshot($order, $produit, $quantite);
            }
            foreach ($a['transitions'] as $transition) {
                $this->orderWorkflow->apply($order, $transition, [OrderTransitionContext::SOURCE => OrderTransitionContext::SOURCE_FIXTURES]);
            }

            return $order;
        });
    }

    private static function fakeAddress(): ShippingAddress
    {
        $faker = self::faker();

        return new ShippingAddress(
            $faker->name(),
            $faker->streetAddress(),
            null,
            $faker->postcode(),
            $faker->city(),
            ShippingCountry::France,
        );
    }
}
