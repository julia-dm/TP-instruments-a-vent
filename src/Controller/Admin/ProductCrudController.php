<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Product;
use App\Exception\AdminGuardException;
use App\Repository\OrderItemRepository;
use App\Service\Admin\ProductAdminUpdater;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\HiddenField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\NumericFilter;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;
use Vich\UploaderBundle\Form\Type\VichImageType;

/**
 * @extends AbstractCrudController<Product>
 */
#[IsGranted('ROLE_ADMIN')]
class ProductCrudController extends AbstractCrudController
{
    use AdminFlashTrait;

    public function __construct(
        private readonly ProductAdminUpdater $productUpdater,
        private readonly OrderItemRepository $orderItemRepository,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Product::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Produit')
            ->setEntityLabelInPlural('Produits')
            ->setPageTitle(Crud::PAGE_INDEX, 'Produits')
            ->setPageTitle(Crud::PAGE_NEW, 'Nouveau produit')
            ->setPageTitle(Crud::PAGE_EDIT, 'Modifier le produit')
            ->setPageTitle(Crud::PAGE_DETAIL, 'Détail du produit')
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setSearchFields(['name', 'description', 'category.name'])
            ->setPaginatorPageSize(30);
    }

    public function configureActions(Actions $actions): Actions
    {
        // Suppression masquée si le produit figure dans une commande en attente de paiement (ADR 0006 §3)
        $canDelete = fn (mixed $product): bool => $product instanceof Product
            && !$this->orderItemRepository->existsInPendingPaymentOrder($product);

        return $actions
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->disable(Action::BATCH_DELETE)
            ->update(Crud::PAGE_INDEX, Action::DELETE, static fn (Action $action): Action => $action->displayIf($canDelete))
            ->update(Crud::PAGE_DETAIL, Action::DELETE, static fn (Action $action): Action => $action->displayIf($canDelete));
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(EntityFilter::new('category', 'Catégorie'))
            ->add(NumericFilter::new('stock', 'Stock'))
            ->add(BooleanFilter::new('isActive', 'Actif'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id', 'Identifiant')
            ->onlyOnDetail();

        yield TextField::new('name', 'Nom')
            ->setRequired(true);

        yield AssociationField::new('category', 'Catégorie')
            ->setRequired(true);

        yield TextareaField::new('description', 'Description')
            ->hideOnIndex()
            ->setRequired(false);

        yield MoneyField::new('priceInCents', 'Prix TTC')
            ->setCurrency('EUR')
            ->setStoredAsCents(true)
            ->setFormTypeOption('input', 'integer');

        yield IntegerField::new('stock', 'Stock')
            ->setFormTypeOption('attr', ['min' => 0]);

        yield BooleanField::new('isActive', 'Actif')
            ->renderAsSwitch(Crud::PAGE_INDEX !== $pageName)
            ->setHelp('Préférez désactiver un produit plutôt que le supprimer.');

        // Aperçu sur l'index et le détail
        yield ImageField::new('imageFilename', 'Image')
            ->setBasePath('uploads/products')
            ->hideOnForm();

        // Téléversement Vich dans les formulaires (ni suppression ni lien de téléchargement)
        yield TextField::new('imageFile', 'Image')
            ->setFormType(VichImageType::class)
            ->setFormTypeOptions([
                'allow_delete' => false,
                'download_uri' => false,
                'imagine_pattern' => 'product_thumb',
            ])
            ->setHelp('JPEG, PNG ou WebP, 5 Mo au plus. Pour changer l\'image, téléversez-en une autre.')
            ->onlyOnForms();

        // Version lue à l'affichage du formulaire d'édition, renvoyée au POST (verrou optimiste)
        yield HiddenField::new('expectedVersion')
            ->setFormTypeOptions([
                'constraints' => [
                    new Assert\NotBlank(message: 'La version de la fiche est absente : rouvrez la fiche avant d\'enregistrer.'),
                    new Assert\Regex(pattern: '/^\d+$/', message: 'La version de la fiche est invalide : rouvrez la fiche avant d\'enregistrer.'),
                ],
            ])
            ->setFormTypeOption('setter', static function (Product $product, mixed $value): void {
                $product->setExpectedVersion(null === $value || '' === $value ? null : (int) $value);
            })
            ->onlyWhenUpdating();

        yield DateTimeField::new('createdAt', 'Créé le')
            ->onlyOnDetail();

        yield DateTimeField::new('updatedAt', 'Modifié le')
            ->onlyOnDetail();
    }

    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if (!$entityInstance instanceof Product) {
            throw new \InvalidArgumentException('Entité inattendue : Product attendu.');
        }

        // Le basculement ajax de « Actif » (PATCH + jeton CSRF dédié) n'affiche pas le formulaire : pas de version attendue
        $request = $this->getContext()?->getRequest();
        $isAjax = $request?->isXmlHttpRequest() ?? false;

        if (!$isAjax) {
            // Lecture directe de la requête : en PATCH (clearMissing=false), un champ omis garderait la version courante
            $submitted = $request?->request->all('Product')['expectedVersion'] ?? null;
            $entityInstance->setExpectedVersion(\is_string($submitted) && ctype_digit($submitted) ? (int) $submitted : null);
        }

        try {
            $this->productUpdater->update($entityInstance, !$isAjax);
        } catch (AdminGuardException $exception) {
            $entityManager->refresh($entityInstance);
            $this->addSafeFlash('danger', $exception->getMessage());
        } catch (OptimisticLockException) {
            // lock() ne ferme pas l'EntityManager : on abandonne la modification refusée
            $entityManager->refresh($entityInstance);
            $this->addSafeFlash('danger', 'Modification non enregistrée : ce produit a été modifié entre-temps (une vente ou un remboursement a pu changer son stock). Rouvrez la fiche pour reprendre la modification à partir des valeurs à jour.');
        }
    }

    /**
     * Refuse la suppression côté serveur si le produit figure dans une commande en attente de paiement.
     */
    public function deleteEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if (!$entityInstance instanceof Product) {
            throw new \InvalidArgumentException('Entité inattendue : Product attendu.');
        }

        if ($this->orderItemRepository->existsInPendingPaymentOrder($entityInstance)) {
            $this->addSafeFlash('danger', 'Suppression impossible : ce produit figure dans une commande en attente de paiement. Désactivez-le plutôt (case « Actif ») pour le retirer du catalogue.');

            return;
        }

        parent::deleteEntity($entityManager, $entityInstance);
    }
}
