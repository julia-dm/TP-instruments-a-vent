<?php

declare(strict_types=1);

namespace App\Workflow;

use App\Entity\Order;
use App\Enum\OrderStatus;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\MarkingStore\MarkingStoreInterface;

/**
 * Marking store de `order_process` : seul chemin d'écriture du statut d'une commande.
 * Appelle la méthode privée Order::changeStatus() (closure liée), sans setter public.
 */
final class OrderStatusMarkingStore implements MarkingStoreInterface
{
    public function getMarking(object $subject): Marking
    {
        $order = $this->toOrder($subject);

        return new Marking([$order->getStatus()->value => 1]);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function setMarking(object $subject, Marking $marking, array $context = []): void
    {
        $order = $this->toOrder($subject);

        $places = array_keys($marking->getPlaces());
        if (1 !== \count($places)) {
            throw new \LogicException('Une commande occupe exactement une place du workflow.');
        }

        $status = OrderStatus::from((string) $places[0]);
        (fn (OrderStatus $s) => $this->changeStatus($s))->call($order, $status);
    }

    private function toOrder(object $subject): Order
    {
        if (!$subject instanceof Order) {
            throw new \InvalidArgumentException(\sprintf('Le sujet doit être une %s, %s reçu.', Order::class, $subject::class));
        }

        return $subject;
    }
}
