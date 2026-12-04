<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Embeddable\ShippingAddress;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\User;
use App\Exception\CartChangedException;
use App\Exception\EmptyCartException;
use App\Exception\OrderTotalTooHighException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Transforme le panier en commande `pending_payment` dans une seule transaction.
 * Le montant est recalculé côté serveur : il n'est jamais lu depuis la requête.
 */
final class OrderPlacer
{
    /** Plafond métier d'une commande (centimes), sous la limite d'INT UNSIGNED (4 294 967 295). */
    public const MAX_ORDER_TOTAL_IN_CENTS = 4_000_000_000;

    public function __construct(
        private readonly CartService $cart,
        private readonly EntityManagerInterface $em,
        #[Target('order_process')]
        private readonly WorkflowInterface $orderWorkflow,
    ) {
    }

    /**
     * @throws EmptyCartException         panier vide
     * @throws CartChangedException       panier corrigé ou différent de celui affiché au client
     * @throws OrderTotalTooHighException total supérieur à MAX_ORDER_TOTAL_IN_CENTS
     */
    public function place(User $customer, ShippingAddress $address, string $expectedFingerprint): Order
    {
        $summary = $this->cart->getCart();
        if ($summary->isEmpty()) {
            throw new EmptyCartException();
        }
        if ([] !== $summary->notices || !hash_equals($summary->fingerprint(), $expectedFingerprint)) {
            throw new CartChangedException($summary->notices);
        }

        if ($summary->totalInCents > self::MAX_ORDER_TOTAL_IN_CENTS) {
            throw new OrderTotalTooHighException();
        }

        $order = $this->em->wrapInTransaction(function () use ($customer, $address, $summary): Order {
            $order = new Order($customer);
            $order->shipTo($address);
            foreach ($summary->lines as $line) {
                OrderItem::snapshot($order, $line->product, $line->quantity);
            }

            if ($order->getTotalInCents() !== $summary->totalInCents) {
                throw new \LogicException('Le total de la commande diffère de celui du panier.');
            }

            $this->em->persist($order);
            $this->orderWorkflow->apply($order, 'checkout');

            return $order;
        });

        // Le panier n'est vidé qu'une fois la transaction validée.
        $this->cart->clear();

        return $order;
    }
}
