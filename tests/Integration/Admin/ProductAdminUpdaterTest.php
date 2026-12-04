<?php

declare(strict_types=1);

namespace App\Tests\Integration\Admin;

use App\Entity\Product;
use App\Repository\ProductRepository;
use App\Service\Admin\ProductAdminUpdater;
use App\Tests\Support\PaiementTrait;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Enregistrement d'un produit par l'administration, avec contrôle de version. */
final class ProductAdminUpdaterTest extends KernelTestCase
{
    use Factories;
    use PaiementTrait;
    use ResetDatabase;

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function updater(): ProductAdminUpdater
    {
        return static::getContainer()->get(ProductAdminUpdater::class);
    }

    /** @return array<int|string, mixed> */
    private function enBase(Product $produit): array
    {
        return (array) $this->connexion()->fetchAssociative('SELECT name, stock, version FROM product WHERE id = ?', [$produit->getId()->toBinary()]);
    }

    /** Produit rechargé comme le ferait EasyAdmin à l'affichage du formulaire. */
    private function recharger(Product $produit): Product
    {
        $id = $produit->getId();
        $this->em()->clear();

        $produit = $this->em()->find(Product::class, $id);
        \assert($produit instanceof Product);

        return $produit;
    }

    public function testUneVersionAJourEstEnregistreeEtLaVersionSIncremente(): void
    {
        $produit = $this->recharger($this->produit(stock: 5, nom: 'Avant'));
        $produit->setExpectedVersion($produit->getVersion());
        $produit->setName('Après');

        $this->updater()->update($produit);

        $ligne = $this->enBase($produit);
        self::assertSame('Après', $ligne['name']);
        self::assertSame(2, (int) $ligne['version'], 'La version doit passer de 1 à 2.');
    }

    public function testUneVersionAttenduePerimeeLeveUneExceptionEtRienNEstEcrit(): void
    {
        $produit = $this->recharger($this->produit(stock: 5, nom: 'Avant'));
        // Un autre processus a modifié le produit depuis l'affichage du formulaire.
        $this->connexion()->executeStatement('UPDATE product SET version = version + 1 WHERE id = ?', [$produit->getId()->toBinary()]);
        $produit->setExpectedVersion(1);
        $produit->setName('Après');

        try {
            $this->updater()->update($produit);
            self::fail('Une version périmée doit lever OptimisticLockException.');
        } catch (OptimisticLockException) {
        }

        $ligne = $this->enBase($produit);
        self::assertSame('Avant', $ligne['name'], 'Rien ne doit être écrit.');
        self::assertSame(2, (int) $ligne['version']);
    }

    public function testUneVenteConcurrenteFaitEchouerLaSoumission(): void
    {
        $produit = $this->recharger($this->produit(stock: 5, nom: 'Avant'));
        // 1. L'administrateur ouvre le formulaire : il lit la version.
        $versionAffichee = $produit->getVersion();
        self::assertSame(1, $versionAffichee);

        // 2. Une vente décrémente le stock en concurrence.
        static::getContainer()->get(ProductRepository::class)->decrementStock($produit->getId(), 2);

        // 3. L'administrateur soumet le formulaire avec la version qu'il avait lue.
        $produit->setExpectedVersion($versionAffichee);
        $produit->setStock(9);

        try {
            $this->updater()->update($produit);
            self::fail('La soumission doit échouer : la version a changé.');
        } catch (OptimisticLockException) {
        }

        $ligne = $this->enBase($produit);
        self::assertSame(3, (int) $ligne['stock'], 'Le stock décrémenté par la vente ne doit pas être écrasé.');
        self::assertSame(2, (int) $ligne['version']);
    }

    public function testUneEditionParFormulaireSansVersionEstRefuseEtRienNEstEcrit(): void
    {
        $produit = $this->produit(stock: 10, nom: 'Nom d\'origine');
        $produit = $this->recharger($produit);
        $produit->setName('Nom forgé');

        try {
            $this->updater()->update($produit);
            self::fail('Une AdminGuardException était attendue.');
        } catch (\App\Exception\AdminGuardException $exception) {
            self::assertStringContainsString('la version de la fiche est absente', $exception->getMessage());
        }

        self::assertSame('Nom d\'origine', $this->enBase($produit)['name'], 'Rien ne doit être écrit sans version.');
    }

    public function testLeBasculementAjaxSansVersionEstEnregistre(): void
    {
        $produit = $this->recharger($this->produit(nom: 'Produit actif'));
        $produit->setIsActive(false);

        $this->updater()->update($produit, false);

        self::assertSame(0, (int) $this->connexion()->fetchOne('SELECT is_active FROM product WHERE id = ?', [$produit->getId()->toBinary()]), 'Le produit doit être désactivé sans version attendue.');
    }
}
