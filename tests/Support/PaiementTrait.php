<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use Doctrine\DBAL\Connection;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mailer\EventListener\MessageLoggerListener;
use Symfony\Component\Mime\RawMessage;

/**
 * Aides pour les tests de paiement : lectures directes en base (SQL), indépendantes de l'identity map
 * et de l'état de l'EntityManager (fermé après une transaction annulée), et comptage des e-mails.
 *
 * En test, le mailer est en `null://null` mais l'e-mail passe par Messenger (transport `async` Doctrine) :
 * il est donc écrit dans `messenger_messages`, dans la même transaction que la transition `pay`.
 * Compter cette table vérifie aussi l'annulation de l'e-mail en cas de rollback.
 *
 * À utiliser dans une classe qui fournit `static::getContainer()` (KernelTestCase ou WebTestCase).
 */
trait PaiementTrait
{
    private function connexion(): Connection
    {
        $connexion = static::getContainer()->get('doctrine')->getConnection();
        \assert($connexion instanceof Connection);

        return $connexion;
    }

    private function statutEnBase(Order $order): string
    {
        return (string) $this->connexion()->fetchOne('SELECT status FROM `order` WHERE id = ?', [$order->getId()->toBinary()]);
    }

    private function stockEnBase(Product $produit): int
    {
        return (int) $this->connexion()->fetchOne('SELECT stock FROM product WHERE id = ?', [$produit->getId()->toBinary()]);
    }

    /** Nombre d'e-mails réellement mis en file (table `messenger_messages`, file `default`). */
    private function courrielsEnFile(): int
    {
        return (int) $this->connexion()->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'default'");
    }

    private function produit(int $prixEnCentimes = 5000, int $stock = 5, string $nom = 'Flûte test', bool $actif = true): Product
    {
        return ProductFactory::createOne([
            'category' => CategoryFactory::createOne(),
            'priceInCents' => $prixEnCentimes,
            'stock' => $stock,
            'name' => $nom,
            'isActive' => $actif,
        ]);
    }

    /**
     * Commande persistée, par défaut à l'état `pending_payment`. Les transitions de la factory portent le
     * contexte « fixtures » : on n'y applique jamais `pay` pour tester le subscriber (le contexte l'ignorerait).
     *
     * @param list<array{0: Product, 1: int}> $lignes
     * @param list<string>                    $transitions
     */
    private function commande(array $lignes, array $transitions = ['checkout'], ?User $client = null): Order
    {
        $factory = OrderFactory::new()->withLines($lignes)->withTransitions($transitions);

        return null === $client ? $factory->create() : $factory->create(['customer' => $client]);
    }

    /**
     * Messages (e-mails) capturés par le journal du mailer depuis le démarrage du noyau.
     *
     * @return list<RawMessage>
     */
    private function courrielsCaptures(): array
    {
        /** @var MessageLoggerListener $listener */
        $listener = static::getContainer()->get('mailer.message_logger_listener');

        return array_values(array_map(static fn (MessageEvent $e) => $e->getMessage(), $listener->getEvents()->getEvents()));
    }

    /** Remplace les espaces insécables (dont fines) par une espace simple pour comparer des prix formatés. */
    private function normaliserEspaces(string $texte): string
    {
        return str_replace(["\u{202F}", "\u{00A0}"], ' ', $texte);
    }
}
