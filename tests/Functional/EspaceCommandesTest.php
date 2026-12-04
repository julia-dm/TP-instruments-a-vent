<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Support\ConnexionTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Espace client : liste, détail et annulation des commandes. */
final class EspaceCommandesTest extends WebTestCase
{
    use ConnexionTrait;
    use Factories;
    use ResetDatabase;

    private const EMAIL = 'jean@exemple.test';
    private const MOT_DE_PASSE = 'secret-123';

    private function moi(): User
    {
        return UserFactory::createOne(['email' => self::EMAIL, 'plainPassword' => self::MOT_DE_PASSE]);
    }

    /** @param list<string> $transitions */
    private function commande(User $client, array $transitions): Order
    {
        $produit = ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'priceInCents' => 123456, 'stock' => 5, 'name' => 'Flûte test']);

        return OrderFactory::new()->withLines([[$produit, 2]])->withTransitions($transitions)->create(['customer' => $client]);
    }

    private function statutEnBase(Order $order): OrderStatus
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        $relue = $em->find(Order::class, $order->getId());
        \assert($relue instanceof Order);

        return $relue->getStatus();
    }

    private function urlAnnulation(Order $order): string
    {
        return '/compte/commandes/'.$order->getId()->toRfc4122().'/annuler';
    }

    public function testListeAnonymeRedirigeVersLaConnexion(): void
    {
        $client = $this->creerClient();

        $client->request('GET', '/compte/commandes');

        self::assertResponseRedirects('http://localhost/connexion');
    }

    public function testListeNAfficheQueLesCommandesDuClientHorsPanier(): void
    {
        $client = $this->creerClient();
        $moi = $this->moi();
        $autre = UserFactory::createOne();
        $enAttente = $this->commande($moi, ['checkout']);
        $payee = $this->commande($moi, ['checkout', 'pay']);
        $panier = $this->commande($moi, []);
        $etrangere = $this->commande($autre, ['checkout']);
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);

        $client->request('GET', '/compte/commandes');

        self::assertResponseIsSuccessful();
        $contenu = (string) $client->getResponse()->getContent();
        self::assertStringContainsString($enAttente->getReference(), $contenu);
        self::assertStringContainsString($payee->getReference(), $contenu);
        self::assertStringNotContainsString($panier->getReference(), $contenu, 'Une commande « cart » ne doit pas être listée.');
        self::assertStringNotContainsString($etrangere->getReference(), $contenu, 'La commande d\'un autre client ne doit pas être listée.');
        self::assertCount(2, $client->getCrawler()->filter('.cart-table tbody tr'));
    }

    public function testListeVideAfficheUnMessage(): void
    {
        $client = $this->creerClient();
        $this->moi();
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);

        $client->request('GET', '/compte/commandes');

        self::assertSelectorTextContains('body', 'Vous n\'avez pas encore passé de commande');
    }

    public function testDetailAfficheLesLignesLeTotalEtLAdresse(): void
    {
        $client = $this->creerClient();
        $moi = $this->moi();
        $order = $this->commande($moi, ['checkout']);
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);

        $client->request('GET', '/compte/commandes/'.$order->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', $order->getReference());
        self::assertSelectorTextContains('.cart-table tbody', 'Flûte test');
        $total = (string) preg_replace('/\s+/u', ' ', $client->getCrawler()->filter('tfoot .price')->text());
        self::assertStringContainsString('2 469,12', $total, '2 x 1 234,56 EUR.');
        self::assertSelectorTextContains('address', (string) $order->getShippingAddress()?->getCity());
    }

    public function testCommandeDUnAutreClientRenvoie404(): void
    {
        $client = $this->creerClient();
        $this->moi();
        $etrangere = $this->commande(UserFactory::createOne(), ['checkout']);
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);

        $client->request('GET', '/compte/commandes/'.$etrangere->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(404);
    }

    public function testIdentifiantMalFormeRenvoie404(): void
    {
        $client = $this->creerClient();
        $this->moi();
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);

        $client->request('GET', '/compte/commandes/pas-un-uuid');
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', '/compte/commandes/'.Uuid::v4()->toRfc4122());
        self::assertResponseStatusCodeSame(404, 'Un UUID v4 ne respecte pas l\'exigence UUID v7 de la route.');
    }

    public function testCommandeInexistanteRenvoie404(): void
    {
        $client = $this->creerClient();
        $this->moi();
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);

        $client->request('GET', '/compte/commandes/'.Uuid::v7()->toRfc4122());

        self::assertResponseStatusCodeSame(404);
    }

    public function testLeDetailProposeLAnnulationUniquementEnAttenteDePaiement(): void
    {
        $client = $this->creerClient();
        $moi = $this->moi();
        $enAttente = $this->commande($moi, ['checkout']);
        $payee = $this->commande($moi, ['checkout', 'pay']);
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);

        $crawler = $client->request('GET', '/compte/commandes/'.$enAttente->getId()->toRfc4122());
        self::assertCount(1, $crawler->filter('form[action$="/annuler"]'));

        $crawler = $client->request('GET', '/compte/commandes/'.$payee->getId()->toRfc4122());
        self::assertCount(0, $crawler->filter('form[action$="/annuler"]'), 'Pas d\'annulation client sur une commande payée.');
    }

    public function testAnnulationSansJetonCsrfEstRefusee(): void
    {
        $client = $this->creerClient();
        $order = $this->commande($this->moi(), ['checkout']);
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);

        $client->request('POST', $this->urlAnnulation($order), [], [], ['HTTP_SEC_FETCH_SITE' => 'same-origin']);

        // InvalidCsrfTokenException étend AuthenticationException : le pare-feu renvoie vers /connexion (et non 403).
        self::assertResponseRedirects('http://localhost/connexion');
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($order), 'La commande ne doit pas être annulée.');
    }

    public function testAnnulationDepuisUnAutreSiteEstRefusee(): void
    {
        $client = $this->creerClient();
        $order = $this->commande($this->moi(), ['checkout']);
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);

        // Jeton bien formé mais requête provenant d'un autre site : la protection CSRF (même origine) doit refuser.
        $client->request('POST', $this->urlAnnulation($order), ['_token' => self::JETON_CSRF], [], ['HTTP_SEC_FETCH_SITE' => 'cross-site']);

        self::assertResponseRedirects('http://localhost/connexion');
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($order));
    }

    public function testAnnulationAvecJetonEstAcceptee(): void
    {
        $client = $this->creerClient();
        $order = $this->commande($this->moi(), ['checkout']);
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);

        $this->posterAvecCsrf($client, $this->urlAnnulation($order), ['_token' => self::JETON_CSRF]);

        self::assertResponseRedirects('/compte/commandes/'.$order->getId()->toRfc4122());
        self::assertSame(OrderStatus::Cancelled, $this->statutEnBase($order));
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'a été annulée');
        self::assertSelectorTextContains('body', 'Annulée');
    }

    public function testAnnulationRefuseeSurUneCommandePayee(): void
    {
        $client = $this->creerClient();
        $order = $this->commande($this->moi(), ['checkout', 'pay']);
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);

        $this->posterAvecCsrf($client, $this->urlAnnulation($order), ['_token' => self::JETON_CSRF]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(OrderStatus::Paid, $this->statutEnBase($order), 'Une commande payée ne doit pas être annulée.');
    }

    public function testAnnulationRefuseeSurUnPanierNonPasse(): void
    {
        $client = $this->creerClient();
        $order = $this->commande($this->moi(), []);
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);

        $this->posterAvecCsrf($client, $this->urlAnnulation($order), ['_token' => self::JETON_CSRF]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(OrderStatus::Cart, $this->statutEnBase($order));
    }

    public function testAnnulationDeLaCommandeDUnAutreClientRenvoie404(): void
    {
        $client = $this->creerClient();
        $this->moi();
        $etrangere = $this->commande(UserFactory::createOne(), ['checkout']);
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);

        $this->posterAvecCsrf($client, $this->urlAnnulation($etrangere), ['_token' => self::JETON_CSRF]);

        self::assertResponseStatusCodeSame(404);
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($etrangere));
    }

    public function testAnnulationEnGetEstRefusee(): void
    {
        $client = $this->creerClient();
        $order = $this->commande($this->moi(), ['checkout']);
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);

        $client->request('GET', $this->urlAnnulation($order));

        self::assertResponseStatusCodeSame(405);
        self::assertSame(OrderStatus::PendingPayment, $this->statutEnBase($order));
    }
}
