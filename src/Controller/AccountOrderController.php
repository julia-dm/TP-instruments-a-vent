<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Entity\User;
use App\Exception\OrderTransitionException;
use App\Repository\OrderRepository;
use App\Security\Voter\OrderVoter;
use App\Service\OrderCanceller;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

#[IsGranted('ROLE_USER')]
#[Cache(noStore: true)]
final class AccountOrderController extends AbstractController
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly OrderCanceller $canceller,
    ) {
    }

    #[Route('/compte/commandes', name: 'app_account_orders', methods: ['GET'])]
    public function index(#[CurrentUser] User $user): Response
    {
        return $this->render('account/orders.html.twig', [
            'orders' => $this->orders->findPlacedByCustomer($user),
        ]);
    }

    #[Route('/compte/commandes/{id}', name: 'app_account_order_show', requirements: ['id' => Requirement::UUID_V7], methods: ['GET'])]
    public function show(string $id, #[CurrentUser] User $user): Response
    {
        $order = $this->findOwnedOrder($id, $user);
        $this->denyAccessUnlessGranted(OrderVoter::VIEW, $order);

        return $this->render('account/order_show.html.twig', ['order' => $order]);
    }

    #[Route('/compte/commandes/{id}/annuler', name: 'app_account_order_cancel', requirements: ['id' => Requirement::UUID_V7], methods: ['POST'])]
    #[IsCsrfTokenValid('order-cancel', tokenKey: '_token')]
    public function cancel(string $id, #[CurrentUser] User $user): Response
    {
        $order = $this->findOwnedOrder($id, $user);
        $this->denyAccessUnlessGranted(OrderVoter::CANCEL, $order);

        try {
            $this->canceller->cancel($order);
            $this->addFlash('success', \sprintf('La commande %s a été annulée.', $order->getReference()));
        } catch (OrderTransitionException $e) {
            $this->addFlash('warning', $e->getMessage());
        }

        return $this->redirectToRoute('app_account_order_show', ['id' => $order->getId()->toRfc4122()]);
    }

    /** 404 (et non 403) si la commande n'existe pas ou appartient à un autre client. */
    private function findOwnedOrder(string $id, User $user): Order
    {
        return $this->orders->findOneByIdAndCustomer(Uuid::fromString($id), $user)
            ?? throw new NotFoundHttpException('Commande introuvable.');
    }
}
