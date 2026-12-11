<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\User;
use App\Exception\AdminGuardException;
use App\Service\Admin\UserAdminGuard;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use Psr\Log\LoggerInterface;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractCrudController<User>
 */
#[IsGranted('ROLE_ADMIN')]
class UserCrudController extends AbstractCrudController
{
    use AdminFlashTrait;

    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly UserAdminGuard $guard,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Utilisateur')
            ->setEntityLabelInPlural('Utilisateurs')
            ->setPageTitle(Crud::PAGE_INDEX, 'Utilisateurs')
            ->setPageTitle(Crud::PAGE_NEW, 'Nouvel utilisateur')
            ->setPageTitle(Crud::PAGE_EDIT, 'Modifier l\'utilisateur')
            ->setPageTitle(Crud::PAGE_DETAIL, 'Détail de l\'utilisateur')
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setSearchFields(['email'])
            ->setPaginatorPageSize(30);
    }

    public function configureActions(Actions $actions): Actions
    {
        // Suppression : pas soi-même, et seulement sans commande
        $canDelete = function (mixed $user): bool {
            $current = $this->getUser();

            return $user instanceof User
                && $current instanceof User
                && !$user->getId()->equals($current->getId())
                && $user->getOrders()->isEmpty();
        };

        return $actions
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->disable(Action::BATCH_DELETE)
            ->update(Crud::PAGE_INDEX, Action::DELETE, static fn (Action $action): Action => $action->displayIf($canDelete))
            ->update(Crud::PAGE_DETAIL, Action::DELETE, static fn (Action $action): Action => $action->displayIf($canDelete));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id', 'Identifiant')
            ->onlyOnDetail();

        yield EmailField::new('email', 'Adresse e-mail')
            ->setRequired(true);

        // ROLE_USER est implicite : seul le rôle administrateur est modifiable
        $current = $this->getUser();
        $isSelf = false;
        if (Crud::PAGE_EDIT === $pageName && $current instanceof User) {
            $edited = $this->getContext()?->getEntity()->getInstance();
            $isSelf = $edited instanceof User && $edited->getId()->equals($current->getId());
        }

        yield ChoiceField::new('roles', 'Rôles')
            ->setChoices(['Administrateur' => 'ROLE_ADMIN'])
            ->allowMultipleChoices()
            ->renderExpanded()
            ->setFormTypeOption('disabled', $isSelf)
            ->setHelp($isSelf ? 'Vous ne pouvez pas vous retirer le rôle administrateur.' : 'Tout utilisateur a le rôle « client » par défaut.');

        yield IntegerField::new('orders', 'Commandes')
            ->onlyOnIndex()
            ->setSortable(false)
            ->formatValue(static fn (mixed $value): int => $value instanceof Collection ? $value->count() : 0);

        yield DateTimeField::new('createdAt', 'Inscrit le')
            ->hideOnForm();
    }

    public function createIndexQueryBuilder(SearchDto $searchDto, EntityDto $entityDto, FieldCollection $fields, FilterCollection $filters): QueryBuilder
    {
        $queryBuilder = parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters);
        // Jointure pour compter les commandes sans une requête par ligne
        $queryBuilder
            ->leftJoin('entity.orders', 'userOrder')
            ->addSelect('userOrder');

        return $queryBuilder;
    }

    /**
     * @return FormBuilderInterface<mixed>
     */
    public function createNewFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        return $this->addPasswordField(parent::createNewFormBuilder($entityDto, $formOptions, $context), true);
    }

    /**
     * @return FormBuilderInterface<mixed>
     */
    public function createEditFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        return $this->addPasswordField(parent::createEditFormBuilder($entityDto, $formOptions, $context), false);
    }

    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if (!$entityInstance instanceof User) {
            throw new \InvalidArgumentException('Entité inattendue : User attendu.');
        }

        $current = $this->getUser();
        try {
            if ($current instanceof User) {
                $this->guard->assertCanUpdate($current, $entityInstance);
            }
        } catch (AdminGuardException $exception) {
            // Abandonne les modifications refusées (elles resteraient sinon dans l'UnitOfWork)
            $entityManager->refresh($entityInstance);
            $this->addSafeFlash('danger', $exception->getMessage());

            return;
        }

        parent::updateEntity($entityManager, $entityInstance);
        $this->journaliser('modifié', $entityInstance);
    }

    public function persistEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        parent::persistEntity($entityManager, $entityInstance);

        if ($entityInstance instanceof User) {
            $this->journaliser('créé', $entityInstance);
        }
    }

    public function deleteEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if (!$entityInstance instanceof User) {
            throw new \InvalidArgumentException('Entité inattendue : User attendu.');
        }

        $current = $this->getUser();
        try {
            if (!$current instanceof User) {
                throw new AdminGuardException('Suppression impossible : administrateur non identifié.');
            }
            $this->guard->assertCanDelete($current, $entityInstance);
        } catch (AdminGuardException $exception) {
            $this->addSafeFlash('danger', $exception->getMessage());

            return;
        }

        // Identifiant lu avant la suppression
        $userId = $entityInstance->getId()->toRfc4122();
        parent::deleteEntity($entityManager, $entityInstance);
        $this->journaliser('supprimé', $entityInstance, $userId);
    }

    /** Trace l'action d'administration : identifiants (UUID) de l'administrateur et de l'utilisateur ciblé ; jamais d'e-mail ni de mot de passe (données personnelles). */
    private function journaliser(string $action, User $cible, ?string $cibleId = null): void
    {
        $admin = $this->getUser();
        $this->logger->info('Administration : utilisateur {action}.', [
            'action' => $action,
            'admin_id' => $admin instanceof User ? $admin->getId()->toRfc4122() : null,
            'user_id' => $cibleId ?? $cible->getId()->toRfc4122(),
        ]);
    }

    /**
     * Ajoute le champ non mappé du mot de passe en clair ; il est haché après validation du formulaire.
     *
     * @param FormBuilderInterface<mixed> $builder
     *
     * @return FormBuilderInterface<mixed>
     */
    private function addPasswordField(FormBuilderInterface $builder, bool $required): FormBuilderInterface
    {
        $lengthConstraint = new Assert\Length(min: 8, max: 4096, minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.');

        $builder->add('plainPassword', RepeatedType::class, [
            'type' => PasswordType::class,
            'mapped' => false,
            'required' => $required,
            'first_options' => [
                'label' => 'Mot de passe',
                'attr' => ['autocomplete' => 'new-password'],
                'help' => $required
                    ? '8 caractères au moins.'
                    : 'Laissez vide pour conserver le mot de passe actuel. Si vous changez votre propre mot de passe, vous serez déconnecté.',
            ],
            'second_options' => [
                'label' => 'Confirmer le mot de passe',
                'attr' => ['autocomplete' => 'new-password'],
            ],
            'invalid_message' => 'Les deux mots de passe doivent être identiques.',
            'constraints' => $required
                ? [new Assert\NotBlank(message: 'Le mot de passe est obligatoire.'), $lengthConstraint]
                : [$lengthConstraint],
        ]);

        // Priorité négative : s'exécute après la validation de Symfony
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $form = $event->getForm();
            $user = $event->getData();
            if (!$form->isValid() || !$user instanceof User) {
                return;
            }

            $plainPassword = $form->get('plainPassword')->getData();
            if (\is_string($plainPassword) && '' !== $plainPassword) {
                $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));
            }
        }, -10);

        return $builder;
    }
}
