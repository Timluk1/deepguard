<?php

declare(strict_types=1);

use App\Kernel;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');

if ((bool) $_SERVER['APP_DEBUG']) {
    umask(0000);
}

/*
 * Подготовка тестовой БД (depguard_test) перед прогоном: создать при отсутствии,
 * пересоздать схему по метаданным Doctrine. Изоляцию между тестами даёт DAMA (транзакции).
 * Отключается переменной окружения SKIP_DB_RESET=1 (например, для чисто unit-прогона без PostgreSQL).
 */
if (!filter_var($_SERVER['SKIP_DB_RESET'] ?? $_ENV['SKIP_DB_RESET'] ?? false, \FILTER_VALIDATE_BOOL)) {
    $kernel = new Kernel((string) $_SERVER['APP_ENV'], (bool) $_SERVER['APP_DEBUG']);
    $kernel->boot();

    $application = new Application($kernel);
    $application->setAutoExit(false);

    $commands = [
        ['command' => 'doctrine:database:create', '--if-not-exists' => true],
        ['command' => 'doctrine:schema:drop', '--force' => true, '--full-database' => true],
        ['command' => 'doctrine:schema:create'],
    ];

    foreach ($commands as $command) {
        $exitCode = $application->run(new ArrayInput($command + ['--quiet' => true]), new ConsoleOutput());
        if (0 !== $exitCode) {
            throw new RuntimeException(sprintf('Не удалось подготовить тестовую БД: команда "%s" завершилась с кодом %d.', $command['command'], $exitCode));
        }
    }

    $kernel->shutdown();
}
