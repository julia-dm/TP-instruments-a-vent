<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Entity\Order;
use App\Entity\User;
use App\Service\OrderTransitioner;
use App\Workflow\OrderTransitionContext;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;

/** Transitions de commande proposées à l'administrateur (`pay` et `checkout` sont exclues). */
final class OrderAdminTransitions
{
    public const ALLOWED = ['ship', 'cancel', 'refund'];

    public function __construct(
        private readonly OrderTransitioner $transitioner,
        #[Target('order_process')]
        private readonly WorkflowInterface $orderWorkflow,
    ) {
    }

    /** @return list<string> */
    public function available(Order $order): array
    {
        return array_values(array_filter(
            self::ALLOWED,
            fn (string $transition): bool => $this->orderWorkflow->can($order, $transition),
        ));
    }

    /**
     * @throws \InvalidArgumentException               transition hors liste
     * @throws \App\Exception\OrderTransitionException transition impossible
     */
    public function apply(Order $order, string $transition, User $admin): void
    {
        if (!\in_array($transition, self::ALLOWED, true)) {
            throw new \InvalidArgumentException(\sprintf('La transition « %s » n\'est pas autorisée depuis l\'administration.', $transition));
        }

        $this->transitioner->applyLocked($order, $transition, [
            OrderTransitionContext::SOURCE => OrderTransitionContext::SOURCE_ADMIN,
            OrderTransitionContext::ADMIN => $admin->getEmail(),
        ]);
    }
}
