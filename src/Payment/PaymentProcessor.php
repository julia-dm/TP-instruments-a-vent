<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Exception\InsufficientStockException;
use App\Exception\OrderTransitionException;
use App\Service\OrderCanceller;
use App\Service\OrderTransitioner;
use App\Service\StockDecrementer;
use App\Workflow\OrderTransitionContext;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Logique de paiement commune à toutes les passerelles. Les journaux ne contiennent que la référence de commande.
 *
 * Attention : après une exception dans OrderTransitioner::applyLocked(), l'EntityManager est fermé.
 * L'appelant ne doit plus utiliser l'ORM (il redirige seulement) ; le statut réel est relu via DBAL.
 */
final class PaymentProcessor
{
    public function __construct(
        private readonly PaymentGatewayInterface $gateway,
        private readonly OrderTransitioner $transitioner,
        private readonly OrderCanceller $canceller,
        private readonly StockDecrementer $stockDecrementer,
        private readonly EntityManagerInterface $em,
        private readonly LoggerInterface $logger,
        private readonly ?ManagerRegistry $registry = null,
    ) {
    }

    /** @throws InsufficientStockException si un produit n'est plus disponible : on n'envoie pas le client payer */
    public function start(Order $order): PaymentRedirect
    {
        $unavailable = $this->stockDecrementer->unavailableItems($order);
        if ([] !== $unavailable) {
            throw new InsufficientStockException($unavailable);
        }

        $this->logger->info('Paiement démarré pour la commande {reference}.', [
            'reference' => $order->getReference(),
            'gateway' => $this->gateway->getName(),
        ]);

        return $this->gateway->start($order);
    }

    public function confirm(Order $order, string $gateway, string $transactionId): PaymentOutcome
    {
        $reference = $order->getReference();
        $id = $order->getId();

        try {
            $this->applyPay($order, $gateway, $transactionId);
        } catch (RetryableException) {
            // Interblocage ou délai de verrou : une seule nouvelle tentative, sur un EntityManager réinitialisé.
            $this->logger->warning('Verrou en conflit sur la commande {reference}, nouvelle tentative.', ['reference' => $reference]);
            $retry = $this->reloadOrder($id);
            if (null === $retry) {
                return PaymentOutcome::Retry;
            }

            try {
                $this->applyPay($retry, $gateway, $transactionId);
            } catch (RetryableException) {
                $this->logger->error('Paiement abandonné (verrou) pour la commande {reference}.', ['reference' => $reference]);

                return PaymentOutcome::Retry;
            } catch (\Throwable $e) {
                return $this->outcomeFor($e, $reference, $id);
            }
        } catch (InsufficientStockException|OrderTransitionException $e) {
            return $this->outcomeFor($e, $reference, $id);
        }

        $this->logger->info('Commande {reference} payée.', [
            'reference' => $reference,
            'gateway' => $gateway,
            'transaction_id' => $transactionId,
        ]);

        return PaymentOutcome::Paid;
    }

    public function abandon(Order $order): PaymentOutcome
    {
        try {
            $this->canceller->cancel($order);
        } catch (OrderTransitionException) {
            return PaymentOutcome::NotPayable;
        }

        $this->logger->info('Paiement abandonné, commande {reference} annulée.', ['reference' => $order->getReference()]);

        return PaymentOutcome::Cancelled;
    }

    /** Aucune transition : la commande reste en attente de paiement. */
    public function fail(Order $order): void
    {
        $this->logger->info('Paiement refusé (simulation) pour la commande {reference}.', ['reference' => $order->getReference()]);
    }

    private function applyPay(Order $order, string $gateway, string $transactionId): void
    {
        $this->transitioner->applyLocked($order, 'pay', [
            OrderTransitionContext::SOURCE => OrderTransitionContext::SOURCE_PAYMENT,
            OrderTransitionContext::GATEWAY => $gateway,
            OrderTransitionContext::TRANSACTION_ID => $transactionId,
        ]);
    }

    /** Après un échec transactionnel l'EntityManager est fermé : on le réinitialise avant de recharger la commande. */
    private function reloadOrder(Uuid $id): ?Order
    {
        if (null === $this->registry) {
            return null;
        }
        $this->registry->resetManager();

        return $this->registry->getManager()->find(Order::class, $id);
    }

    private function outcomeFor(\Throwable $e, string $reference, Uuid $id): PaymentOutcome
    {
        if ($e instanceof InsufficientStockException) {
            $this->logger->warning('Paiement refusé (stock) pour la commande {reference}.', ['reference' => $reference]);

            return PaymentOutcome::OutOfStock;
        }
        if (!$e instanceof OrderTransitionException) {
            throw $e;
        }

        $status = $this->em->getConnection()->fetchOne(
            'SELECT status FROM `order` WHERE id = :id',
            ['id' => $id],
            ['id' => UuidType::NAME],
        );

        return OrderStatus::Paid->value === $status ? PaymentOutcome::AlreadyPaid : PaymentOutcome::NotPayable;
    }
}
