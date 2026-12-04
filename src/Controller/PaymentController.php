<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Exception\InsufficientStockException;
use App\Payment\PaymentGatewayUnavailableException;
use App\Payment\PaymentProcessor;
use App\Repository\OrderRepository;
use App\Security\Voter\OrderVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

/** Démarrage du paiement, indépendant de la passerelle active. */
#[IsGranted('ROLE_USER')]
#[Cache(noStore: true)]
final class PaymentController extends AbstractController
{
    public function __construct(
        private readonly OrderRepository $orders,
        /** @var \Closure(): PaymentProcessor Résolu à l'usage : une passerelle absente ne doit pas casser le contrôleur. */
        #[AutowireServiceClosure(PaymentProcessor::class)]
        private readonly \Closure $processor,
    ) {
    }

    #[Route('/compte/commandes/{id}/payer', name: 'app_account_order_pay', requirements: ['id' => Requirement::UUID_V7], methods: ['POST'])]
    #[IsCsrfTokenValid('order-pay', tokenKey: '_token')]
    public function start(string $id, #[CurrentUser] User $user): Response
    {
        $order = $this->orders->findOneByIdAndCustomer(Uuid::fromString($id), $user)
            ?? throw new NotFoundHttpException('Commande introuvable.');

        if (!$this->isGranted(OrderVoter::PAY, $order)) {
            $this->addFlash('warning', \sprintf('La commande %s ne peut pas être payée dans son état actuel.', $order->getReference()));

            return $this->redirectToRoute('app_account_order_show', ['id' => $id]);
        }

        try {
            return $this->redirect(($this->processor)()->start($order)->url);
        } catch (InsufficientStockException $e) {
            $this->addFlash('error', $e->getMessage());
        } catch (PaymentGatewayUnavailableException) {
            $this->addFlash('error', 'Le paiement est momentanément indisponible.');
        }

        return $this->redirectToRoute('app_account_order_show', ['id' => $id]);
    }
}
