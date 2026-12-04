<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Factory\UserFactory;
use App\Tests\Support\ConnexionTrait;
use App\Tests\Support\PaiementTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Parcours de paiement factice : bouton « Payer », fausse passerelle (succès, échec, abandon) et protections. */
final class PaiementFactifTest extends WebTestCase
{
    use ConnexionTrait;
    use Factories;
    use PaiementTrait;
    use ResetDatabase;

    private const EMAIL = 'jean@exemple.test';
    private const MOT_DE_PASSE = 'secret-123';

    private function moi(): User
    {
        return UserFactory::createOne(['email' => self::EMAIL, 'plainPassword' => self::MOT_DE_PASSE]);
    }

    private function urlCommande(Order $order): string
    {
        return '/compte/commandes/'.$order->getId()->toRfc4122();
    }

    private function urlPasserelle(Order $order, string $action = ''): string
    {
        return '/paiement-factice/'.$order->getId()->toRfc4122().('' === $action ? '' : '/'.$action);
    }

    /**
     * Client connecté (créé avant les factories) et commande en attente de paiement de 2 x 50,00 EUR.
     *
     * @param list<string> $transitions
     *
     * @return array{0: KernelBrowser, 1: Order, 2: Product}
     */
    private function scenario(array $transitions = ['checkout'], int $stock = 5): array
    {
        $client = $this->creerClient();
        $moi = $this->moi();
        $produit = $this->produit(prixEnCentimes: 5000, stock: $stock, nom: 'Flûte test');
        $order = $this->commande([[$produit, 2]], $transitions, $moi);
        $this->seConnecter($client, self::EMAIL, self::MOT_DE_PASSE);

        return [$client, $order, $produit];
    }

    private function poster(KernelBrowser $client, string $url): void
    {
        $this->posterAvecCsrf($client, $url, ['_token' => self::JETON_CSRF]);
    }

    private function boutonPayer(KernelBrowser $client): int
    {
        return $client->getCrawler()->filter('form[action$="/payer"] button')->count();
    }

    // --- Bouton « Payer »

    public function testLeBoutonPayerEstVisibleSeulementEnAttenteDePaiement(): void
    {
        [$client, $enAttente] = $this->scenario();
        $payee = $this->commande([[$this->produit(), 1]], ['checkout', 'pay'], $enAttente->getCustomer());
        $annulee = $this->commande([[$this->produit(), 1]], ['checkout', 'cancel'], $enAttente->getCustomer());
        $panier = $this->commande([[$this->produit(), 1]], [], $enAttente->getCustomer());

        $client->request('GET', $this->urlCommande($enAttente));
        self::assertSame(1, $this->boutonPayer($client), 'Commande pending_payment : un bouton Payer.');
        self::assertSelectorTextContains('form[action$="/payer"] button', '100,00');

        foreach ([$payee, $annulee, $panier] as $autre) {
            $client->request('GET', $this->urlCommande($autre));
            self::assertSame(0, $this->boutonPayer($client), \sprintf('Commande « %s » : pas de bouton Payer.', $autre->getStatus()->value));
        }
    }

    public function testPayerRedirigeVersLaFausseBanque(): void
    {
        [$client, $order] = $this->scenario();

        $this->poster($client, $this->urlCommande($order).'/payer');

        self::assertResponseRedirects($this->urlPasserelle($order));
    }

    public function testPayerUneCommandeDejaPayeeRenvoieAuDetailAvecUnMessage(): void
    {
        [$client, $order] = $this->scenario(['checkout', 'pay']);

        $this->poster($client, $this->urlCommande($order).'/payer');

        self::assertResponseRedirects($this->urlCommande($order));
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-warning', 'ne peut pas être payée');
    }

    public function testPayerAvecUnStockDevenuInsuffisantEstRefuseAvantLaBanque(): void
    {
        [$client, $order, $produit] = $this->scenario();
        $this->connexion()->executeStatement('UPDATE product SET stock = 1 WHERE id = ?', [$produit->getId()->toBinary()]);

        $this->poster($client, $this->urlCommande($order).'/payer');

        self::assertResponseRedirects($this->urlCommande($order), null, 'On ne doit pas envoyer le client payer un produit indisponible.');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'Flûte test');
    }

    public function testPayerUneCommandeDUnAutreClientRenvoie404(): void
    {
        [$client] = $this->scenario();
        $etrangere = $this->commande([[$this->produit(), 1]], ['checkout'], UserFactory::createOne());

        $this->poster($client, $this->urlCommande($etrangere).'/payer');

        self::assertResponseStatusCodeSame(404);
    }

    // --- Fausse passerelle

    public function testLaPasserelleAfficheLaMentionDeDemonstrationLeMontantEtTroisBoutonsSansChampCarte(): void
    {
        [$client, $order] = $this->scenario();

        $client->request('GET', $this->urlPasserelle($order));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.fake-gateway-banner', 'démonstration');
        self::assertSelectorTextContains('.fake-gateway-banner', 'aucun paiement réel');
        self::assertSelectorTextContains('.fake-gateway', $order->getReference());
        self::assertStringContainsString('100,00 €', $this->normaliserEspaces($client->getCrawler()->filter('.fake-gateway')->text()), 'Montant 2 x 50,00 EUR.');
        $boutons = $client->getCrawler()->filter('.fake-gateway-actions button');
        self::assertCount(3, $boutons, 'Trois boutons : succès, échec, abandon.');
        self::assertStringContainsString('succès', $boutons->eq(0)->text());
        self::assertStringContainsString('échec', $boutons->eq(1)->text());
        self::assertStringContainsString('abandon', $boutons->eq(2)->text());
        self::assertCount(0, $client->getCrawler()->filter('.fake-gateway input:not([type=hidden])'), 'Aucun champ de saisie (carte bancaire).');
    }

    public function testLaPasserelleAvertitSiLeStockEstInsuffisant(): void
    {
        [$client, $order, $produit] = $this->scenario();
        $this->connexion()->executeStatement('UPDATE product SET stock = 0 WHERE id = ?', [$produit->getId()->toBinary()]);

        $client->request('GET', $this->urlPasserelle($order));

        self::assertSelectorTextContains('.fake-gateway .flash-warning', 'Flûte test');
    }

    public function testLaPasserelleDUneCommandeNonPayableRedirigeAvecUnMessage(): void
    {
        [$client, $order] = $this->scenario(['checkout', 'pay']);

        $client->request('GET', $this->urlPasserelle($order));

        self::assertResponseRedirects($this->urlCommande($order));
    }

    public function testSuccesPayeLaCommandeDecrementeLeStockEtMetUnEmailEnFile(): void
    {
        [$client, $order, $produit] = $this->scenario();

        $this->poster($client, $this->urlPasserelle($order, 'succes'));

        self::assertResponseRedirects($this->urlCommande($order));
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Paiement accepté');
        self::assertSelectorTextContains('body', 'Payée');
        self::assertSame('paid', $this->statutEnBase($order));
        self::assertSame(3, $this->stockEnBase($produit), 'Stock 5 - 2 = 3.');
        self::assertSame(1, $this->courrielsEnFile());
        self::assertSame(0, $this->boutonPayer($client), 'Plus de bouton Payer une fois payée.');
    }

    public function testEchecLaisseLaCommandeEnAttenteAvecUnMessageEtLeBoutonPayer(): void
    {
        [$client, $order, $produit] = $this->scenario();

        $this->poster($client, $this->urlPasserelle($order, 'echec'));

        self::assertResponseRedirects($this->urlCommande($order));
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'fonds insuffisants');
        self::assertSame(1, $this->boutonPayer($client), 'Le client peut réessayer.');
        self::assertSame('pending_payment', $this->statutEnBase($order));
        self::assertSame(5, $this->stockEnBase($produit));
        self::assertSame(0, $this->courrielsEnFile());
    }

    public function testAbandonAnnuleLaCommande(): void
    {
        [$client, $order, $produit] = $this->scenario();

        $this->poster($client, $this->urlPasserelle($order, 'abandon'));

        self::assertResponseRedirects($this->urlCommande($order));
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-info', 'annulée');
        self::assertSame('cancelled', $this->statutEnBase($order));
        self::assertSame(5, $this->stockEnBase($produit));
        self::assertSame(0, $this->courrielsEnFile());
    }

    public function testSuccesRepeteNeDecrementeNiNEnvoieUnSecondEmail(): void
    {
        [$client, $order, $produit] = $this->scenario();

        $this->poster($client, $this->urlPasserelle($order, 'succes'));
        $this->poster($client, $this->urlPasserelle($order, 'succes'));

        self::assertResponseRedirects($this->urlCommande($order));
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-warning', 'ne peut pas être payée');
        self::assertSame(3, $this->stockEnBase($produit), 'Stock décrémenté une seule fois.');
        self::assertSame(1, $this->courrielsEnFile(), 'Un seul e-mail.');
    }

    public function testSuccesSurUneCommandeDejaPayeeNEnvoieAucunEmail(): void
    {
        [$client, $order, $produit] = $this->scenario(['checkout', 'pay']);

        $this->poster($client, $this->urlPasserelle($order, 'succes'));

        self::assertResponseRedirects($this->urlCommande($order));
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-warning', 'ne peut pas être payée');
        self::assertSame(5, $this->stockEnBase($produit));
        self::assertSame(0, $this->courrielsEnFile());
    }

    public function testStockEpuiseEntreLeCheckoutEtLePaiementAfficheUneErreurSansRienModifier(): void
    {
        [$client, $order, $produit] = $this->scenario();
        // Le client a ouvert la fausse banque, puis le stock est vidé par un autre achat.
        $client->request('GET', $this->urlPasserelle($order));
        $this->connexion()->executeStatement('UPDATE product SET stock = 1 WHERE id = ?', [$produit->getId()->toBinary()]);

        $this->poster($client, $this->urlPasserelle($order, 'succes'));

        self::assertResponseRedirects($this->urlCommande($order));
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'Paiement impossible');
        self::assertSame('pending_payment', $this->statutEnBase($order));
        self::assertSame(1, $this->stockEnBase($produit), 'Stock intact.');
        self::assertSame(0, $this->courrielsEnFile());
        self::assertSame(1, $this->boutonPayer($client));
    }

    public function testAbandonSurUneCommandeDejaPayeeEstRefuse(): void
    {
        [$client, $order] = $this->scenario(['checkout', 'pay']);

        $this->poster($client, $this->urlPasserelle($order, 'abandon'));

        self::assertSame('paid', $this->statutEnBase($order));
    }

    // --- Accès et protections

    public function testLaCommandeDUnAutreClientRenvoie404SurToutesLesRoutes(): void
    {
        [$client] = $this->scenario();
        $etrangere = $this->commande([[$this->produit(), 1]], ['checkout'], UserFactory::createOne());

        $client->request('GET', $this->urlPasserelle($etrangere));
        self::assertResponseStatusCodeSame(404);

        foreach (['succes', 'echec', 'abandon'] as $action) {
            $this->poster($client, $this->urlPasserelle($etrangere, $action));
            self::assertResponseStatusCodeSame(404, \sprintf('POST « %s » sur la commande d\'un autre client.', $action));
        }
        self::assertSame('pending_payment', $this->statutEnBase($etrangere));
        self::assertSame(0, $this->courrielsEnFile());
    }

    public function testUnAnonymeEstRedirigeVersLaConnexion(): void
    {
        $client = $this->creerClient();
        $order = $this->commande([[$this->produit(), 1]], ['checkout'], UserFactory::createOne());

        $client->request('GET', $this->urlPasserelle($order));
        self::assertResponseRedirects('http://localhost/connexion');

        $this->poster($client, $this->urlPasserelle($order, 'succes'));
        self::assertResponseRedirects('http://localhost/connexion');
        self::assertSame('pending_payment', $this->statutEnBase($order));
    }

    public function testSansJetonCsrfOuDepuisUnAutreSiteLeAppelEstRefuseSansEffet(): void
    {
        [$client, $order, $produit] = $this->scenario();

        foreach (['succes', 'echec', 'abandon'] as $action) {
            // Même origine mais jeton absent.
            $client->request('POST', $this->urlPasserelle($order, $action), [], [], ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
            self::assertResponseRedirects('http://localhost/connexion', null, \sprintf('« %s » sans jeton.', $action));

            // Jeton bien formé mais requête cross-site.
            $client->request('POST', $this->urlPasserelle($order, $action), ['_token' => self::JETON_CSRF], [], ['HTTP_SEC_FETCH_SITE' => 'cross-site']);
            self::assertResponseRedirects('http://localhost/connexion', null, \sprintf('« %s » cross-site.', $action));
        }

        $client->request('POST', $this->urlCommande($order).'/payer', [], [], ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
        self::assertResponseRedirects('http://localhost/connexion');

        self::assertSame('pending_payment', $this->statutEnBase($order));
        self::assertSame(5, $this->stockEnBase($produit));
        self::assertSame(0, $this->courrielsEnFile());
    }

    public function testLesRoutesDeActionRefusentLeGet(): void
    {
        [$client, $order] = $this->scenario();

        foreach (['succes', 'echec', 'abandon'] as $action) {
            $client->request('GET', $this->urlPasserelle($order, $action));
            self::assertResponseStatusCodeSame(405, \sprintf('GET « %s » ne doit pas être permis.', $action));
        }
    }

    public function testUnIdentifiantQuiNEstPasUnUuidV7RenvoieUne404SurToutesLesRoutes(): void
    {
        [$client] = $this->scenario();

        foreach (['', '/succes', '/echec', '/abandon'] as $suffixe) {
            foreach (['pas-un-uuid', '0b1f2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d'] as $mauvais) {
                $url = '/paiement-factice/'.$mauvais.$suffixe;
                '' === $suffixe
                    ? $client->request('GET', $url)
                    : $this->poster($client, $url);
                self::assertResponseStatusCodeSame(404, \sprintf('« %s » doit renvoyer 404.', $url));
            }
        }
    }

    public function testEchecSurUneCommandeDejaPayeeNeChangeRienEtAvertit(): void
    {
        [$client, $order, $produit] = $this->scenario(['checkout', 'pay']);

        $this->poster($client, $this->urlPasserelle($order, 'echec'));

        self::assertResponseRedirects($this->urlCommande($order));
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-warning', 'ne peut pas être payée');
        self::assertSame('paid', $this->statutEnBase($order));
        self::assertSame(5, $this->stockEnBase($produit));
    }

    public function testSuccesSurUneCommandeAnnuleeAvertitSansStockNiEmail(): void
    {
        [$client, $order, $produit] = $this->scenario(['checkout', 'cancel']);

        $this->poster($client, $this->urlPasserelle($order, 'succes'));

        self::assertResponseRedirects($this->urlCommande($order));
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-warning', 'ne peut pas être payée');
        self::assertSame('cancelled', $this->statutEnBase($order));
        self::assertSame(5, $this->stockEnBase($produit));
        self::assertSame(0, $this->courrielsEnFile());
    }
}
