<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\CartService;
use App\Tests\Support\ConnexionTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Parcours de checkout : /commande (connexion obligatoire, formulaire d'adresse, création de la commande). */
final class CommandeTest extends WebTestCase
{
    use ConnexionTrait;
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private const EMAIL = 'jean@exemple.test';
    private const MOT_DE_PASSE = 'secret-123';

    private function produit(int $prix = 123456): Product
    {
        return ProductFactory::createOne([
            'category' => CategoryFactory::createOne(),
            'stock' => 5,
            'priceInCents' => $prix,
        ]);
    }

    private function ajouter(KernelBrowser $client, Product $p, int $quantite = 1): void
    {
        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $p], client: $client);
        if (1 !== $quantite) {
            $bouton->set('quantity', $quantite);
        }
        $bouton->call('add');
        // Le helper des composants Live désactive la capture des exceptions : on la rétablit pour les pages protégées.
        $client->catchExceptions(true);
    }

    private function em(): EntityManagerInterface
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em;
    }

    /** @return list<Order> */
    private function commandes(): array
    {
        return $this->em()->getRepository(Order::class)->findAll();
    }

    /** @param array<string, string> $surcharge */
    private function remplirFormulaire(Crawler $crawler, array $surcharge = []): \Symfony\Component\DomCrawler\Form
    {
        return $crawler->selectButton('Valider la commande')->form($surcharge + [
            'checkout[address][fullName]' => 'Jean Dupont',
            'checkout[address][line1]' => '12 rue des Flûtes',
            'checkout[address][line2]' => 'Bât. B',
            'checkout[address][postalCode]' => '75001',
            'checkout[address][city]' => 'Paris',
            'checkout[address][country]' => 'FR',
        ]);
    }

    private function soumettre(KernelBrowser $client, \Symfony\Component\DomCrawler\Form $form): Crawler
    {
        return $client->submit($form, [], ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
    }

    public function testCommandeAnonymeRedirigeVersLaConnexion(): void
    {
        $client = $this->creerClient();
        $this->ajouter($client, $this->produit());

        $client->request('GET', '/commande');

        self::assertResponseRedirects();
        self::assertStringEndsWith('/connexion', (string) $client->getResponse()->headers->get('Location'));
    }

    public function testApresConnexionRetourALaCommandeAvecLePanierConserve(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => self::EMAIL, 'plainPassword' => self::MOT_DE_PASSE]);
        $produit = $this->produit();
        $this->ajouter($client, $produit, 2);

        $client->request('GET', '/commande');
        self::assertResponseRedirects();
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);

        self::assertResponseRedirects();
        self::assertStringEndsWith('/commande', (string) $client->getResponse()->headers->get('Location'), 'Le target path doit ramener à /commande.');
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.cart-table tbody', $produit->getName(), 'Le panier doit être conservé.');
        self::assertSame([$produit->getId()->toRfc4122() => 2], $client->getRequest()->getSession()->get(CartService::SESSION_KEY));
    }

    public function testPanierVideRedirigeVersLePanier(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => self::EMAIL, 'plainPassword' => self::MOT_DE_PASSE]);
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);

        $client->request('GET', '/commande');

        self::assertResponseRedirects('/panier');
    }

    public function testLePanierAfficheLeLienCommander(): void
    {
        $client = $this->creerClient();
        $this->ajouter($client, $this->produit());

        $crawler = $client->request('GET', '/panier');

        self::assertResponseIsSuccessful();
        $lien = $crawler->filter('a[href="/commande"]');
        self::assertCount(1, $lien, 'Le panier doit proposer un lien vers /commande.');
        self::assertStringContainsString('Commander', $lien->text());
    }

    public function testLePanierVideNAffichePasLeLienCommander(): void
    {
        $client = $this->creerClient();

        $crawler = $client->request('GET', '/panier');

        self::assertCount(0, $crawler->filter('a[href="/commande"]'));
    }

    public function testLeRecapitulatifAfficheLeTotalEtLaLivraisonGratuite(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => self::EMAIL, 'plainPassword' => self::MOT_DE_PASSE]);
        $this->ajouter($client, $this->produit(123456), 2);
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);

        $client->request('GET', '/commande');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('tfoot', 'Livraison gratuite');
        $total = (string) preg_replace('/\s+/u', ' ', $client->getCrawler()->filter('tfoot .price')->text());
        self::assertStringContainsString('2 469,12', $total);
    }

    public function testSoumissionValideCreeLaCommandeEnAttenteDePaiement(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => self::EMAIL, 'plainPassword' => self::MOT_DE_PASSE]);
        $a = $this->produit(123456);
        $b = $this->produit(5000);
        $this->ajouter($client, $a, 2);
        $this->ajouter($client, $b, 1);
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);

        $crawler = $client->request('GET', '/commande');
        $this->soumettre($client, $this->remplirFormulaire($crawler));

        $commandes = $this->commandes();
        self::assertCount(1, $commandes, 'Une seule commande doit être créée.');
        $order = $commandes[0];
        self::assertSame(OrderStatus::PendingPayment, $order->getStatus());
        self::assertSame(2 * 123456 + 5000, $order->getTotalInCents(), 'Total exact en centimes.');
        self::assertSame(self::EMAIL, $order->getCustomer()->getEmail());
        self::assertSame('Paris', $order->getShippingAddress()?->getCity());
        self::assertCount(2, $order->getItems());

        self::assertResponseRedirects('/compte/commandes/'.$order->getId()->toRfc4122());
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', $order->getReference());
        self::assertSelectorTextContains('body', 'En attente de paiement');

        $client->request('GET', '/catalogue');
        self::assertSelectorTextContains('header', 'Panier (0)', 'Le compteur doit retomber à 0.');
        self::assertNull($client->getRequest()->getSession()->get(CartService::SESSION_KEY));
    }

    public function testLeFormulaireEstPreRempliAvecLaDerniereAdresse(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => self::EMAIL, 'plainPassword' => self::MOT_DE_PASSE]);
        $produit = $this->produit();
        $this->ajouter($client, $produit);
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);
        $crawler = $client->request('GET', '/commande');
        $this->soumettre($client, $this->remplirFormulaire($crawler, ['checkout[address][city]' => 'Lyon']));

        $this->ajouter($client, $produit);
        $crawler = $client->request('GET', '/commande');

        self::assertSame('Lyon', $crawler->filter('input[name="checkout[address][city]"]')->attr('value'));
        self::assertSame('Jean Dupont', $crawler->filter('input[name="checkout[address][fullName]"]')->attr('value'));
    }

    public function testSoumissionInvalideRenvoie422SansCreerDeCommande(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => self::EMAIL, 'plainPassword' => self::MOT_DE_PASSE]);
        $this->ajouter($client, $this->produit());
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);

        $crawler = $client->request('GET', '/commande');
        $this->soumettre($client, $this->remplirFormulaire($crawler, ['checkout[address][postalCode]' => '1234']));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Le code postal doit comporter 5 chiffres pour ce pays.');
        self::assertSame([], $this->commandes());
        self::assertNotNull($client->getRequest()->getSession()->get(CartService::SESSION_KEY), 'Le panier doit rester intact.');
    }

    public function testSoumissionSansNomEstRefusee(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => self::EMAIL, 'plainPassword' => self::MOT_DE_PASSE]);
        $this->ajouter($client, $this->produit());
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);

        $crawler = $client->request('GET', '/commande');
        $this->soumettre($client, $this->remplirFormulaire($crawler, ['checkout[address][fullName]' => '']));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Veuillez saisir le nom du destinataire.');
        self::assertSame([], $this->commandes());
    }

    public function testDoubleSoumissionNeCreeQuUneSeuleCommande(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => self::EMAIL, 'plainPassword' => self::MOT_DE_PASSE]);
        $this->ajouter($client, $this->produit());
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);

        $crawler = $client->request('GET', '/commande');
        $form = $this->remplirFormulaire($crawler);
        $this->soumettre($client, $form);
        $this->soumettre($client, $form);

        self::assertCount(1, $this->commandes(), 'Le second envoi (panier déjà vidé) ne doit pas créer de commande.');
        self::assertResponseRedirects('/panier');
    }

    public function testChampTotalInjecteEstIgnore(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => self::EMAIL, 'plainPassword' => self::MOT_DE_PASSE]);
        $this->ajouter($client, $this->produit(5000), 2);
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);

        $crawler = $client->request('GET', '/commande');
        $form = $this->remplirFormulaire($crawler);
        $valeurs = $form->getPhpValues();
        $valeurs['total'] = '1';
        $valeurs['totalInCents'] = '1';
        $client->request('POST', $form->getUri(), $valeurs, [], ['HTTP_SEC_FETCH_SITE' => 'same-origin']);

        $commandes = $this->commandes();
        self::assertCount(1, $commandes);
        self::assertSame(10000, $commandes[0]->getTotalInCents(), 'Le total doit être recalculé côté serveur.');
    }

    public function testChampTotalInjecteDansLeFormulaireEstRefuse(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => self::EMAIL, 'plainPassword' => self::MOT_DE_PASSE]);
        $this->ajouter($client, $this->produit(5000), 2);
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);

        $crawler = $client->request('GET', '/commande');
        $form = $this->remplirFormulaire($crawler);
        $valeurs = $form->getPhpValues();
        $valeurs['checkout']['totalInCents'] = '1';
        $client->request('POST', $form->getUri(), $valeurs, [], ['HTTP_SEC_FETCH_SITE' => 'same-origin']);

        self::assertResponseStatusCodeSame(422, 'Un champ supplémentaire dans le formulaire doit invalider la soumission.');
        self::assertSame([], $this->commandes(), 'Aucune commande ne doit être créée avec un total injecté.');
    }

    public function testPrixModifieEntreAffichageEtValidationRenvoieVersLePanier(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => self::EMAIL, 'plainPassword' => self::MOT_DE_PASSE]);
        $produit = $this->produit(5000);
        $this->ajouter($client, $produit);
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);
        $crawler = $client->request('GET', '/commande');
        $form = $this->remplirFormulaire($crawler);

        // Le noyau est redémarré entre deux requêtes : on relit le produit dans l'EntityManager courant.
        $em = $this->em();
        $enBase = $em->find(Product::class, $produit->getId());
        \assert($enBase instanceof Product);
        $enBase->setPriceInCents(5100);
        $em->flush();
        $this->soumettre($client, $form);

        self::assertResponseRedirects('/panier');
        self::assertSame([], $this->commandes(), 'Le prix a changé : aucune commande ne doit être créée.');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Votre panier a été modifié');
    }

    public function testCaractereInvisibleDansLAdresseRenvoie422SansCommande(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => self::EMAIL, 'plainPassword' => self::MOT_DE_PASSE]);
        $this->ajouter($client, $this->produit());
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);

        $crawler = $client->request('GET', '/commande');
        $this->soumettre($client, $this->remplirFormulaire($crawler, ['checkout[address][line1]' => "12 rue \u{202E}des Flûtes"]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Caractères non autorisés.');
        self::assertSame([], $this->commandes());
    }

    /** Envoie un POST invalide (code postal erroné) : consomme le quota sans créer de commande. */
    private function posterInvalide(KernelBrowser $client): void
    {
        $crawler = $client->request('GET', '/commande');
        $valeurs = $this->remplirFormulaire($crawler, ['checkout[address][postalCode]' => '1'])->getPhpValues();
        $client->request('POST', '/commande', $valeurs, [], ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
    }

    public function testOnzièmePostCommandeRenvoie429EnFrancais(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => self::EMAIL, 'plainPassword' => self::MOT_DE_PASSE]);
        $this->ajouter($client, $this->produit());
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);

        for ($i = 1; $i <= 10; ++$i) {
            $this->posterInvalide($client);
            self::assertResponseStatusCodeSame(422, \sprintf('Le POST n°%d doit être traité.', $i));
        }
        $this->posterInvalide($client);

        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextContains('h1', 'Trop de tentatives de commande');
        self::assertSame([], $this->commandes());
    }

    public function testLesGetNeConsommentPasLeQuota(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => self::EMAIL, 'plainPassword' => self::MOT_DE_PASSE]);
        $this->ajouter($client, $this->produit());
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);

        for ($i = 0; $i < 15; ++$i) {
            $client->request('GET', '/commande');
            self::assertResponseIsSuccessful();
        }
        $this->posterInvalide($client);

        self::assertResponseStatusCodeSame(422, 'Après 15 GET, le premier POST doit encore passer.');
    }

    public function testLeQuotaEstParUtilisateur(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => self::EMAIL, 'plainPassword' => self::MOT_DE_PASSE]);
        UserFactory::createOne(['email' => 'marie@exemple.test', 'plainPassword' => self::MOT_DE_PASSE]);
        $this->ajouter($client, $this->produit());
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);
        for ($i = 0; $i < 11; ++$i) {
            $this->posterInvalide($client);
        }
        self::assertResponseStatusCodeSame(429, 'Le premier utilisateur est bloqué.');

        $this->posterAvecCsrf($client, '/deconnexion', ['_csrf_token' => self::JETON_CSRF]);
        $this->ajouter($client, $this->produit());
        $this->seConnecter($client, 'marie@exemple.test', self::MOT_DE_PASSE);
        $this->posterInvalide($client);

        self::assertResponseStatusCodeSame(422, 'Un autre utilisateur ne doit pas être bloqué.');
    }
}
