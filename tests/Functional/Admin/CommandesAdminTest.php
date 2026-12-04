<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Order;
use App\Tests\Support\AdminTrait;
use App\Tests\Support\ConnexionTrait;
use App\Tests\Support\PaiementTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** CRUD des commandes en lecture seule et transitions de workflow `ship`, `cancel`, `refund`. */
final class CommandesAdminTest extends WebTestCase
{
    use AdminTrait;
    use ConnexionTrait;
    use Factories;
    use PaiementTrait;
    use ResetDatabase;

    /**
     * @param list<string> $transitions
     *
     * @return array{0: KernelBrowser, 1: Order}
     */
    private function scenario(array $transitions, int $stock = 5, string $nom = 'Flûte test'): array
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $produit = $this->produit(prixEnCentimes: 5000, stock: $stock, nom: $nom);
        $order = $this->commande([[$produit, 2]], $transitions);

        return [$client, $order];
    }

    private function id(Order $order): string
    {
        return $order->getId()->toRfc4122();
    }

    /** @return list<string> transitions dont un formulaire est présent sur le détail */
    private function boutonsPresents(KernelBrowser $client, Order $order): array
    {
        $crawler = $client->request('GET', $this->urlAdmin('order', 'detail', $this->id($order)));
        self::assertResponseIsSuccessful();

        $presents = [];
        foreach (['ship', 'cancel', 'refund'] as $transition) {
            if ($crawler->filter(\sprintf('form[action$="/%s"]', $transition))->count() > 0) {
                $presents[] = $transition;
            }
        }

        return $presents;
    }

    // --- Lecture seule

    #[DataProvider('actionsInterdites')]
    public function testLesActionsDeModificationSontRefusees(string $action, string $methode): void
    {
        [$client, $order] = $this->scenario(['checkout', 'pay']);

        $url = 'new' === $action ? $this->urlAdmin('order', 'new') : $this->urlAdmin('order', $action, $this->id($order));
        $client->request($methode, $url);

        self::assertGreaterThanOrEqual(400, $client->getResponse()->getStatusCode(), \sprintf('« %s » doit être refusée sur une commande.', $action));
        self::assertSame('paid', $this->statutEnBase($order), 'Le statut ne doit pas changer.');
    }

    /** @return iterable<string, array{string, string}> */
    public static function actionsInterdites(): iterable
    {
        yield 'new' => ['new', 'GET'];
        yield 'edit' => ['edit', 'GET'];
        yield 'edit en POST' => ['edit', 'POST'];
        yield 'delete en POST' => ['delete', 'POST'];
    }

    // --- Boutons selon le statut

    /** @return iterable<string, array{list<string>, list<string>}> */
    public static function boutonsParStatut(): iterable
    {
        yield 'paid' => [['checkout', 'pay'], ['ship', 'refund']];
        yield 'pending_payment' => [['checkout'], ['cancel']];
        yield 'shipped' => [['checkout', 'pay', 'ship'], ['refund']];
        yield 'cancelled' => [['checkout', 'cancel'], []];
        yield 'refunded' => [['checkout', 'pay', 'refund'], []];
    }

    /**
     * @param list<string> $transitions
     * @param list<string> $attendus
     */
    #[DataProvider('boutonsParStatut')]
    public function testLesBoutonsDependentDuStatut(array $transitions, array $attendus): void
    {
        [$client, $order] = $this->scenario($transitions);

        self::assertSame($attendus, $this->boutonsPresents($client, $order), 'Boutons de transition inattendus pour ce statut.');
    }

    // --- Transitions

    public function testExpedierAvecUnJetonValidePasseLaCommandeEnShipped(): void
    {
        [$client, $order] = $this->scenario(['checkout', 'pay']);
        $jeton = $this->jetonTransition($client, $this->id($order), 'ship');

        $client->request('POST', $this->urlAdmin('order', 'ship', $this->id($order)), ['_token' => $jeton]);

        self::assertResponseRedirects(null, 302);
        self::assertSame('shipped', $this->statutEnBase($order), 'La commande doit être expédiée.');
        $client->followRedirect();
        self::assertStringContainsString('effectuée', $this->messagesFlash($client), 'Un message de succès est attendu.');
    }

    public function testAnnulerUneCommandeEnAttenteDePaiement(): void
    {
        [$client, $order] = $this->scenario(['checkout']);
        $jeton = $this->jetonTransition($client, $this->id($order), 'cancel');

        $client->request('POST', $this->urlAdmin('order', 'cancel', $this->id($order)), ['_token' => $jeton]);

        self::assertSame('cancelled', $this->statutEnBase($order));
    }

    public function testUnPostSansJetonLaisseLeStatutInchange(): void
    {
        [$client, $order] = $this->scenario(['checkout', 'pay']);

        $client->request('POST', $this->urlAdmin('order', 'ship', $this->id($order)));

        self::assertResponseRedirects(null, 302);
        self::assertSame('paid', $this->statutEnBase($order), 'Sans jeton, aucune transition.');
        $client->followRedirect();
        self::assertStringContainsString('Jeton de sécurité invalide', $this->messagesFlash($client));
    }

    public function testUnPostAvecUnJetonFauxLaisseLeStatutInchange(): void
    {
        [$client, $order] = $this->scenario(['checkout', 'pay']);

        $client->request('POST', $this->urlAdmin('order', 'ship', $this->id($order)), ['_token' => 'jeton-bidon']);

        self::assertSame('paid', $this->statutEnBase($order), 'Avec un faux jeton, aucune transition.');
        $client->followRedirect();
        self::assertStringContainsString('Jeton de sécurité invalide', $this->messagesFlash($client));
    }

    public function testUnJetonDUneAutreTransitionEstRefuse(): void
    {
        [$client, $order] = $this->scenario(['checkout', 'pay']);
        $jetonRefund = $this->jetonTransition($client, $this->id($order), 'refund');

        $client->request('POST', $this->urlAdmin('order', 'ship', $this->id($order)), ['_token' => $jetonRefund]);

        self::assertSame('paid', $this->statutEnBase($order), 'Le jeton « refund » ne doit pas valider « ship ».');
    }

    #[DataProvider('transitionsAdmin')]
    public function testUnGetSurUneActionDeTransitionRenvoie405(string $transition): void
    {
        [$client, $order] = $this->scenario(['checkout', 'pay']);

        $client->request('GET', $this->urlAdmin('order', $transition, $this->id($order)));

        self::assertResponseStatusCodeSame(405, 'Les actions de workflow n\'acceptent que POST.');
        self::assertSame('paid', $this->statutEnBase($order));
    }

    /** @return iterable<string, array{string}> */
    public static function transitionsAdmin(): iterable
    {
        yield 'ship' => ['ship'];
        yield 'cancel' => ['cancel'];
        yield 'refund' => ['refund'];
    }

    public function testUneTransitionRefuseeParLeWorkflowLaisseLeStatutInchange(): void
    {
        [$client, $order] = $this->scenario(['checkout', 'cancel']);
        // Jeton de session valide, lu sur une autre commande payée
        $autre = $this->commande([[$this->produit(), 1]], ['checkout', 'pay']);
        $jeton = $this->jetonTransition($client, $this->id($autre), 'ship');

        $client->request('POST', $this->urlAdmin('order', 'ship', $this->id($order)), ['_token' => $jeton]);

        self::assertSame('cancelled', $this->statutEnBase($order), 'Une commande annulée ne peut pas être expédiée.');
    }

    public function testLeRemboursementParLAdminRemetLeStockEnRayon(): void
    {
        [$client, $order] = $this->scenario(['checkout', 'pay'], stock: 5);
        $produit = $order->getItems()[0]->getProduct();
        \assert(null !== $produit);
        $jeton = $this->jetonTransition($client, $this->id($order), 'refund');

        $client->request('POST', $this->urlAdmin('order', 'refund', $this->id($order)), ['_token' => $jeton]);

        self::assertSame('refunded', $this->statutEnBase($order), 'La commande doit être remboursée.');
        self::assertSame(7, $this->stockEnBase($produit), 'Le stock (5) doit être augmenté de la quantité commandée (2).');
    }

    // --- Détail

    public function testLeDetailAfficheLeSnapshotEtLesTotaux(): void
    {
        [$client, $order] = $this->scenario(['checkout', 'pay'], nom: 'Flûte snapshot');

        $client->request('GET', $this->urlAdmin('order', 'detail', $this->id($order)));

        self::assertResponseIsSuccessful();
        $texte = $this->normaliserEspaces($client->getCrawler()->filter('body')->text());
        self::assertStringContainsString('Flûte snapshot', $texte);
        self::assertStringContainsString('50,00', $texte, 'Prix unitaire.');
        self::assertStringContainsString('100,00', $texte, 'Total de ligne et de commande.');
        self::assertStringNotContainsString('produit supprimé', $texte);
    }

    public function testLeDetailResteLisibleApresSuppressionDuProduit(): void
    {
        [$client, $order] = $this->scenario(['checkout', 'pay'], nom: 'Flûte disparue');
        $produit = $order->getItems()[0]->getProduct();
        \assert(null !== $produit);
        $this->connexion()->executeStatement('DELETE FROM product WHERE id = ?', [$produit->getId()->toBinary()]);

        $client->request('GET', $this->urlAdmin('order', 'detail', $this->id($order)));

        self::assertResponseIsSuccessful();
        $texte = $client->getCrawler()->filter('body')->text();
        self::assertStringContainsString('Flûte disparue', $texte, 'Le nom figé doit rester affiché.');
        self::assertStringContainsString('produit supprimé', $texte);
    }

    public function testUnNomDeProduitContenantDuHtmlEstEchappe(): void
    {
        [$client, $order] = $this->scenario(['checkout', 'pay'], nom: '<script>alert(1)</script>');

        $client->request('GET', $this->urlAdmin('order', 'detail', $this->id($order)));

        self::assertResponseIsSuccessful();
        $html = (string) $client->getResponse()->getContent();
        self::assertStringNotContainsString('<script>alert(1)</script>', $html, 'Le nom du snapshot ne doit pas être injecté brut.');
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html, 'Le nom doit être échappé.');
    }

    public function testLIndexListeLesCommandes(): void
    {
        [$client, $order] = $this->scenario(['checkout', 'pay']);

        $client->request('GET', $this->urlAdmin('order'));

        self::assertResponseIsSuccessful();
        self::assertStringContainsString($order->getReference(), $client->getCrawler()->filter('body')->text());
    }
}
