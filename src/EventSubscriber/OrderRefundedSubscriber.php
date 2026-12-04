<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Service\StockRestorer;
use App\Workflow\OrderTransitionContext;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Workflow\Event\CompletedEvent;

/**
 * Remet les produits en stock au remboursement (depuis `paid` comme depuis `shipped`), dans la
 * transaction de la transition. Les transitions issues des fixtures sont ignorées.
 */
final class OrderRefundedSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly StockRestorer $stockRestorer,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return ['workflow.order_process.completed.refund' => 'restoreStock'];
    }

    public function restoreStock(CompletedEvent $event): void
    {
        if (OrderTransitionContext::SOURCE_FIXTURES === ($event->getContext()[OrderTransitionContext::SOURCE] ?? null)) {
            return;
        }

        $order = $event->getSubject();
        \assert($order instanceof Order);

        $this->stockRestorer->restoreFor($order);
    }
}
