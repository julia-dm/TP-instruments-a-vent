<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Category;
use App\Repository\CategoryRepository;
use Twig\Attribute\AsTwigFunction;

/**
 * Fournit les catégories à la navigation du layout.
 */
final class NavigationExtension
{
    public function __construct(private readonly CategoryRepository $categories)
    {
    }

    /**
     * @return list<Category>
     */
    #[AsTwigFunction('nav_categories')]
    public function navCategories(): array
    {
        return $this->categories->findAllOrdered();
    }
}
