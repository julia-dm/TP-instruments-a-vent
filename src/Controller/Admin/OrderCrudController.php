<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Exception\OrderTransitionException;
use App\Service\Admin\OrderAdminTransitions;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Commandes en lecture seule ; seules les transitions `ship`, `cancel` et `refund` sont proposées.
 *
 * @extends AbstractCrudController<Order>
 */
#[IsGranted('ROLE_ADMIN')]
class OrderCrudController extends AbstractCrudController
{
    use AdminFlashTrait;

    private const TRANSITION_LABELS = [
        'ship' => 'Marquer expédiée',
        'cancel' => 'Annuler',
        'refund' => 'Rembourser',
    ];

    private const TRANSITION_CSS = [
        'ship' => 'btn-primary',
        'cancel' => 'btn-warning',
        'refund' => 'btn-danger',
    ];

    public function __construct(
        private readonly OrderAdminTransitions $transitions,
        private readonly AdminUrlGenerator $adminUrlGenerator,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Order::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Commande')
            ->setEntityLabelInPlural('Commandes')
            ->setPageTitle(Crud::PAGE_INDEX, 'Commandes')
            ->setPageTitle(Crud::PAGE_DETAIL, static fn (Order $order): string => 'Commande '.$order->getReference())
            ->setDefaultSort(['placedAt' => 'DESC'])
            ->setSearchFields(['reference', 'customer.email'])
            ->setPaginatorPageSize(30);
    }

    public function configureActions(Actions $actions): Actions
    {
        $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL);

        foreach (OrderAdminTransitions::ALLOWED as $transition) {
            $action = Action::new($transition, self::TRANSITION_LABELS[$transition])
                ->linkToCrudAction($transition)
                ->setTemplatePath('admin/order/_workflow_action.html.twig')
                ->setCssClass(self::TRANSITION_CSS[$transition])
                ->displayIf(fn (mixed $order): bool => $order instanceof Order
                    && \in_array($transition, $this->transitions->available($order), true));

            $actions->add(Crud::PAGE_DETAIL, $action);
        }

        return $actions;
    }

    public function configureFilters(Filters $filters): Filters
    {
        $statuses = [];
        foreach (OrderStatus::cases() as $status) {
            $statuses[$status->value] = $status->label();
        }

        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setTranslatableChoices($statuses))
            ->add(DateTimeFilter::new('placedAt', 'Passée le'));
    }

    public function configureFields(string $pageName): iterable
    {
        $choices = [];
        foreach (OrderStatus::cases() as $status) {
            $choices[$status->label()] = $status;
        }

        yield TextField::new('reference', 'Référence');

        yield TextField::new('customer.email', 'Client');

        yield ChoiceField::new('status', 'Statut')
            ->setChoices($choices)
            ->renderAsBadges([
                OrderStatus::Cart->value => 'secondary',
                OrderStatus::PendingPayment->value => 'warning',
                OrderStatus::Paid->value => 'info',
                OrderStatus::Shipped->value => 'success',
                OrderStatus::Cancelled->value => 'danger',
                OrderStatus::Refunded->value => 'dark',
            ]);

        yield MoneyField::new('totalInCents', 'Total TTC')
            ->setCurrency('EUR')
            ->setStoredAsCents(true);

        yield DateTimeField::new('placedAt', 'Passée le');

        yield DateTimeField::new('createdAt', 'Créée le')
            ->onlyOnDetail();

        yield DateTimeField::new('updatedAt', 'Modifiée le')
            ->onlyOnDetail();

        yield Field::new('shippingAddress', 'Adresse de livraison')
            ->setTemplatePath('admin/order/_shipping_address.html.twig')
            ->onlyOnDetail();

        yield Field::new('items', 'Lignes de commande')
            ->setTemplatePath('admin/order/_items.html.twig')
            ->onlyOnDetail();
    }

    /**
     * @param AdminContext<Order> $context
     */
    #[AdminRoute(path: '/{entityId}/ship', name: 'ship', options: ['methods' => ['POST']])]
    public function ship(AdminContext $context, Request $request): Response
    {
        return $this->applyTransition($context, $request, 'ship');
    }

    /**
     * @param AdminContext<Order> $context
     */
    #[AdminRoute(path: '/{entityId}/cancel', name: 'cancel', options: ['methods' => ['POST']])]
    public function cancel(AdminContext $context, Request $request): Response
    {
        return $this->applyTransition($context, $request, 'cancel');
    }

    /**
     * @param AdminContext<Order> $context
     */
    #[AdminRoute(path: '/{entityId}/refund', name: 'refund', options: ['methods' => ['POST']])]
    public function refund(AdminContext $context, Request $request): Response
    {
        return $this->applyTransition($context, $request, 'refund');
    }

    /**
     * @param AdminContext<Order> $context
     */
    private function applyTransition(AdminContext $context, Request $request, string $transition): RedirectResponse
    {
        $order = $context->getEntity()->getInstance();
        $admin = $this->getUser();
        if (!$order instanceof Order || !$admin instanceof User) {
            throw $this->createNotFoundException();
        }

        $detailUrl = $this->adminUrlGenerator
            ->unsetAll()
            ->setController(self::class)
            ->setAction(Action::DETAIL)
            ->setEntityId((string) $order->getId())
            ->generateUrl();

        if (!$this->isCsrfTokenValid('admin-order-'.$transition, $request->request->getString('_token'))) {
            $this->addSafeFlash('danger', 'Jeton de sécurité invalide : l\'action n\'a pas été exécutée. Rechargez la page et réessayez.');

            return $this->redirect($detailUrl);
        }

        $reference = $order->getReference();
        try {
            $this->transitions->apply($order, $transition, $admin);
            $this->addSafeFlash('success', \sprintf('Commande %s : action « %s » effectuée.', $reference, self::TRANSITION_LABELS[$transition]));
        } catch (OrderTransitionException $exception) {
            // L'EntityManager peut être fermé : plus aucune opération ORM après ce point
            $this->addSafeFlash('danger', $exception->getMessage());
        } catch (\Throwable $exception) {
            $this->logger->error('Échec de la transition « {transition} » depuis l\'administration.', [
                'transition' => $transition,
                'reference' => $reference,
                'exception' => $exception,
            ]);
            $this->addSafeFlash('danger', \sprintf('Commande %s : l\'action « %s » a échoué, rien n\'a été modifié.', $reference, self::TRANSITION_LABELS[$transition]));
        }

        return $this->redirect($detailUrl);
    }
}
