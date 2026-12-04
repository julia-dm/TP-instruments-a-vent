<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Checkout\CheckoutData;
use App\Dto\Checkout\ShippingAddressData;
use App\Entity\User;
use App\Exception\CartChangedException;
use App\Exception\EmptyCartException;
use App\Exception\OrderTotalTooHighException;
use App\Form\CheckoutType;
use App\Repository\OrderRepository;
use App\Service\CartService;
use App\Service\OrderPlacer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Cache(noStore: true)]
final class CheckoutController extends AbstractController
{
    public function __construct(
        private readonly CartService $cart,
        private readonly OrderPlacer $orderPlacer,
        private readonly OrderRepository $orders,
        private readonly RateLimiterFactory $checkoutLimiter,
    ) {
    }

    #[Route('/commande', name: 'app_checkout', methods: ['GET', 'POST'])]
    public function checkout(Request $request, #[CurrentUser] User $user): Response
    {
        // Seules les soumissions (POST) consomment le quota, par utilisateur
        if ($request->isMethod('POST')
            && !$this->checkoutLimiter->create($user->getUserIdentifier())->consume()->isAccepted()) {
            return $this->render('checkout/too_many_requests.html.twig', [], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
        }

        $summary = $this->cart->getCart();

        if ($summary->isEmpty()) {
            $this->addFlash('warning', 'Votre panier est vide.');

            return $this->redirectToRoute('app_cart');
        }
        if ([] !== $summary->notices) {
            // La session est déjà réécrite : la page panier ne réafficherait plus ces corrections.
            foreach ($summary->notices as $notice) {
                $this->addFlash('warning', $notice);
            }

            return $this->redirectToRoute('app_cart');
        }

        $data = new CheckoutData();
        $previous = $this->orders->findLatestShippingAddress($user);
        if (null !== $previous) {
            $data->address = ShippingAddressData::fromEmbeddable($previous);
        }
        $data->cartFingerprint = $summary->fingerprint();

        $form = $this->createForm(CheckoutType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $order = $this->orderPlacer->place($user, $data->address->toEmbeddable(), (string) $data->cartFingerprint);
            } catch (EmptyCartException $e) {
                $this->addFlash('warning', $e->getMessage());

                return $this->redirectToRoute('app_cart');
            } catch (OrderTotalTooHighException $e) {
                $this->addFlash('warning', $e->getMessage());

                return $this->redirectToRoute('app_cart');
            } catch (CartChangedException $e) {
                foreach ($e->getNotices() as $notice) {
                    $this->addFlash('warning', $notice);
                }
                $this->addFlash('warning', $e->getMessage());

                return $this->redirectToRoute('app_cart');
            }

            $this->addFlash('success', \sprintf('Commande %s enregistrée, en attente de paiement.', $order->getReference()));

            return $this->redirectToRoute('app_account_order_show', ['id' => $order->getId()->toRfc4122()]);
        }

        return $this->render('checkout/index.html.twig', [
            'form' => $form,
            'cart' => $summary,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
