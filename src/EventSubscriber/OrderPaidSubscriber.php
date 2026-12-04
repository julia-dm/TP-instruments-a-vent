<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Mailer\OrderConfirmationMailer;
use App\Service\StockDecrementer;
use App\Workflow\OrderTransitionContext;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Workflow\Event\CompletedEvent;

/**
 * Effets de bord du paiement, exécutés de façon synchrone dans la transaction de la transition `pay`
 * (OrderTransitioner::applyLocked) : une exception annule le statut, les stocks et l'e-mail en file.
 * Les transitions issues des fixtures sont ignorées (stocks de démo intacts, aucun e-mail).
 */
final class OrderPaidSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly StockDecrementer $stockDecrementer,
        private readonly OrderConfirmationMailer $confirmationMailer,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'workflow.order_process.completed.pay' => [
                ['decrementStock', 10],
                ['sendConfirmationEmail', -10],
            ],
        ];
    }

    public function decrementStock(CompletedEvent $event): void
    {
        if ($this->isFromFixtures($event)) {
            return;
        }

        $this->stockDecrementer->decrementFor($this->order($event));
    }

    public function sendConfirmationEmail(CompletedEvent $event): void
    {
        if ($this->isFromFixtures($event)) {
            return;
        }

        $this->confirmationMailer->send($this->order($event));
    }

    private function isFromFixtures(CompletedEvent $event): bool
    {
        return OrderTransitionContext::SOURCE_FIXTURES === ($event->getContext()[OrderTransitionContext::SOURCE] ?? null);
    }

    private function order(CompletedEvent $event): Order
    {
        $order = $event->getSubject();
        \assert($order instanceof Order);

        return $order;
    }
}
