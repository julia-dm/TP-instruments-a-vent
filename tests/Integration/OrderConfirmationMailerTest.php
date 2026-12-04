<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Embeddable\ShippingAddress;
use App\Enum\ShippingCountry;
use App\Factory\OrderFactory;
use App\Factory\UserFactory;
use App\Mailer\OrderConfirmationMailer;
use App\Tests\Support\PaiementTrait;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Contenu de l'e-mail de confirmation (rendu réel des gabarits Twig, sans envoi). */
final class OrderConfirmationMailerTest extends KernelTestCase
{
    use Factories;
    use PaiementTrait;
    use ResetDatabase;

    private string $reference = '';

    private function emailPour(string $nomAdresse = 'Jean Dupont'): TemplatedEmail
    {
        $client = UserFactory::createOne(['email' => 'jean@exemple.test']);
        $flute = $this->produit(prixEnCentimes: 123456, stock: 10, nom: 'Flûte Yamaha');
        $anches = $this->produit(prixEnCentimes: 99, stock: 10, nom: 'Anche de hautbois');
        $order = OrderFactory::new()
            ->withLines([[$flute, 2], [$anches, 3]])
            ->withShippingAddress(new ShippingAddress($nomAdresse, '12 rue des Flûtes', null, '75001', 'Paris', ShippingCountry::France))
            ->withTransitions(['checkout'])
            ->create(['customer' => $client]);
        $this->reference = $order->getReference();

        // Le prix de la flûte change après l'achat : l'e-mail doit lire le snapshot.
        $flute->setPriceInCents(1);

        static::getContainer()->get(OrderConfirmationMailer::class)->send($order);

        $courriels = $this->courrielsCaptures();
        self::assertCount(1, $courriels, 'Un seul e-mail doit être produit.');
        self::assertInstanceOf(TemplatedEmail::class, $courriels[0]);

        return $courriels[0];
    }

    public function testDestinataireObjetEtExpediteur(): void
    {
        $email = $this->emailPour();

        self::assertCount(1, $email->getTo());
        self::assertSame('jean@exemple.test', $email->getTo()[0]->getAddress(), 'Le destinataire est l\'e-mail du client.');
        self::assertSame('Confirmation de votre commande '.$this->reference, $email->getSubject(), 'L\'objet contient la référence.');
        self::assertCount(1, $email->getFrom());
        self::assertSame('commandes@souffle-anche.test', $email->getFrom()[0]->getAddress(), 'Expéditeur : MAILER_FROM.');
        self::assertSame('Souffle & Anche', $email->getFrom()[0]->getName());
    }

    public function testLeContenuAfficheLaReferenceLesLignesSnapshotEtLeTotal(): void
    {
        $html = $this->normaliserEspaces((string) $this->emailPour()->getHtmlBody());

        self::assertStringContainsString($this->reference, $html);
        self::assertStringContainsString('Flûte Yamaha', $html);
        self::assertStringContainsString('Anche de hautbois', $html);
        self::assertStringContainsString('1 234,56 €', $html, 'Prix unitaire du snapshot (pas le nouveau prix du produit).');
        self::assertStringContainsString('2 469,12 €', $html, 'Sous-total de la flûte : 2 x 1 234,56.');
        self::assertStringContainsString('2,97 €', $html, 'Sous-total des anches : 3 x 0,99.');
        self::assertStringContainsString('2 472,09 €', $html, 'Total TTC : 2469,12 + 2,97, en centimes.');
    }

    public function testLAdresseEstEchappeeEnHtml(): void
    {
        $html = (string) $this->emailPour('<b>x</b> Dupont')->getHtmlBody();

        self::assertStringContainsString('&lt;b&gt;x&lt;/b&gt; Dupont', $html, 'Le HTML saisi dans l\'adresse doit être échappé.');
        self::assertStringNotContainsString('<b>x</b>', $html, 'Aucune balise injectée ne doit subsister.');
    }

    public function testLaVersionTexteEstPresenteEtComplete(): void
    {
        $texte = $this->normaliserEspaces((string) $this->emailPour()->getTextBody());

        self::assertNotSame('', $texte, 'La version texte doit exister.');
        self::assertStringContainsString($this->reference, $texte);
        self::assertStringContainsString('Flûte Yamaha : 2 x 1 234,56 € = 2 469,12 €', $texte);
        self::assertStringContainsString('Total TTC : 2 472,09 €', $texte);
        self::assertStringContainsString('12 rue des Flûtes', $texte);
        self::assertStringContainsString('75001 Paris', $texte);
        self::assertStringNotContainsString('<table', $texte, 'Le texte ne doit pas contenir le gabarit HTML.');
    }
}
