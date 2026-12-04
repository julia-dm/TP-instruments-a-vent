<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Enum\OrderStatus;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
#[IsGranted('ROLE_ADMIN')]
class DashboardController extends AbstractDashboardController
{
    public function __construct(
        private readonly OrderRepository $orderRepository,
        private readonly ProductRepository $productRepository,
        private readonly AdminUrlGenerator $adminUrlGenerator,
    ) {
    }

    public function index(): Response
    {
        return $this->render('admin/dashboard.html.twig', [
            'counters' => [
                [
                    'label' => 'Commandes à expédier',
                    'count' => $this->orderRepository->countByStatus(OrderStatus::Paid),
                    'url' => $this->orderListUrl(OrderStatus::Paid),
                ],
                [
                    'label' => 'Commandes en attente de paiement',
                    'count' => $this->orderRepository->countByStatus(OrderStatus::PendingPayment),
                    'url' => $this->orderListUrl(OrderStatus::PendingPayment),
                ],
                [
                    'label' => 'Produits en rupture de stock',
                    'count' => $this->productRepository->countOutOfStock(),
                    'url' => $this->adminUrlGenerator
                        ->unsetAll()
                        ->setController(ProductCrudController::class)
                        ->setAction('index')
                        ->set('filters', [
                            'stock' => ['comparison' => '=', 'value' => 0],
                            'isActive' => true,
                        ])
                        ->generateUrl(),
                ],
            ],
        ]);
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('Souffle & Anche — Administration');
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Tableau de bord', 'fa fa-home');

        yield MenuItem::section('Catalogue');
        yield MenuItem::linkTo(CategoryCrudController::class, 'Catégories', 'fa fa-tags');
        yield MenuItem::linkTo(ProductCrudController::class, 'Produits', 'fa fa-music');

        yield MenuItem::section('Ventes');
        yield MenuItem::linkTo(OrderCrudController::class, 'Commandes', 'fa fa-receipt');

        yield MenuItem::section('Clients');
        yield MenuItem::linkTo(UserCrudController::class, 'Utilisateurs', 'fa fa-users');

        yield MenuItem::section();
        yield MenuItem::linkToRoute('Retour au site', 'fa fa-arrow-left', 'app_catalogue');
    }

    private function orderListUrl(OrderStatus $status): string
    {
        return $this->adminUrlGenerator
            ->unsetAll()
            ->setController(OrderCrudController::class)
            ->setAction('index')
            ->set('filters', ['status' => ['comparison' => '=', 'value' => $status->value]])
            ->generateUrl();
    }
}
