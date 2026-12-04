<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Tests\Support\AdminTrait;
use App\Tests\Support\ConnexionTrait;
use App\Tests\Support\PaiementTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** CRUD des catégories : suppression interdite tant qu'elle contient des produits. */
final class CategoriesAdminTest extends WebTestCase
{
    use AdminTrait;
    use ConnexionTrait;
    use Factories;
    use PaiementTrait;
    use ResetDatabase;

    private function nombreDeCategories(): int
    {
        return (int) $this->connexion()->fetchOne('SELECT COUNT(*) FROM category');
    }

    public function testLaSuppressionDUneCategorieAvecProduitsEstImpossibleMemeParPostForge(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $categorie = CategoryFactory::createOne();
        ProductFactory::createOne(['category' => $categorie]);
        $vide = CategoryFactory::createOne();

        $client->request('GET', $this->urlAdmin('category', 'detail', (string) $categorie->getId()));
        self::assertSelectorNotExists('a.action-delete', 'Pas de bouton Supprimer pour une catégorie non vide.');

        $jeton = $this->jetonSuppression($client, 'category');
        $this->posterFormulaire($client, $this->urlAdmin('category', 'delete', (string) $categorie->getId()), ['token' => $jeton]);

        self::assertSame(2, $this->nombreDeCategories(), 'La catégorie non vide doit subsister.');
        self::assertSame(1, (int) $this->connexion()->fetchOne('SELECT COUNT(*) FROM product'), 'Le produit doit subsister.');
        $client->followRedirect();
        self::assertStringContainsString('Suppression impossible', $this->messagesFlash($client));

        $client->request('GET', $this->urlAdmin('category', 'detail', (string) $vide->getId()));
        self::assertSelectorExists('a.action-delete', 'Une catégorie vide peut être supprimée.');
    }

    public function testUneCategorieVideEstSupprimee(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $vide = CategoryFactory::createOne();

        $jeton = $this->jetonSuppression($client, 'category');
        $this->posterFormulaire($client, $this->urlAdmin('category', 'delete', (string) $vide->getId()), ['token' => $jeton]);

        self::assertSame(0, $this->nombreDeCategories(), 'La catégorie vide doit être supprimée.');
    }
}
