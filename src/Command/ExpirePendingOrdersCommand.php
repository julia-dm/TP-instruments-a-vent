<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Order;
use App\Exception\OrderTransitionException;
use App\Repository\OrderRepository;
use App\Service\OrderTransitioner;
use App\Workflow\OrderTransitionContext;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:orders:expire', 'Annule les commandes en attente de paiement depuis trop longtemps')]
final class ExpirePendingOrdersCommand extends Command
{
    public function __construct(
        private readonly ManagerRegistry $registry,
        private readonly EntityManagerInterface $em,
        private readonly OrderTransitioner $transitioner,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('older-than', null, InputOption::VALUE_REQUIRED, 'Ancienneté minimale en heures (entier ≥ 1)', '24')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Liste les commandes concernées sans les annuler');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $hours = filter_var($input->getOption('older-than'), \FILTER_VALIDATE_INT);
        if (false === $hours || $hours < 1) {
            $io->error('L\'option --older-than doit être un nombre entier d\'heures supérieur ou égal à 1.');

            return Command::FAILURE;
        }

        $threshold = $this->clock->now()->modify(\sprintf('-%d hours', $hours));
        /** @var OrderRepository $orders */
        $orders = $this->registry->getRepository(Order::class);
        $ids = $orders->findExpiredPendingPaymentIds($threshold);

        if ($input->getOption('dry-run')) {
            $io->writeln(\sprintf('%d commande(s) seraient annulées (en attente depuis plus de %d h).', \count($ids), $hours));
            foreach ($ids as $id) {
                $io->writeln(' - '.$id->toRfc4122());
            }

            return Command::SUCCESS;
        }

        $cancelled = 0;
        $skipped = 0;
        $failed = 0;
        foreach ($ids as $id) {
            try {
                $order = $this->em->find(Order::class, $id);
                if (!$order instanceof Order) {
                    ++$skipped;
                    continue;
                }

                $this->transitioner->applyLocked($order, 'cancel', [
                    OrderTransitionContext::SOURCE => OrderTransitionContext::SOURCE_EXPIRATION,
                ]);
                ++$cancelled;
            } catch (OrderTransitionException) {
                ++$skipped;
                // wrapInTransaction() a fermé l'EntityManager : on repart d'un neuf.
                $this->registry->resetManager();
            } catch (\Throwable $exception) {
                // Délai de verrou, interblocage… : on journalise et on poursuit le lot
                ++$failed;
                $this->logger->error('Échec de l\'expiration de la commande {order_id}.', [
                    'order_id' => $id->toRfc4122(),
                    'exception' => $exception,
                ]);
                $this->registry->resetManager();
            }
            $this->em->clear();
        }

        $message = \sprintf('%d commande(s) annulée(s), %d ignorée(s), %d en échec.', $cancelled, $skipped, $failed);
        if ($failed > 0) {
            $io->warning($message);

            return Command::FAILURE;
        }
        $io->success($message);

        return Command::SUCCESS;
    }
}
