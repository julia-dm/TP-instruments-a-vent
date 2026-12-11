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

/** Garde-fou PAYMENT_FAKE_ALLOWED et bandeau « Paiement simulé » (boutique de démonstration). */
final class BandeauPaiementSimuleTest extends WebTestCase
{
    use ConnexionTrait;
    use Factories;
    use PaiementTrait;
    use ResetDatabase;

    private function remplacerLaFausseBanque(bool $autorisee): void
    {
        static::getContainer()->set(FakePaymentGateway::class, new FakePaymentGateway(static::getContainer()->get(UrlGeneratorInterface::class), 'fake', $autorisee));
    }

    public function testLeBandeauEtLePiedDePageSontAffichesQuandLaFausseBanqueEstActive(): void
    {
        $client = $this->creerClient();
        $client->disableReboot();
        $this->remplacerLaFausseBanque(true);

        $client->request('GET', '/');

        self::assertSelectorTextContains('.demo-banner', 'Paiement simulé — boutique de démonstration');
        self::assertSelectorTextContains('.footer-demo', 'Paiement simulé');
    }

    public function testLeBandeauDisparaitSiLaFausseBanqueEstInterdite(): void
    {
        $client = $this->creerClient();
        $client->disableReboot();
        $this->remplacerLaFausseBanque(false);

        $client->request('GET', '/');

        self::assertSelectorNotExists('.demo-banner');
        self::assertSelectorNotExists('.footer-demo');
    }

    public function testLaPageDeFauxPaiementAfficheLeBandeau(): void
    {
        $client = $this->creerClient();
        $moi = UserFactory::createOne(['email' => 'jean@exemple.test', 'plainPassword' => 'secret-123']);
        $order = $this->commande([[$this->produit(), 1]], ['checkout'], $moi);
        $this->seConnecter($client, 'jean@exemple.test', 'secret-123');

        $client->request('GET', '/paiement-factice/'.$order->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.fake-gateway-banner', 'Paiement simulé — boutique de démonstration');
    }

    public function testSansAutorisationLesPagesDeFauxPaiementRenvoient404EtLePaiementEstIndisponible(): void
    {
        $client = $this->creerClient();
        $client->disableReboot();
        $this->remplacerLaFausseBanque(false);
        $moi = UserFactory::createOne(['email' => 'jean@exemple.test', 'plainPassword' => 'secret-123']);
        $order = $this->commande([[$this->produit(), 1]], ['checkout'], $moi);
        $this->seConnecter($client, 'jean@exemple.test', 'secret-123');
        $id = $order->getId()->toRfc4122();

        $client->request('GET', '/paiement-factice/'.$id);
        self::assertResponseStatusCodeSame(404);
        foreach (['succes', 'echec', 'abandon'] as $action) {
            $this->posterAvecCsrf($client, '/paiement-factice/'.$id.'/'.$action, ['_token' => self::JETON_CSRF]);
            self::assertResponseStatusCodeSame(404, $action);
        }

        // Le démarrage du paiement, lui, passe par la passerelle (qui refuse) : retour au détail, aucune transition.
        $this->posterAvecCsrf($client, '/compte/commandes/'.$id.'/payer', ['_token' => self::JETON_CSRF]);
        self::assertResponseRedirects('/compte/commandes/'.$id);
        self::assertSame('pending_payment', $this->statutEnBase($order));
    }
}
