<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Remise en stock des produits d'une commande remboursée. Doit s'exécuter dans la transaction
 * de la transition `refund` : en cas d'échec, tout est annulé.
 */
final class StockRestorer
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly EntityManagerInterface $em,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function restoreFor(Order $order): void
    {
        if (!$this->em->getConnection()->isTransactionActive()) {
            throw new \LogicException('La remise en stock exige une transaction active (transition « refund » via OrderTransitioner).');
        }

        /** @var array<string, array{id: Uuid, quantity: int}> $returns */
        $returns = [];
        foreach ($order->getItems() as $item) {
            $product = $item->getProduct();
            if (null === $product) {
                $this->logger->info('Remise en stock ignorée : produit supprimé.', [
                    'order' => $order->getReference(),
                    'product_name' => $item->getProductName(),
                ]);
                continue;
            }
            $key = $product->getId()->toBinary();
            $returns[$key] = [
                'id' => $product->getId(),
                'quantity' => ($returns[$key]['quantity'] ?? 0) + $item->getQuantity(),
            ];
        }

        // Ordre constant (identifiant binaire) : évite les interblocages.
        ksort($returns);
        foreach ($returns as $return) {
            $this->products->incrementStock($return['id'], $return['quantity']);
        }
    }
}
