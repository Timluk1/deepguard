<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\UserRepository;
use App\Security\PasswordPolicy;
use App\Service\UserManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[AsCommand(
    name: 'app:user:change-password',
    description: 'Меняет пароль пользователя (ввод скрыт, с подтверждением)',
)]
final class ChangeUserPasswordCommand extends Command
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly UserManager $userManager,
        private readonly ValidatorInterface $validator,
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

            return Command::FAILURE;
        }

        $user = $this->userRepository->findOneBy(['email' => trim($email)]);
        if (null === $user) {
            $io->error(sprintf('Пользователь с email «%s» не найден.', $email));

            return Command::FAILURE;
        }

        $password = $io->askHidden('Новый пароль');
        if (!\is_string($password) || '' === $password) {
            $io->error('Пароль не может быть пустым.');

            return Command::FAILURE;
        }

        $violations = $this->validator->validate($password, PasswordPolicy::constraints());
        if (\count($violations) > 0) {
            $messages = [];
            foreach ($violations as $violation) {
                $messages[] = (string) $violation->getMessage();
            }
            $io->error($messages);

            return Command::FAILURE;
        }

        $confirmation = $io->askHidden('Повторите пароль');
        if ($confirmation !== $password) {
            $io->error('Пароли не совпадают.');

            return Command::FAILURE;
        }

        $this->userManager->changePassword($user, $password);

        $io->success(sprintf('Пароль пользователя %s изменён.', (string) $user->getEmail()));

        return Command::SUCCESS;
    }
}
