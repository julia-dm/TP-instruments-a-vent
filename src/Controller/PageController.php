<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Pages éditoriales publiques et statiques (aucune donnée métier).
 */
final class PageController extends AbstractController
{
    #[Route('/la-maison', name: 'app_maison', methods: ['GET'])]
    public function maison(): Response
    {
        return $this->render('pages/maison.html.twig');
    }

    #[Route('/service', name: 'app_service', methods: ['GET'])]
    public function service(): Response
    {
        return $this->render('pages/service.html.twig');
    }
}
