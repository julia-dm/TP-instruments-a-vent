<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Garde-fou de production : refuse de servir une requête ou d'exécuter une commande si APP_SECRET est vide,
 * trop court ou égal à une valeur publique connue (dépôt, .env.dev, .env.test).
 *
 * La vérification a lieu à l'EXÉCUTION et non à la compilation du conteneur : `cache:warmup` lancé au build
 * de l'image (sans secret réel) n'est donc pas bloqué. Les commandes de construction listées dans
 * {@see self::COMMANDES_EXEMPTEES} (cache, assets, asset-map, importmap, lint, debug) sont exemptées pour la même raison.
 */
final class AppSecretGuardSubscriber
{
    public const LONGUEUR_MINIMALE = 32;

    /** Secrets publics, donc inutilisables en production. */
    public const SECRETS_CONNUS = [
        'dev-secret-non-sensible-a-surcharger-en-prod',
        '9de9ea8dd08875dbf47e0e20e0abce0f',
        '$ecretf0rt3st',
        'ThisTokenIsNotSoSecretChangeIt',
    ];

    /** Préfixes de commandes de build/outillage, qui ne servent aucune donnée. */
    private const COMMANDES_EXEMPTEES = ['cache:', 'assets:', 'asset-map:', 'importmap:', 'lint:', 'debug:', 'about', 'list', 'help', '_complete', 'completion'];

    public function __construct(
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
        #[Autowire('%env(APP_SECRET)%')]
        private readonly string $secret,
    ) {
    }

    #[AsEventListener(event: KernelEvents::REQUEST, priority: 4096)]
    public function onRequest(RequestEvent $event): void
    {
        if ($event->isMainRequest()) {
            $this->verifier();
        }
    }

    #[AsEventListener(event: ConsoleEvents::COMMAND, priority: 4096)]
    public function onCommand(ConsoleCommandEvent $event): void
    {
        $name = (string) $event->getCommand()?->getName();
        foreach (self::COMMANDES_EXEMPTEES as $prefix) {
            if (str_starts_with($name, $prefix)) {
                return;
            }
        }

        $this->verifier();
    }

    /** @throws \LogicException si l'environnement est `prod` et que le secret est inacceptable */
    public function verifier(): void
    {
        if ('prod' !== $this->environment) {
            return;
        }

        if ('' === $this->secret) {
            throw new \LogicException('APP_SECRET est vide en production : définissez-le dans l\'environnement réel (au moins 32 caractères, ex. `openssl rand -hex 32`).');
        }
        if (\strlen($this->secret) < self::LONGUEUR_MINIMALE) {
            throw new \LogicException(\sprintf('APP_SECRET est trop court en production (%d caractères, minimum %d).', \strlen($this->secret), self::LONGUEUR_MINIMALE));
        }
        if (\in_array($this->secret, self::SECRETS_CONNUS, true)) {
            throw new \LogicException('APP_SECRET est une valeur de développement connue : générez un secret propre à l\'environnement (`openssl rand -hex 32`).');
        }
    }
}
