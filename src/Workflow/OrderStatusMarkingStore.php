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
        $this->assertOrder($subject);

        return new Marking([$subject->getStatus()->value => 1]);
    }

    public function setMarking(object $subject, Marking $marking, array $context = []): void
    {
        $this->assertOrder($subject);

        $places = array_keys($marking->getPlaces());
        if (1 !== \count($places)) {
            throw new \LogicException('Une commande occupe exactement une place du workflow.');
        }

        $status = OrderStatus::from((string) $places[0]);
        (fn (OrderStatus $s) => $this->changeStatus($s))->call($subject, $status);
    }

    private function assertOrder(object $subject): void
    {
        if (!$subject instanceof Order) {
            throw new \InvalidArgumentException(\sprintf('Le sujet doit être une %s, %s reçu.', Order::class, $subject::class));
        }
    }
}
