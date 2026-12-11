<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Tests\Support\PaiementTrait;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Commande `app:messenger:purge-failed` : seuls les messages de la file « failed » plus vieux que N jours sont supprimés. */
final class PurgeFailedMessagesCommandTest extends KernelTestCase
{
    use Factories;
    use PaiementTrait;
    use ResetDatabase;

    private function commande(): CommandTester
    {
        return new CommandTester((new Application(self::bootKernel()))->find('app:messenger:purge-failed'));
    }

    private function inserer(string $file, int $jours): void
    {
        $date = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->modify(\sprintf('-%d days', $jours))->format('Y-m-d H:i:s');
        $this->connexion()->executeStatement(
            'INSERT INTO messenger_messages (body, headers, queue_name, created_at, available_at) VALUES (?, ?, ?, ?, ?)',
            ['{}', '{}', $file, $date, $date],
        );
    }

    private function compter(string $file): int
    {
        return (int) $this->connexion()->fetchOne('SELECT COUNT(*) FROM messenger_messages WHERE queue_name = ?', [$file]);
    }

    public function testSupprimeSeulementLesMessagesEnEchecAnciens(): void
    {
        $tester = $this->commande();
        $this->inserer('failed', 45);
        $this->inserer('failed', 31);
        $this->inserer('failed', 5);
        $this->inserer('default', 45);

        $statut = $tester->execute(['--older-than' => '30']);

        self::assertSame(Command::SUCCESS, $statut);
        self::assertSame(1, $this->compter('failed'), 'Seul le message de 5 jours est conservé.');
        self::assertSame(1, $this->compter('default'), 'Les autres files ne sont jamais touchées.');
        self::assertStringContainsString('2 message(s)', $tester->getDisplay());
    }

    public function testLeDelaiParDefautEstDeTrenteJours(): void
    {
        $tester = $this->commande();
        $this->inserer('failed', 40);
        $this->inserer('failed', 10);

        $tester->execute([]);

        self::assertSame(1, $this->compter('failed'));
    }

    public function testDryRunNeSupprimeRien(): void
    {
        $tester = $this->commande();
        $this->inserer('failed', 45);

        $statut = $tester->execute(['--older-than' => '30', '--dry-run' => true]);

        self::assertSame(Command::SUCCESS, $statut);
        self::assertSame(1, $this->compter('failed'));
        self::assertStringContainsString('1 message(s) en échec seraient supprimés', $tester->getDisplay());
    }

    /** @return iterable<string, array{string}> */
    public static function delaisInvalides(): iterable
    {
        yield 'zéro' => ['0'];
        yield 'négatif' => ['-3'];
        yield 'texte' => ['abc'];
        yield 'décimal' => ['1.5'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('delaisInvalides')]
    public function testRefuseUnDelaiInvalide(string $delai): void
    {
        $tester = $this->commande();
        $this->inserer('failed', 45);

        $statut = $tester->execute(['--older-than' => $delai]);

        self::assertSame(Command::FAILURE, $statut);
        self::assertSame(1, $this->compter('failed'));
    }
}
