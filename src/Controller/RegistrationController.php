<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\RegistrationData;
use App\Exception\EmailAlreadyUsedException;
use App\Form\RegistrationFormType;
use App\Service\RegistrationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

final class RegistrationController extends AbstractController
{
    public function __construct(
        private readonly RegistrationService $registrationService,
        private readonly Security $security,
        private readonly RateLimiterFactory $registrationLimiter,
    ) {
    }

    #[Route('/inscription', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(Request $request): Response
    {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('app_catalogue');
        }

        // Seules les soumissions (POST) consomment le quota, par adresse IP
        if ($request->isMethod('POST')
            && !$this->registrationLimiter->create($request->getClientIp())->consume()->isAccepted()) {
            return $this->render('registration/too_many_requests.html.twig', [], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
        }

        $form = $this->createForm(RegistrationFormType::class, new RegistrationData());
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $user = $this->registrationService->register($form->getData());
            } catch (EmailAlreadyUsedException $e) {
                $form->get('email')->addError(new FormError($e->getMessage()));

                return $this->render('registration/register.html.twig', ['form' => $form], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
            }

            $this->security->login($user, 'form_login', 'main');
            $this->addFlash('success', 'Bienvenue ! Votre compte a été créé.');

            return $this->redirectToRoute('app_catalogue');
        }

        return $this->render('registration/register.html.twig', ['form' => $form]);
    }
}
