<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\EventSubscriber\AppSecretGuardSubscriber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelInterface;

/** Garde-fou APP_SECRET : bloquant en prod uniquement, vérifié à l'exécution. */
final class AppSecretGuardSubscriberTest extends TestCase
{
    private const BON_SECRET = '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef'; // gitleaks:allow (valeur factice de test, 64 caractères hexadécimaux)

    /** @return iterable<string, array{string, string}> */
    public static function secretsRefuses(): iterable
    {
        yield 'vide' => ['', 'vide'];
        yield 'trop court' => ['court', 'trop court'];
        yield '31 caractères' => [str_repeat('a', 31), 'trop court'];
        yield 'ancienne valeur du dépôt' => ['dev-secret-non-sensible-a-surcharger-en-prod', 'développement connue'];
        yield 'valeur de .env.dev' => ['9de9ea8dd08875dbf47e0e20e0abce0f', 'développement connue'];
    }

    #[DataProvider('secretsRefuses')]
    public function testUnSecretInacceptableEstRefuseEnProd(string $secret, string $extraitDuMessage): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage($extraitDuMessage);

        (new AppSecretGuardSubscriber('prod', $secret))->verifier();
    }

    public function testUnBonSecretEstAccepteEnProd(): void
    {
        (new AppSecretGuardSubscriber('prod', self::BON_SECRET))->verifier();

        $this->addToAssertionCount(1);
    }

    #[DataProvider('secretsRefuses')]
    public function testLesAutresEnvironnementsNeSontJamaisBloques(string $secret, string $_extrait): void
    {
        foreach (['dev', 'test'] as $environnement) {
            (new AppSecretGuardSubscriber($environnement, $secret))->verifier();
        }

        $this->addToAssertionCount(1);
    }

    public function testUneRequetePrincipaleEstBloqueeEnProd(): void
    {
        $event = new RequestEvent($this->createStub(KernelInterface::class), new Request(), HttpKernelInterface::MAIN_REQUEST);

        $this->expectException(\LogicException::class);
        (new AppSecretGuardSubscriber('prod', ''))->onRequest($event);
    }

    public function testUneSousRequeteNEstPasReverifiee(): void
    {
        $event = new RequestEvent($this->createStub(KernelInterface::class), new Request(), HttpKernelInterface::SUB_REQUEST);

        (new AppSecretGuardSubscriber('prod', ''))->onRequest($event);

        $this->addToAssertionCount(1);
    }

    public function testUneCommandeMetierEstBloqueeEnProd(): void
    {
        $this->expectException(\LogicException::class);
        (new AppSecretGuardSubscriber('prod', ''))->onCommand($this->evenementCommande('app:orders:expire'));
    }

    #[DataProvider('commandesDeBuild')]
    public function testLesCommandesDeBuildSontExemptees(string $nom): void
    {
        // Au build de l'image, `cache:warmup` tourne sans secret réel.
        (new AppSecretGuardSubscriber('prod', ''))->onCommand($this->evenementCommande($nom));

        $this->addToAssertionCount(1);
    }

    /** @return iterable<string, array{string}> */
    public static function commandesDeBuild(): iterable
    {
        foreach (['cache:warmup', 'cache:clear', 'assets:install', 'importmap:install', 'lint:container', 'debug:router'] as $nom) {
            yield $nom => [$nom];
        }
    }

    private function evenementCommande(string $nom): ConsoleCommandEvent
    {
        return new ConsoleCommandEvent(new Command($nom), new ArrayInput([]), new NullOutput());
    }
}
