<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Crée un compte (client ou administrateur), notamment le premier administrateur d'une préproduction.
 * Le mot de passe n'est JAMAIS un argument (il fuiterait dans l'historique du shell et la liste des processus) :
 * variable d'environnement APP_USER_PASSWORD ou question cachée interactive.
 */
#[AsCommand('app:user:create', 'Crée un utilisateur (mot de passe par APP_USER_PASSWORD ou question cachée)')]
final class CreateUserCommand extends Command
{
    public const MIN_PASSWORD_LENGTH = 8;
    public const MAX_PASSWORD_LENGTH = 4096;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserRepository $users,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly ValidatorInterface $validator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Adresse e-mail du compte')
            ->addOption('admin', null, InputOption::VALUE_NONE, 'Donne le rôle ROLE_ADMIN');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $email = mb_strtolower(trim((string) $input->getArgument('email')));
        $violations = $this->validator->validate($email, [new Assert\NotBlank(), new Assert\Email(), new Assert\Length(max: 180)]);
        if (\count($violations) > 0) {
            $io->error('Adresse e-mail invalide.');

            return Command::FAILURE;
        }
        if (null !== $this->users->findOneBy(['email' => $email])) {
            $io->error('Un compte existe déjà avec cette adresse e-mail.');

            return Command::FAILURE;
        }

        $password = $this->readPassword($input, $output, $io);
        if (null === $password) {
            $io->error('Mot de passe absent : définissez APP_USER_PASSWORD ou lancez la commande en mode interactif.');

            return Command::FAILURE;
        }
        if (\strlen($password) < self::MIN_PASSWORD_LENGTH || \strlen($password) > self::MAX_PASSWORD_LENGTH) {
            $io->error(\sprintf('Le mot de passe doit contenir entre %d et %d caractères.', self::MIN_PASSWORD_LENGTH, self::MAX_PASSWORD_LENGTH));

            return Command::FAILURE;
        }

        $user = new User();
        $user->setEmail($email);
        $user->setPassword($this->hasher->hashPassword($user, $password));
        if ($input->getOption('admin')) {
            $user->setRoles(['ROLE_ADMIN']);
        }

        $this->em->persist($user);
        $this->em->flush();

        $io->success(\sprintf('Compte %s créé (identifiant %s).', $input->getOption('admin') ? 'administrateur' : 'client', $user->getId()->toRfc4122()));

        return Command::SUCCESS;
    }

    private function readPassword(InputInterface $input, OutputInterface $output, SymfonyStyle $io): ?string
    {
        $fromEnv = $_SERVER['APP_USER_PASSWORD'] ?? $_ENV['APP_USER_PASSWORD'] ?? getenv('APP_USER_PASSWORD');
        if (\is_string($fromEnv) && '' !== $fromEnv) {
            return $fromEnv;
        }
        if (!$input->isInteractive()) {
            return null;
        }

        $question = new Question('Mot de passe (saisie masquée) : ');
        $question->setHidden(true)->setHiddenFallback(false);
        $first = $io->askQuestion($question);

        $confirmation = new Question('Confirmez le mot de passe : ');
        $confirmation->setHidden(true)->setHiddenFallback(false);
        $second = $io->askQuestion($confirmation);

        if (!\is_string($first) || $first !== $second) {
            $output->writeln('<error>Les deux saisies diffèrent.</error>');

            return null;
        }

        return $first;
    }
}
