<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\CatalogueQuery;
use App\Entity\Category;
use App\Entity\Product;
use App\Repository\CategoryRepository;
use App\Repository\ProductRepository;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

final class CatalogueController extends AbstractController
{
    private const FEATURED_COUNT = 6;

    public function __construct(
        private readonly ProductRepository $products,
        private readonly CategoryRepository $categories,
    ) {
    }

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function home(): Response
    {
        return $this->render('home/index.html.twig', [
            'categories' => $this->categories->findAllOrdered(),
            'featured' => $this->products->findFeatured(self::FEATURED_COUNT),
        ]);
    }

    #[Route('/catalogue', name: 'app_catalogue', methods: ['GET'])]
    public function index(#[MapQueryString] CatalogueQuery $query = new CatalogueQuery()): Response
    {
        return $this->listing($query, null);
    }

    #[Route('/catalogue/{slug}', name: 'app_catalogue_category', requirements: ['slug' => '[a-z0-9-]+'], methods: ['GET'])]
    public function category(
        #[MapEntity(mapping: ['slug' => 'slug'])] Category $category,
        #[MapQueryString] CatalogueQuery $query = new CatalogueQuery(),
    ): Response {
        return $this->listing($query, $category);
    }

    #[Route('/produit/{id}', name: 'app_product_show', requirements: ['id' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'], methods: ['GET'])]
    public function show(#[MapEntity(id: 'id')] Product $product): Response
    {
        if (!$product->isActive()) {
            throw new NotFoundHttpException('Produit introuvable.');
        }

        return $this->render('catalogue/show.html.twig', ['product' => $product]);
    }

    private function listing(CatalogueQuery $query, ?Category $category): Response
    {
        $paginator = $this->products->findActivePaginated($query->page, $category, ProductRepository::PER_PAGE, $query);
        $pages = max(1, (int) ceil(\count($paginator) / ProductRepository::PER_PAGE));

        if ($query->page > $pages) {
            throw new NotFoundHttpException('Page inexistante.');
        }

        return $this->render('catalogue/index.html.twig', [
            'products' => $paginator,
            'category' => $category,
            'categories' => $this->categories->findAllOrdered(),
            'query' => $query,
            'page' => $query->page,
            'pages' => $pages,
        ]);
    }
}
