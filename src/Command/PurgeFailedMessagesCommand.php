<?php

declare(strict_types=1);

namespace App\Command;

use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Purge les messages Messenger en échec (file « failed », table messenger_messages) plus anciens que N jours.
 * Ces messages contiennent des e-mails (donc des données personnelles) : on ne les garde pas indéfiniment.
 */
#[AsCommand('app:messenger:purge-failed', 'Supprime les messages Messenger en échec plus anciens que N jours')]
final class PurgeFailedMessagesCommand extends Command
{
    /** Nom de la file « failed » (config/packages/messenger.yaml : queue_name=failed). */
    public const FAILED_QUEUE = 'failed';

    public function __construct(
        private readonly Connection $connection,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('older-than', null, InputOption::VALUE_REQUIRED, 'Ancienneté minimale en jours (entier ≥ 1)', '30')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Compte les messages concernés sans les supprimer');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $days = filter_var($input->getOption('older-than'), \FILTER_VALIDATE_INT);
        if (false === $days || $days < 1) {
            $io->error('L\'option --older-than doit être un nombre entier de jours supérieur ou égal à 1.');

            return Command::FAILURE;
        }

        // Le transport Doctrine horodate en UTC.
        $threshold = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->modify(\sprintf('-%d days', $days))->format('Y-m-d H:i:s');
        $params = ['queue' => self::FAILED_QUEUE, 'threshold' => $threshold];

        if ($input->getOption('dry-run')) {
            $count = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM messenger_messages WHERE queue_name = :queue AND created_at < :threshold', $params);
            $io->writeln(\sprintf('%d message(s) en échec seraient supprimés (plus de %d jour(s)).', $count, $days));

            return Command::SUCCESS;
        }

        $deleted = (int) $this->connection->executeStatement('DELETE FROM messenger_messages WHERE queue_name = :queue AND created_at < :threshold', $params);
        $io->success(\sprintf('%d message(s) en échec supprimé(s) (plus de %d jour(s)).', $deleted, $days));

        return Command::SUCCESS;
    }
}
