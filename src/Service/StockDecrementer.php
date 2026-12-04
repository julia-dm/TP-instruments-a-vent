<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use App\Exception\InsufficientStockException;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Décrémentation atomique du stock d'une commande payée. Doit s'exécuter dans la transaction de
 * la transition `pay` : en cas d'échec, tout est annulé (statut, stocks déjà décrémentés, e-mail en file).
 */
final class StockDecrementer
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /** @throws InsufficientStockException */
    public function decrementFor(Order $order): void
    {
        if (!$this->em->getConnection()->isTransactionActive()) {
            throw new \LogicException('La décrémentation du stock exige une transaction active (transition « pay » via OrderTransitioner).');
        }

        /** @var array<string, array{id: Uuid, quantity: int, name: string}> $needs */
        $needs = [];
        $missing = [];
        foreach ($order->getItems() as $item) {
            $product = $item->getProduct();
            if (null === $product) {
                $missing[] = $item->getProductName();
                continue;
            }
            $key = $product->getId()->toBinary();
            $needs[$key] = [
                'id' => $product->getId(),
                'quantity' => ($needs[$key]['quantity'] ?? 0) + $item->getQuantity(),
                'name' => $item->getProductName(),
            ];
        }
        if ([] !== $missing) {
            throw new InsufficientStockException($missing);
        }

        // Ordre constant (identifiant binaire) : évite les interblocages entre paiements concurrents.
        ksort($needs);
        foreach ($needs as $need) {
            if (!$this->products->decrementStock($need['id'], $need['quantity'])) {
                throw new InsufficientStockException([$need['name']]);
            }
        }
    }

    /**
     * Noms des produits indisponibles (supprimés ou stock insuffisant), lecture sans verrou pour l'affichage.
     *
     * @return list<string>
     */
    public function unavailableItems(Order $order): array
    {
        $ids = [];
        /** @var array<string, array{quantity: int, name: string}> $needs */
        $needs = [];
        $unavailable = [];
        foreach ($order->getItems() as $item) {
            $product = $item->getProduct();
            if (null === $product) {
                $unavailable[] = $item->getProductName();
                continue;
            }
            $key = $product->getId()->toRfc4122();
            $ids[$key] = $product->getId();
            $needs[$key] = [
                'quantity' => ($needs[$key]['quantity'] ?? 0) + $item->getQuantity(),
                'name' => $item->getProductName(),
            ];
        }

        $stocks = $this->products->findStocksByIds(array_values($ids));
        foreach ($needs as $key => $need) {
            if (($stocks[$key] ?? 0) < $need['quantity']) {
                $unavailable[] = $need['name'];
            }
        }

        return $unavailable;
    }
}
