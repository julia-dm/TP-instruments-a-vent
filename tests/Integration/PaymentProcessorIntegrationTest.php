<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Order;
use App\Payment\PaymentOutcome;
use App\Payment\PaymentProcessor;
use App\Story\AppStory;
use App\Tests\Support\PaiementTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Confirmation / abandon de paiement de bout en bout (workflow, verrou, subscriber, stock, e-mail en file),
 * sur une vraie base. Les commandes de départ sont `['checkout']` : le contexte « fixtures » de la factory
 * ferait ignorer le subscriber de `pay`.
 */
final class PaymentProcessorIntegrationTest extends KernelTestCase
{
    use Factories;
    use PaiementTrait;
    use ResetDatabase;

    private function processeur(): PaymentProcessor
    {
        return static::getContainer()->get(PaymentProcessor::class);
    }

    public function testConfirmNominalPayeLaCommandeDecrementeLesStocksEtMetUnEmailEnFile(): void
    {
        $flute = $this->produit(stock: 10, nom: 'Flûte');
        $hautbois = $this->produit(stock: 5, nom: 'Hautbois');
        $order = $this->commande([[$flute, 3], [$hautbois, 2]]);

        $resultat = $this->processeur()->confirm($order, 'fake', 'FAKE-1');

        self::assertSame(PaymentOutcome::Paid, $resultat);
        self::assertSame('paid', $this->statutEnBase($order), 'La commande doit être payée en base.');
        self::assertSame(7, $this->stockEnBase($flute));
        self::assertSame(3, $this->stockEnBase($hautbois));
        self::assertSame(1, $this->courrielsEnFile(), 'Un seul e-mail de confirmation doit être en file.');
    }

    public function testStockInsuffisantLaisseLaCommandeEnAttenteSansRienDecrementerNiEnvoyer(): void
    {
        $flute = $this->produit(stock: 10, nom: 'Flûte');
        $basson = $this->produit(stock: 5, nom: 'Basson');
        $order = $this->commande([[$flute, 3], [$basson, 2]]);
        // Le stock du basson tombe à 1 entre le checkout et le paiement (autre client, SQL direct).
        $this->connexion()->executeStatement('UPDATE product SET stock = 1 WHERE id = ?', [$basson->getId()->toBinary()]);
        $idCommande = $order->getId();

        $resultat = $this->processeur()->confirm($order, 'fake', 'FAKE-1');

        self::assertSame(PaymentOutcome::OutOfStock, $resultat);
        // L'EntityManager est fermé après l'exception : on le réinitialise pour relire l'état réel.
        $doctrine = static::getContainer()->get('doctrine');
        $doctrine->resetManager();
        $relue = $doctrine->getManager()->find(Order::class, $idCommande);
        \assert($relue instanceof Order);
        self::assertSame('pending_payment', $relue->getStatus()->value, 'La commande doit rester en attente de paiement.');
        self::assertSame(10, $this->stockEnBase($flute), 'Le stock de la flûte (1re ligne, suffisante) doit être intact : rollback.');
        self::assertSame(1, $this->stockEnBase($basson));
        self::assertSame(0, $this->courrielsEnFile(), 'Aucun e-mail ne doit être en file.');
    }

    public function testUnProduitSupprimeRefuseLePaiement(): void
    {
        $flute = $this->produit(stock: 10, nom: 'Flûte');
        $order = $this->commande([[$flute, 1]]);
        $this->connexion()->executeStatement('DELETE FROM product WHERE id = ?', [$flute->getId()->toBinary()]);

        // Après la suppression SQL, l'objet en mémoire est relu sous verrou par applyLocked : produit null.
        $resultat = $this->processeur()->confirm($order, 'fake', 'FAKE-1');

        self::assertSame(PaymentOutcome::OutOfStock, $resultat, 'Un produit supprimé doit refuser le paiement.');
        self::assertSame('pending_payment', $this->statutEnBase($order));
        self::assertSame(0, $this->courrielsEnFile());
    }

    public function testDoubleConfirmationDecrementeUneSeuleFoisEtEnvoieUnSeulEmail(): void
    {
        $flute = $this->produit(stock: 10, nom: 'Flûte');
        $order = $this->commande([[$flute, 3]]);

        $premier = $this->processeur()->confirm($order, 'fake', 'FAKE-1');
        $second = $this->processeur()->confirm($order, 'fake', 'FAKE-2');

        self::assertSame(PaymentOutcome::Paid, $premier);
        self::assertSame(PaymentOutcome::AlreadyPaid, $second, 'La seconde confirmation doit être reconnue comme déjà payée.');
        self::assertSame(7, $this->stockEnBase($flute), 'Le stock ne doit être décrémenté qu\'une fois.');
        self::assertSame(1, $this->courrielsEnFile(), 'Un seul e-mail doit avoir été mis en file.');
    }

    public function testUneCommandeAnnuleeEntreTempsEstRefuseeSansStockNiEmail(): void
    {
        $flute = $this->produit(stock: 10, nom: 'Flûte');
        $order = $this->commande([[$flute, 3]]);
        // Un autre processus annule la commande ; l'objet en mémoire est encore pending_payment.
        $this->connexion()->executeStatement("UPDATE `order` SET status = 'cancelled' WHERE id = ?", [$order->getId()->toBinary()]);

        $resultat = $this->processeur()->confirm($order, 'fake', 'FAKE-1');

        self::assertSame(PaymentOutcome::NotPayable, $resultat);
        self::assertSame('cancelled', $this->statutEnBase($order), 'Le statut en base ne doit pas être écrasé.');
        self::assertSame(10, $this->stockEnBase($flute));
        self::assertSame(0, $this->courrielsEnFile());
    }

    public function testAbandonAnnuleUneCommandeEnAttenteSansToucherAuStock(): void
    {
        $flute = $this->produit(stock: 10, nom: 'Flûte');
        $order = $this->commande([[$flute, 3]]);

        $resultat = $this->processeur()->abandon($order);

        self::assertSame(PaymentOutcome::Cancelled, $resultat);
        self::assertSame('cancelled', $this->statutEnBase($order));
        self::assertSame(10, $this->stockEnBase($flute));
        self::assertSame(0, $this->courrielsEnFile());
    }

    public function testAbandonEstRefuseSurUneCommandeDejaPayeeEnBase(): void
    {
        $flute = $this->produit(stock: 10, nom: 'Flûte');
        $order = $this->commande([[$flute, 3]]);
        $this->connexion()->executeStatement("UPDATE `order` SET status = 'paid' WHERE id = ?", [$order->getId()->toBinary()]);

        $resultat = $this->processeur()->abandon($order);

        self::assertSame(PaymentOutcome::NotPayable, $resultat);
        self::assertSame('paid', $this->statutEnBase($order), 'Une commande payée ne doit pas être annulée par un abandon.');
    }

    public function testUnProduitDesactiveMaisEnStockEstPaye(): void
    {
        $flute = $this->produit(stock: 10, nom: 'Flûte', actif: false);
        $order = $this->commande([[$flute, 3]]);

        $resultat = $this->processeur()->confirm($order, 'fake', 'FAKE-1');

        self::assertSame(PaymentOutcome::Paid, $resultat, 'Un produit désactivé reste payable si le stock suffit.');
        self::assertSame(7, $this->stockEnBase($flute));
        self::assertSame(1, $this->courrielsEnFile());
    }

    public function testLesCommandesDeFixturesPayeesNeTouchentNiAuStockNiAuxEmails(): void
    {
        $flute = $this->produit(stock: 10, nom: 'Flûte');

        $order = $this->commande([[$flute, 3]], ['checkout', 'pay']);

        self::assertSame('paid', $this->statutEnBase($order));
        self::assertSame(10, $this->stockEnBase($flute), 'Les fixtures ne doivent pas décrémenter le stock de démo.');
        self::assertSame(0, $this->courrielsEnFile(), 'Les fixtures ne doivent envoyer aucun e-mail.');
    }

    public function testLaStoryDeDemoNEnvoieAucunEmail(): void
    {
        AppStory::load();

        self::assertSame(0, $this->courrielsEnFile(), 'Le chargement de la story ne doit mettre aucun e-mail en file.');
    }
}
