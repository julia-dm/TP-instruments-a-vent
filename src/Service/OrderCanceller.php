<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use App\Exception\OrderTransitionException;

/** Annulation d'une commande par la transition `cancel` du workflow, sous verrou. */
final class OrderCanceller
{
    public function __construct(
        private readonly OrderTransitioner $transitioner,
    ) {
    }

    /** @throws OrderTransitionException */
    public function cancel(Order $order): void
    {
        $this->transitioner->applyLocked($order, 'cancel');
    }
}
