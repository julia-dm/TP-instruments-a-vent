<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Category;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\SlugField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * @extends AbstractCrudController<Category>
 */
#[IsGranted('ROLE_ADMIN')]
class CategoryCrudController extends AbstractCrudController
{
    use AdminFlashTrait;

    public static function getEntityFqcn(): string
    {
        return Category::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Catégorie')
            ->setEntityLabelInPlural('Catégories')
            ->setPageTitle(Crud::PAGE_INDEX, 'Catégories')
            ->setPageTitle(Crud::PAGE_NEW, 'Nouvelle catégorie')
            ->setPageTitle(Crud::PAGE_EDIT, 'Modifier la catégorie')
            ->setPageTitle(Crud::PAGE_DETAIL, 'Détail de la catégorie')
            ->setDefaultSort(['position' => 'ASC', 'name' => 'ASC'])
            ->setSearchFields(['name', 'slug'])
            ->setPaginatorPageSize(50);
    }

    public function configureActions(Actions $actions): Actions
    {
        // Suppression affichée seulement si la catégorie ne contient aucun produit
        $canDelete = static fn (mixed $category): bool => $category instanceof Category && 0 === $category->getProducts()->count();

        return $actions
            ->disable(Action::BATCH_DELETE)
            ->update(Crud::PAGE_INDEX, Action::DELETE, static fn (Action $action): Action => $action->displayIf($canDelete))
            ->update(Crud::PAGE_DETAIL, Action::DELETE, static fn (Action $action): Action => $action->displayIf($canDelete));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id', 'Identifiant')
            ->onlyOnDetail();

        yield TextField::new('name', 'Nom')
            ->setRequired(true)
            ->setHelp('100 caractères maximum, unique.');

        yield SlugField::new('slug', 'Slug')
            ->setTargetFieldName('name')
            ->setRequired(true)
            ->setHelp('Minuscules, chiffres et tirets, unique (ex. : bois-flutes-traversieres).');

        yield TextareaField::new('description', 'Description')
            ->hideOnIndex()
            ->setRequired(false);

        yield IntegerField::new('position', 'Position')
            ->setHelp('Ordre d\'affichage dans le catalogue (0 en premier).')
            ->setFormTypeOption('attr', ['min' => 0]);

        yield IntegerField::new('products', 'Produits')
            ->onlyOnIndex()
            ->setSortable(false)
            ->formatValue(static fn (mixed $value): int => $value instanceof Collection ? $value->count() : 0);
    }

    public function createIndexQueryBuilder(SearchDto $searchDto, EntityDto $entityDto, FieldCollection $fields, FilterCollection $filters): QueryBuilder
    {
        $queryBuilder = parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters);
        // Jointure pour compter les produits sans une requête par ligne
        $queryBuilder
            ->leftJoin('entity.products', 'categoryProduct')
            ->addSelect('categoryProduct');

        return $queryBuilder;
    }

    /**
     * Refuse la suppression côté serveur si la catégorie contient encore des produits.
     */
    public function deleteEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if (!$entityInstance instanceof Category) {
            throw new \InvalidArgumentException('Entité inattendue : Category attendue.');
        }

        if (0 !== $entityInstance->getProducts()->count()) {
            $this->addSafeFlash('danger', 'Suppression impossible : cette catégorie contient des produits. Déplacez-les vers une autre catégorie avant de la supprimer.');

            return;
        }

        parent::deleteEntity($entityManager, $entityInstance);
    }
}
