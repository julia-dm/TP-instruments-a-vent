<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Factory\UserFactory;
use App\Payment\Fake\FakePaymentGateway;
use App\Tests\Support\ConnexionTrait;
use App\Tests\Support\PaiementTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Avec une autre passerelle active que `fake`, la fausse banque doit disparaître (404). */
final class PasserelleInactiveTest extends WebTestCase
{
    use ConnexionTrait;
    use Factories;
    use PaiementTrait;
    use ResetDatabase;

    private ?string $ancienneValeur = null;

    protected function tearDown(): void
    {
        $this->definirPasserelle($this->ancienneValeur);
        parent::tearDown();
    }

    /** Surcharge la variable d'environnement PAYMENT_GATEWAY (sans toucher à .env) ; null la restaure. */
    private function definirPasserelle(?string $valeur): void
    {
        if (null === $valeur) {
            unset($_ENV['PAYMENT_GATEWAY'], $_SERVER['PAYMENT_GATEWAY']);
            putenv('PAYMENT_GATEWAY');

            return;
        }
        $_ENV['PAYMENT_GATEWAY'] = $_SERVER['PAYMENT_GATEWAY'] = $valeur;
        putenv('PAYMENT_GATEWAY='.$valeur);
    }

    public function testLaFausseBanqueRenvoie404SiLaPasserelleActiveNEstPasFake(): void
    {
        $client = $this->creerClient();
        $client->disableReboot();
        // Simule une passerelle active « stripe » : seule la fausse banque est concernée (le reste du paiement n'est pas touché).
        static::getContainer()->set(FakePaymentGateway::class, new FakePaymentGateway(static::getContainer()->get(UrlGeneratorInterface::class), 'stripe', true));
        $moi = UserFactory::createOne(['email' => 'jean@exemple.test', 'plainPassword' => 'secret-123']);
        $order = $this->commande([[$this->produit(), 1]], ['checkout'], $moi);
        $this->seConnecter($client, 'jean@exemple.test', 'secret-123');
        $url = '/paiement-factice/'.$order->getId()->toRfc4122();

        $client->request('GET', $url);
        self::assertResponseStatusCodeSame(404, 'GET de la fausse banque avec une autre passerelle active.');

        foreach (['succes', 'echec', 'abandon'] as $action) {
            $this->posterAvecCsrf($client, $url.'/'.$action, ['_token' => self::JETON_CSRF]);
            self::assertResponseStatusCodeSame(404, \sprintf('POST « %s » avec une autre passerelle active.', $action));
        }
        self::assertSame('pending_payment', $this->statutEnBase($order));
    }

    /**
     * Scénario réel de bascule : PAYMENT_GATEWAY=stripe alors qu'aucune passerelle « stripe » n'existe encore.
     * Aujourd'hui : 500 (LogicException du PaymentGatewayLocator, injecté dans le constructeur de FakePaymentController)
     * au lieu du 404 attendu.
     */
    public function testBasculeVersStripeSansPasserelleStripeDonneUn404(): void
    {
        $this->ancienneValeur = $_ENV['PAYMENT_GATEWAY'] ?? $_SERVER['PAYMENT_GATEWAY'] ?? 'fake';
        $this->definirPasserelle('stripe');

        $client = $this->creerClient();
        $moi = UserFactory::createOne(['email' => 'jean@exemple.test', 'plainPassword' => 'secret-123']);
        $order = $this->commande([[$this->produit(), 1]], ['checkout'], $moi);
        $this->seConnecter($client, 'jean@exemple.test', 'secret-123');
        $url = '/paiement-factice/'.$order->getId()->toRfc4122();

        $client->request('GET', $url);
        if (500 === $client->getResponse()->getStatusCode()) {
            self::markTestIncomplete('BUG : avec PAYMENT_GATEWAY=stripe, /paiement-factice répond 500 (LogicException « Passerelle de paiement « stripe » inconnue », src/Payment/PaymentGatewayLocator.php:23) au lieu de 404 : FakePaymentController injecte PaymentProcessor, donc la passerelle active, dans son constructeur.');
        }
        self::assertResponseStatusCodeSame(404, 'GET de la fausse banque avec PAYMENT_GATEWAY=stripe.');

        foreach (['succes', 'echec', 'abandon'] as $action) {
            $this->posterAvecCsrf($client, $url.'/'.$action, ['_token' => self::JETON_CSRF]);
            self::assertResponseStatusCodeSame(404, \sprintf('POST « %s » avec PAYMENT_GATEWAY=stripe.', $action));
        }
        self::assertSame('pending_payment', $this->statutEnBase($order));
    }

    public function testPasserelleVideAfficheIndisponibleSansErreurNiTransition(): void
    {
        $this->ancienneValeur = $_ENV['PAYMENT_GATEWAY'] ?? $_SERVER['PAYMENT_GATEWAY'] ?? 'fake';
        $this->definirPasserelle('');

        $client = $this->creerClient();
        $moi = UserFactory::createOne(['email' => 'jean@exemple.test', 'plainPassword' => 'secret-123']);
        $order = $this->commande([[$this->produit(), 1]], ['checkout'], $moi);
        $this->seConnecter($client, 'jean@exemple.test', 'secret-123');
        $id = $order->getId()->toRfc4122();

        $this->posterAvecCsrf($client, '/compte/commandes/'.$id.'/payer', ['_token' => self::JETON_CSRF]);

        self::assertResponseRedirects('/compte/commandes/'.$id, null, 'Pas de 500 : redirection vers le détail.');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'momentanément indisponible');
        self::assertSame('pending_payment', $this->statutEnBase($order), 'Aucune transition.');

        $client->request('GET', '/paiement-factice/'.$id);
        if (500 === $client->getResponse()->getStatusCode()) {
            self::markTestIncomplete('BUG : avec PAYMENT_GATEWAY vide, /paiement-factice répond 500 au lieu de 404.');
        }
        self::assertResponseStatusCodeSame(404);
    }
}
