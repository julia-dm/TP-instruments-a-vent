<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Entity\User;
use App\Payment\Fake\FakePaymentGateway;
use App\Payment\PaymentOutcome;
use App\Payment\PaymentProcessor;
use App\Repository\OrderRepository;
use App\Security\Voter\OrderVoter;
use App\Service\StockDecrementer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

/** Fausse passerelle bancaire : trois boutons (succès, échec, abandon). 404 si une autre passerelle est active. */
#[IsGranted('ROLE_USER')]
#[Route('/paiement-factice/{id}', requirements: ['id' => Requirement::UUID_V7])]
#[Cache(noStore: true)]
final class FakePaymentController extends AbstractController
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly FakePaymentGateway $gateway,
        /** @var \Closure(): PaymentProcessor */
        #[AutowireServiceClosure(PaymentProcessor::class)]
        private readonly \Closure $processor,
        private readonly StockDecrementer $stock,
    ) {
    }

    #[Route('', name: 'app_fake_payment_show', methods: ['GET'])]
    public function show(string $id, #[CurrentUser] User $user): Response
    {
        $order = $this->loadOrder($id, $user);
        if (!$this->isGranted(OrderVoter::PAY, $order)) {
            return $this->notPayable($order);
        }

        return $this->render('payment/fake_gateway.html.twig', [
            'order' => $order,
            'unavailable' => $this->stock->unavailableItems($order),
        ]);
    }

    #[Route('/succes', name: 'app_fake_payment_success', methods: ['POST'])]
    #[IsCsrfTokenValid('fake-payment', tokenKey: '_token')]
    public function success(string $id, #[CurrentUser] User $user): Response
    {
        $order = $this->loadOrder($id, $user);
        if (!$this->isGranted(OrderVoter::PAY, $order)) {
            return $this->notPayable($order);
        }

        // Après un échec transactionnel l'EntityManager est fermé : on ne fait que rediriger.
        $reference = $order->getReference();
        $outcome = ($this->processor)()->confirm($order, $this->gateway->getName(), $this->gateway->newTransactionId());

        match ($outcome) {
            PaymentOutcome::Paid => $this->addFlash('success', \sprintf('Paiement accepté (simulation). La commande %s est payée, un e-mail de confirmation vous a été envoyé.', $reference)),
            PaymentOutcome::AlreadyPaid => $this->addFlash('info', \sprintf('La commande %s est déjà payée.', $reference)),
            PaymentOutcome::OutOfStock => $this->addFlash('error', \sprintf('Paiement impossible : un produit n\'est plus disponible en quantité suffisante. La commande %s reste en attente de paiement, rien n\'a été débité.', $reference)),
            PaymentOutcome::Retry => $this->addFlash('error', 'Le paiement n\'a pas pu aboutir, veuillez réessayer.'),
            default => $this->addFlash('warning', \sprintf('La commande %s ne peut pas être payée dans son état actuel.', $reference)),
        };

        return $this->toOrder($id);
    }

    #[Route('/echec', name: 'app_fake_payment_failure', methods: ['POST'])]
    #[IsCsrfTokenValid('fake-payment', tokenKey: '_token')]
    public function failure(string $id, #[CurrentUser] User $user): Response
    {
        $order = $this->loadOrder($id, $user);
        if (!$this->isGranted(OrderVoter::PAY, $order)) {
            return $this->notPayable($order);
        }

        ($this->processor)()->fail($order);
        $this->addFlash('error', 'Paiement refusé (simulation) : fonds insuffisants. Votre commande reste en attente de paiement, vous pouvez réessayer.');

        return $this->toOrder($id);
    }

    #[Route('/abandon', name: 'app_fake_payment_abandon', methods: ['POST'])]
    #[IsCsrfTokenValid('fake-payment', tokenKey: '_token')]
    public function abandon(string $id, #[CurrentUser] User $user): Response
    {
        $order = $this->loadOrder($id, $user);
        if (!$this->isGranted(OrderVoter::PAY, $order)) {
            return $this->notPayable($order);
        }

        $reference = $order->getReference();
        if (PaymentOutcome::Cancelled === ($this->processor)()->abandon($order)) {
            $this->addFlash('info', \sprintf('Paiement abandonné : la commande %s a été annulée.', $reference));
        } else {
            $this->addFlash('warning', \sprintf('La commande %s ne peut pas être annulée dans son état actuel.', $reference));
        }

        return $this->toOrder($id);
    }

    /** 404 si la passerelle factice est inactive, ou si la commande n'existe pas / appartient à un autre client. */
    private function loadOrder(string $id, User $user): Order
    {
        if (!$this->gateway->isActive()) {
            throw new NotFoundHttpException();
        }

        return $this->orders->findOneByIdAndCustomer(Uuid::fromString($id), $user)
            ?? throw new NotFoundHttpException('Commande introuvable.');
    }

    private function notPayable(Order $order): RedirectResponse
    {
        $this->addFlash('warning', \sprintf('La commande %s ne peut pas être payée dans son état actuel.', $order->getReference()));

        return $this->toOrder($order->getId()->toRfc4122());
    }

    private function toOrder(string $id): RedirectResponse
    {
        return $this->redirectToRoute('app_account_order_show', ['id' => $id]);
    }
}
