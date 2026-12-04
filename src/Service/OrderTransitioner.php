<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use App\Exception\OrderTransitionException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Applique une transition de `order_process` sous verrou pessimiste : la commande est relue
 * (SELECT ... FOR UPDATE) dans une transaction, ce qui sérialise deux changements de statut concurrents.
 */
final class OrderTransitioner
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        #[Target('order_process')]
        private readonly WorkflowInterface $orderWorkflow,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     *
     * @throws OrderTransitionException si la transition n'est pas possible depuis l'état réel en base
     */
    public function applyLocked(Order $order, string $transition, array $context = []): void
    {
        $this->em->wrapInTransaction(function () use ($order, $transition, $context): void {
            $this->em->refresh($order, LockMode::PESSIMISTIC_WRITE);

            if (!$this->orderWorkflow->can($order, $transition)) {
                throw OrderTransitionException::forTransition($transition, $order->getReference());
            }

            $this->orderWorkflow->apply($order, $transition, $context);
        });
    }
}
