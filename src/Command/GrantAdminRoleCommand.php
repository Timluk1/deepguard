<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:user:grant-admin',
    description: 'Назначает роль администратора существующему пользователю',
)]
final class GrantAdminRoleCommand extends Command
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED, 'Email пользователя');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = $input->getArgument('email');
        if (!\is_string($email) || '' === trim($email)) {
            $io->error('Укажите email пользователя.');

            return Command::INVALID;
        }

        $user = $this->userRepository->findOneBy(['email' => trim($email)]);
        if (null === $user) {
            $io->error(sprintf('Пользователь с email «%s» не найден.', $email));

            return Command::FAILURE;
        }

        $roles = $user->getRoles();
        if (!\in_array('ROLE_ADMIN', $roles, true)) {
            $roles[] = 'ROLE_ADMIN';
            $user->setRoles($roles);
            $this->entityManager->flush();
        }

        $io->success(sprintf('У пользователя %s есть роль ROLE_ADMIN.', $user->getUserIdentifier()));

        return Command::SUCCESS;
    }
}
