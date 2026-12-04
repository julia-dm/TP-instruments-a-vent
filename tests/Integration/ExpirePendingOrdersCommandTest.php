<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Command\ExpirePendingOrdersCommand;
use App\Entity\Order;
use App\Service\OrderTransitioner;
use App\Tests\Support\PaiementTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Commande `app:orders:expire`, avec une horloge figée à 2026-06-10 12:00. */
final class ExpirePendingOrdersCommandTest extends KernelTestCase
{
    use Factories;
    use PaiementTrait;
    use ResetDatabase;

    private ClockInterface $horlogeInitiale;
    private \DateTimeImmutable $maintenant;

    protected function setUp(): void
    {
        $this->horlogeInitiale = Clock::get();
        $this->maintenant = new \DateTimeImmutable('2026-06-10 12:00:00');
    }

    protected function tearDown(): void
    {
        Clock::set($this->horlogeInitiale);
        parent::tearDown();
    }

    /** @param list<string> $transitions */
    private function commandeDatee(int $heures, array $transitions = ['checkout']): Order
    {
        Clock::set(new MockClock($this->maintenant->modify(\sprintf('-%d hours', $heures))));

        return $this->commande([[$this->produit(stock: 50, nom: 'Flûte '.bin2hex(random_bytes(3))), 1]], $transitions);
    }

    private function testeur(): CommandTester
    {
        $container = static::getContainer();
        $commande = new ExpirePendingOrdersCommand(
            $container->get('doctrine'),
            $container->get(EntityManagerInterface::class),
            $container->get(OrderTransitioner::class),
            new MockClock($this->maintenant),
            $container->get(\Psr\Log\LoggerInterface::class),
        );

        return new CommandTester($commande);
    }

    public function testUneCommandeDe25hEstAnnuleeEtUneDe23hEstConservee(): void
    {
        $vieille = $this->commandeDatee(25);
        $recente = $this->commandeDatee(23);
        $testeur = $this->testeur();

        $code = $testeur->execute([]);

        self::assertSame(Command::SUCCESS, $code);
        self::assertSame('cancelled', $this->statutEnBase($vieille), 'La commande de 25 h doit être annulée.');
        self::assertSame('pending_payment', $this->statutEnBase($recente), 'La commande de 23 h doit rester en attente.');
        self::assertStringContainsString('1 commande(s) annulée(s), 0 ignorée(s), 0 en échec', $testeur->getDisplay());
    }

    public function testLesCommandesPayeesEtAnnuleesNeSontPasTouchees(): void
    {
        $payee = $this->commandeDatee(48, ['checkout', 'pay']);
        $annulee = $this->commandeDatee(48, ['checkout', 'cancel']);
        $panier = $this->commandeDatee(48, []);
        $testeur = $this->testeur();

        $testeur->execute([]);

        self::assertSame('paid', $this->statutEnBase($payee));
        self::assertSame('cancelled', $this->statutEnBase($annulee));
        self::assertSame('cart', $this->statutEnBase($panier));
        self::assertStringContainsString('0 commande(s) annulée(s), 0 ignorée(s), 0 en échec', $testeur->getDisplay());
    }

    public function testOlderThanUnAnnuleMemeUneCommandeDe2h(): void
    {
        $deuxHeures = $this->commandeDatee(2);
        $trenteMinutes = $this->commandeDatee(0);

        $code = $this->testeur()->execute(['--older-than' => '1']);

        self::assertSame(Command::SUCCESS, $code);
        self::assertSame('cancelled', $this->statutEnBase($deuxHeures));
        self::assertSame('pending_payment', $this->statutEnBase($trenteMinutes), 'Une commande toute récente reste en attente.');
    }

    public function testDryRunNeModifieRien(): void
    {
        $vieille = $this->commandeDatee(48);
        $testeur = $this->testeur();

        $code = $testeur->execute(['--dry-run' => true]);

        self::assertSame(Command::SUCCESS, $code);
        self::assertSame('pending_payment', $this->statutEnBase($vieille), '--dry-run ne doit rien annuler.');
        self::assertStringContainsString('1 commande(s) seraient annulées', $testeur->getDisplay());
        self::assertStringContainsString($vieille->getId()->toRfc4122(), $testeur->getDisplay());
    }

    public function testLesCommandesIgnoreesSontComptees(): void
    {
        $premiere = $this->commandeDatee(48);
        $payeeEntreTemps = $this->commandeDatee(30);
        $testeur = $this->testeur();
        $idPayee = $payeeEntreTemps->getId()->toBinary();
        // Pendant l'annulation de la première, la seconde est payée par ailleurs : le verrou relit l'état réel
        // et la transition `cancel` y est alors impossible (OrderTransitionException -> « ignorée »).
        static::getContainer()->get('event_dispatcher')->addListener(
            'workflow.order_process.completed.cancel',
            function () use ($idPayee): void {
                $this->connexion()->executeStatement("UPDATE `order` SET status = 'paid' WHERE id = ?", [$idPayee]);
            },
            100,
        );

        $code = $testeur->execute([]);

        self::assertSame(Command::SUCCESS, $code);
        self::assertSame('cancelled', $this->statutEnBase($premiere));
        self::assertSame('paid', $this->statutEnBase($payeeEntreTemps), 'La commande payée entre-temps ne doit pas être annulée.');
        self::assertStringContainsString('1 commande(s) annulée(s), 1 ignorée(s), 0 en échec', $testeur->getDisplay());
    }

    public function testUneExceptionNonMetierNEmpecchePasLAnnulationDesSuivantes(): void
    {
        $premiere = $this->commandeDatee(48);
        $seconde = $this->commandeDatee(30);
        $testeur = $this->testeur();
        $deja = false;
        static::getContainer()->get('event_dispatcher')->addListener(
            'workflow.order_process.transition.cancel',
            static function () use (&$deja): void {
                if (!$deja) {
                    $deja = true;

                    throw new \RuntimeException('Panne simulée');
                }
            },
            100,
        );

        $code = $testeur->execute([]);

        self::assertSame(Command::FAILURE, $code, 'Un échec doit produire le code FAILURE.');
        self::assertStringContainsString('1 en échec', $testeur->getDisplay());
        self::assertStringContainsString('1 commande(s) annulée(s)', $testeur->getDisplay());
        $statuts = [$this->statutEnBase($premiere), $this->statutEnBase($seconde)];
        sort($statuts);
        self::assertSame(['cancelled', 'pending_payment'], $statuts, 'Une commande est annulée, celle en échec reste en attente.');
    }

    /** @return iterable<string, array{0: string}> */
    public static function valeursInvalides(): iterable
    {
        yield 'zéro' => ['0'];
        yield 'négatif' => ['-3'];
        yield 'texte' => ['abc'];
        yield 'décimal' => ['1.5'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('valeursInvalides')]
    public function testOlderThanInvalideRenvoieFailure(string $valeur): void
    {
        $vieille = $this->commandeDatee(48);
        $testeur = $this->testeur();

        $code = $testeur->execute(['--older-than' => $valeur]);

        self::assertSame(Command::FAILURE, $code);
        self::assertSame('pending_payment', $this->statutEnBase($vieille), 'Rien ne doit être annulé.');
        self::assertStringContainsString('--older-than', $testeur->getDisplay());
    }
}
