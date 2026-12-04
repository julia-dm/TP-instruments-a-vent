<?php

declare(strict_types=1);

namespace App\Workflow;

use App\Entity\Order;
use Symfony\Component\Workflow\Attribute\AsGuardListener;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\TransitionBlocker;

/**
 * Invariants métier de la transition `checkout` (valables partout : web, console, fixtures).
 */
#[AsGuardListener(workflow: 'order_process', transition: 'checkout')]
final class OrderCheckoutGuard
{
    public function __invoke(GuardEvent $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order) {
            return;
        }

        if ([] === $order->getItems()) {
            $event->addTransitionBlocker(new TransitionBlocker('La commande ne contient aucun article.', 'order.empty'));
        }
        if ($order->getTotalInCents() <= 0) {
            $event->addTransitionBlocker(new TransitionBlocker('Le total de la commande doit être supérieur à zéro.', 'order.total'));
        }
        if (null === $order->getShippingAddress()) {
            $event->addTransitionBlocker(new TransitionBlocker('L\'adresse de livraison est obligatoire.', 'order.address'));
        }
    }
}
