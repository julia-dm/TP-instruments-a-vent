<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Category;
use App\Factory\CategoryFactory;
use App\Tests\Support\AdminTrait;
use App\Tests\Support\ConnexionTrait;
use App\Tests\Support\PaiementTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** CRUD des produits : upload d'image, prix en centimes, verrou optimiste, suppression. */
final class ProduitsAdminTest extends WebTestCase
{
    use AdminTrait;
    use ConnexionTrait;
    use Factories;
    use PaiementTrait;
    use ResetDatabase;

    private string $dossierUploads;

    /** @var list<string> fichiers présents avant le test (les fixtures de démo y déposent les leurs) */
    private array $fichiersAvant = [];

    private string $dossierTemporaire;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dossierUploads = \dirname(__DIR__, 3).'/public/uploads/products';
        if (!is_dir($this->dossierUploads)) {
            mkdir($this->dossierUploads, 0775, true);
        }
        $this->fichiersAvant = array_values(array_diff(scandir($this->dossierUploads) ?: [], ['.', '..']));
        $this->dossierTemporaire = sys_get_temp_dir().'/tests-admin-'.bin2hex(random_bytes(4));
        mkdir($this->dossierTemporaire, 0775, true);
    }

    protected function tearDown(): void
    {
        // Supprime uniquement les fichiers créés par le test
        foreach (array_diff(scandir($this->dossierUploads) ?: [], ['.', '..'], $this->fichiersAvant) as $fichier) {
            @unlink($this->dossierUploads.'/'.$fichier);
        }
        foreach (glob($this->dossierTemporaire.'/*') ?: [] as $fichier) {
            @unlink($fichier);
        }
        @rmdir($this->dossierTemporaire);
        parent::tearDown();
    }

    /** @return list<string> fichiers ajoutés dans public/uploads/products pendant le test */
    private function fichiersCrees(): array
    {
        return array_values(array_diff(scandir($this->dossierUploads) ?: [], ['.', '..'], $this->fichiersAvant));
    }

    private function creerJpeg(): string
    {
        $chemin = $this->dossierTemporaire.'/flute.jpg';
        $image = imagecreatetruecolor(40, 40);
        imagejpeg($image, $chemin);
        self::assertFileExists($chemin);

        return $chemin;
    }

    private function creerFichier(string $nom, string $contenu): string
    {
        $chemin = $this->dossierTemporaire.'/'.$nom;
        file_put_contents($chemin, $contenu);

        return $chemin;
    }

    /** @return array<int|string, mixed> */
    private function ligneProduit(string $id): array
    {
        return (array) $this->connexion()->fetchAssociative(
            'SELECT name, stock, price_in_cents, image_filename, version FROM product WHERE id = ?',
            [hex2bin(str_replace('-', '', $id))],
        );
    }

    private function nombreDeProduits(): int
    {
        return (int) $this->connexion()->fetchOne('SELECT COUNT(*) FROM product');
    }

    /** @return array<string, mixed> valeurs valides du formulaire produit */
    private function valeursProduit(Category $categorie, string $nom = 'Clarinette admin'): array
    {
        return [
            'Product[name]' => $nom,
            'Product[category]' => (string) $categorie->getId(),
            'Product[description]' => 'Une description.',
            'Product[priceInCents]' => '19,99',
            'Product[stock]' => '3',
        ];
    }

    // --- Création et upload

    public function testCreerUnProduitAvecUneImageJpegStockeLePrixEnCentimesEtLeFichier(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $categorie = CategoryFactory::createOne();

        $crawler = $client->request('GET', $this->urlAdmin('product', 'new'));
        self::assertResponseIsSuccessful();
        $this->soumettre($client, $crawler, 'Créer', $this->valeursProduit($categorie), ['Product[imageFile][file]' => $this->creerJpeg()]);

        self::assertResponseRedirects();
        $ligne = $this->connexion()->fetchAssociative('SELECT name, price_in_cents, stock, image_filename FROM product');
        self::assertIsArray($ligne, 'Le produit doit être créé.');
        self::assertSame('Clarinette admin', $ligne['name']);
        self::assertSame(1999, (int) $ligne['price_in_cents'], 'Le prix 19,99 doit être stocké en 1999 centimes.');
        self::assertSame(3, (int) $ligne['stock']);
        self::assertNotEmpty($ligne['image_filename'], 'Le nom du fichier doit être enregistré.');
        self::assertFileExists($this->dossierUploads.'/'.$ligne['image_filename'], 'Le fichier doit être présent dans public/uploads/products.');
        self::assertContains($ligne['image_filename'], $this->fichiersCrees());
    }

    public function testUnFichierSvgEstRefuse(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $categorie = CategoryFactory::createOne();
        $svg = $this->creerFichier('logo.svg', '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        $crawler = $client->request('GET', $this->urlAdmin('product', 'new'));
        $this->soumettre($client, $crawler, 'Créer', $this->valeursProduit($categorie), ['Product[imageFile][file]' => $svg]);

        self::assertSame(0, $this->nombreDeProduits(), 'Un SVG ne doit pas créer de produit.');
        self::assertSame([], $this->fichiersCrees(), 'Aucun fichier ne doit être déposé.');
        self::assertResponseStatusCodeSame(422);
    }

    public function testUnFichierQuiNEstPasUneImageEstRefuse(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $categorie = CategoryFactory::createOne();
        $faux = $this->creerFichier('faux.jpg', '<?php echo "pas une image";');

        $crawler = $client->request('GET', $this->urlAdmin('product', 'new'));
        $this->soumettre($client, $crawler, 'Créer', $this->valeursProduit($categorie), ['Product[imageFile][file]' => $faux]);

        self::assertSame(0, $this->nombreDeProduits(), 'Un fichier non image ne doit pas créer de produit.');
        self::assertSame([], $this->fichiersCrees(), 'Aucun fichier ne doit être déposé.');
        self::assertResponseStatusCodeSame(422);
    }

    // --- Verrou optimiste

    public function testUnConflitDeVersionEmpecheLEcritureDuStockEtDuNom(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $produit = $this->produit(stock: 10, nom: 'Nom d\'origine');
        $id = $produit->getId()->toRfc4122();

        $crawler = $client->request('GET', $this->urlAdmin('product', 'edit', $id));
        self::assertResponseIsSuccessful();
        // Une vente passe entre l'affichage du formulaire et son envoi
        static::getContainer()->get('App\Repository\ProductRepository')->decrementStock($produit->getId(), 1);

        $this->soumettre($client, $crawler, 'Sauvegarder', ['Product[name]' => 'Nom modifié', 'Product[stock]' => '50']);

        $ligne = $this->ligneProduit($id);
        self::assertSame(9, (int) $ligne['stock'], 'Le stock décrémenté par la vente doit être conservé.');
        self::assertSame('Nom d\'origine', $ligne['name'], 'Le nom ne doit pas être écrit en cas de conflit.');
        $client->followRedirect();
        self::assertStringContainsString('modifié entre-temps', $this->messagesFlash($client), 'Un message de conflit est attendu.');
    }

    public function testUneEditionSansConflitEstEnregistree(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $produit = $this->produit(stock: 10, nom: 'Nom d\'origine');
        $id = $produit->getId()->toRfc4122();

        $crawler = $client->request('GET', $this->urlAdmin('product', 'edit', $id));
        $this->soumettre($client, $crawler, 'Sauvegarder', ['Product[name]' => 'Nom modifié', 'Product[priceInCents]' => '12,50']);

        $ligne = $this->ligneProduit($id);
        self::assertSame('Nom modifié', $ligne['name']);
        self::assertSame(1250, (int) $ligne['price_in_cents'], 'Le prix 12,50 doit être stocké en 1250 centimes.');
    }

    // --- Version absente ou invalide (verrou optimiste), plafonds et dimensions d'image

    /** @return array<string, mixed> champs du formulaire d'édition tels que le navigateur les enverrait */
    private function champsEdition(\Symfony\Bundle\FrameworkBundle\KernelBrowser $client, string $id): array
    {
        $crawler = $client->request('GET', $this->urlAdmin('product', 'edit', $id));
        self::assertResponseIsSuccessful();

        return $crawler->selectButton('Sauvegarder')->form()->getPhpValues();
    }

    public function testUnPostDEditionSansExpectedVersionNEcritRien(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $produit = $this->produit(stock: 10, nom: 'Nom d\'origine');
        $id = $produit->getId()->toRfc4122();

        $champs = $this->champsEdition($client, $id);
        unset($champs['Product']['expectedVersion']);
        $champs['Product']['name'] = 'Nom forgé';
        $this->posterFormulaire($client, $this->urlAdmin('product', 'edit', $id), $champs);

        $ligne = $this->ligneProduit($id);
        self::assertSame('Nom d\'origine', $ligne['name'], 'Sans version, rien ne doit être écrit.');
        self::assertSame(10, (int) $ligne['stock']);
    }

    public function testUneExpectedVersionNonNumeriqueEstRefusee(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $produit = $this->produit(stock: 10, nom: 'Nom d\'origine');
        $id = $produit->getId()->toRfc4122();

        $champs = $this->champsEdition($client, $id);
        $champs['Product']['expectedVersion'] = 'abc';
        $champs['Product']['name'] = 'Nom forgé';
        $this->posterFormulaire($client, $this->urlAdmin('product', 'edit', $id), $champs);

        self::assertSame('Nom d\'origine', $this->ligneProduit($id)['name'], 'Une version non numérique doit être refusée.');
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('La version de la fiche est invalide', $this->messagesFlash($client));
    }

    public function testUnPatchDuFormulaireCompletSansExpectedVersionNEcraseAucunStock(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $produit = $this->produit(stock: 10, nom: 'Nom d\'origine');
        $id = $produit->getId()->toRfc4122();

        $champs = $this->champsEdition($client, $id);
        // Une vente passe entre l'affichage et l'envoi
        static::getContainer()->get('App\Repository\ProductRepository')->decrementStock($produit->getId(), 1);
        unset($champs['Product']['expectedVersion']);
        $champs['Product']['name'] = 'Nom forgé';
        $champs['Product']['stock'] = '50';
        $client->request('PATCH', $this->urlAdmin('product', 'edit', $id), $champs, [], [
            'HTTP_SEC_FETCH_SITE' => 'same-origin',
            'HTTP_ORIGIN' => 'http://localhost',
        ]);

        $ligne = $this->ligneProduit($id);
        self::assertSame(9, (int) $ligne['stock'], 'Le stock décrémenté entre-temps ne doit pas être écrasé.');
        self::assertSame('Nom d\'origine', $ligne['name'], 'Le nom ne doit pas être écrit sans version.');
    }

    public function testUnFormulaireProduitPosteDepuisUneAutreOrigineSansJetonValideEstRejete(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $categorie = CategoryFactory::createOne();

        $crawler = $client->request('GET', $this->urlAdmin('product', 'new'));
        $champs = $crawler->selectButton('Créer')->form($this->valeursProduit($categorie, 'Produit pirate'))->getPhpValues();
        $champs['Product']['_token'] = 'jeton-devine-par-un-site-tiers';
        $client->request('POST', $this->urlAdmin('product', 'new'), $champs, [], ['HTTP_ORIGIN' => 'http://site-pirate.example']);

        self::assertSame(0, $this->nombreDeProduits(), 'Une requête d\'une autre origine sans jeton valide ne doit rien créer.');
    }

    public function testUnPrixAuDessusDUnMillionDEurosEstRefuseAvecUn422(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $categorie = CategoryFactory::createOne();

        $crawler = $client->request('GET', $this->urlAdmin('product', 'new'));
        $this->soumettre($client, $crawler, 'Créer', ['Product[priceInCents]' => '1000000,01'] + $this->valeursProduit($categorie));

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Le prix ne peut pas dépasser 1 000 000 €', $this->messagesFlash($client));
        self::assertSame(0, $this->nombreDeProduits(), 'Aucun produit ne doit être créé.');
    }

    public function testUnStockAuDessusDeCentMilleEstRefuseAvecUn422(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $categorie = CategoryFactory::createOne();

        $crawler = $client->request('GET', $this->urlAdmin('product', 'new'));
        $this->soumettre($client, $crawler, 'Créer', ['Product[stock]' => '100001'] + $this->valeursProduit($categorie));

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Le stock ne peut pas dépasser 100 000 unités', $this->messagesFlash($client));
        self::assertSame(0, $this->nombreDeProduits(), 'Aucun produit ne doit être créé.');
    }

    public function testUneImageDe6001PixelsDeLargeEstRefusee(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $categorie = CategoryFactory::createOne();
        $chemin = $this->dossierTemporaire.'/large.png';
        $image = imagecreatetruecolor(6001, 1);
        imagepng($image, $chemin);
        self::assertLessThan(100_000, filesize($chemin), 'L\'image doit rester légère en octets.');

        $crawler = $client->request('GET', $this->urlAdmin('product', 'new'));
        $this->soumettre($client, $crawler, 'Créer', $this->valeursProduit($categorie), ['Product[imageFile][file]' => $chemin]);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('L\'image est trop large', html_entity_decode($this->messagesFlash($client)));
        self::assertSame(0, $this->nombreDeProduits(), 'Aucun produit ne doit être créé.');
        self::assertSame([], $this->fichiersCrees(), 'Aucun fichier ne doit être déposé.');
    }

    // --- Suppression

    public function testLeBoutonSupprimerEstAbsentPourUnProduitDansUneCommandeEnAttente(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $produit = $this->produit(nom: 'Produit verrouillé');
        $this->commande([[$produit, 1]], ['checkout']);
        $libre = $this->produit(nom: 'Produit libre');

        $client->request('GET', $this->urlAdmin('product', 'detail', $produit->getId()->toRfc4122()));
        self::assertSelectorNotExists('a.action-delete', 'Pas de bouton Supprimer (commande en attente).');

        $client->request('GET', $this->urlAdmin('product', 'detail', $libre->getId()->toRfc4122()));
        self::assertSelectorExists('a.action-delete', 'Le produit libre peut être supprimé.');
    }

    public function testUnPostDeSuppressionForgeNeSupprimePasUnProduitEnCommandeEnAttente(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $verrouille = $this->produit(nom: 'Produit verrouillé');
        $this->commande([[$verrouille, 1]], ['checkout']);

        // Jeton valide lu sur l'index (il dépend du formulaire, pas du produit)
        $jeton = $this->jetonSuppression($client);
        $this->posterFormulaire($client, $this->urlAdmin('product', 'delete', $verrouille->getId()->toRfc4122()), ['token' => $jeton]);

        self::assertNotSame([], $this->ligneProduit($verrouille->getId()->toRfc4122()), 'Le produit doit exister toujours.');
        self::assertSame('Produit verrouillé', $this->ligneProduit($verrouille->getId()->toRfc4122())['name']);
        self::assertSame(1, $this->nombreDeProduits(), 'Aucun produit ne doit avoir été supprimé.');
        $client->followRedirect();
        self::assertStringContainsString('Suppression impossible', $this->messagesFlash($client));
    }

    public function testUnPostDeSuppressionSansJetonValideEstRefuse(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $produit = $this->produit(nom: 'Produit libre');

        $this->posterFormulaire($client, $this->urlAdmin('product', 'delete', $produit->getId()->toRfc4122()), ['token' => 'jeton-bidon']);

        self::assertSame(1, $this->nombreDeProduits(), 'Un jeton faux ne doit rien supprimer.');
    }

    public function testUnProduitSeulementDansDesCommandesPayeesOuAnnuleesPeutEtreSupprime(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $produit = $this->produit(prixEnCentimes: 5000, nom: 'Flûte historique');
        $payee = $this->commande([[$produit, 2]], ['checkout', 'pay']);
        $annulee = $this->commande([[$produit, 1]], ['checkout', 'cancel']);

        $jeton = $this->jetonSuppression($client);
        $this->posterFormulaire($client, $this->urlAdmin('product', 'delete', $produit->getId()->toRfc4122()), ['token' => $jeton]);

        self::assertSame(0, $this->nombreDeProduits(), 'Le produit doit être supprimé.');
        $lignes = $this->connexion()->fetchAllAssociative('SELECT product_id, product_name, unit_price_in_cents, quantity FROM order_item ORDER BY quantity DESC');
        self::assertCount(2, $lignes, 'Les lignes de commande doivent subsister.');
        foreach ($lignes as $ligne) {
            self::assertNull($ligne['product_id'], 'product_id doit passer à NULL.');
            self::assertSame('Flûte historique', $ligne['product_name'], 'Le snapshot doit rester intact.');
            self::assertSame(5000, (int) $ligne['unit_price_in_cents']);
        }
        self::assertSame('paid', $this->statutEnBase($payee));
        self::assertSame('cancelled', $this->statutEnBase($annulee));
    }
}
