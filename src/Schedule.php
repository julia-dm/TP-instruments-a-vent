<?php

declare(strict_types=1);

namespace App;

use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule as SymfonySchedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Tâches récurrentes, consommées par `php bin/console messenger:consume scheduler_default` (service `scheduler`).
 */
#[AsSchedule('default')]
final class Schedule implements ScheduleProviderInterface
{
    public function __construct(
        private readonly CacheInterface $cache,
    ) {
    }

    public function getSchedule(): SymfonySchedule
    {
        return (new SymfonySchedule())
            // Les exécutions manquées pendant un arrêt ne sont rattrapées qu'une fois (dernière échéance).
            ->stateful($this->cache)
            ->processOnlyLastMissedRun(true)
            // Annule les commandes `pending_payment` de plus de 24 h, toutes les heures.
            ->add(RecurringMessage::every('1 hour', new RunCommandMessage('app:orders:expire --older-than=24')))
            // Purge quotidienne (à 03:15) des messages Messenger en échec de plus de 30 jours
            // (périodicité ancrée sur 03:15 : pas besoin du paquet dragonmantank/cron-expression).
            ->add(RecurringMessage::every('1 day', new RunCommandMessage('app:messenger:purge-failed --older-than=30'), from: '03:15'));
    }
}
