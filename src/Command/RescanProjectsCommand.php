<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Project;
use App\Enum\ScanStatus;
use App\Message\ScanProjectMessage;
use App\Repository\ProjectRepository;
use App\Service\RiskScoreCalculator;
use App\Service\ScanService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsCommand(
    name: 'app:projects:rescan',
    description: 'Повторно сканирует проекты на уязвимости (через очередь или синхронно)',
)]
final class RescanProjectsCommand extends Command
{
    public function __construct(
        private readonly ProjectRepository $projectRepository,
        private readonly ScanService $scanService,
        private readonly RiskScoreCalculator $riskScoreCalculator,
        private readonly MessageBusInterface $messageBus,
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('project', 'p', InputOption::VALUE_REQUIRED, 'ID проекта (по умолчанию — все проекты)')
            ->addOption('sync', null, InputOption::VALUE_NONE, 'Сканировать сразу в этом процессе, без очереди')
            ->setHelp(<<<'HELP'
                Ставит проекты в очередь на сканирование или сканирует их синхронно:

                  <info>php %command.full_name%</info>                 все проекты в очередь
                  <info>php %command.full_name% --project=5</info>     один проект в очередь
                  <info>php %command.full_name% --sync</info>          все проекты синхронно
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $sync = (bool) $input->getOption('sync');

        $projectOption = $input->getOption('project');
        if (null !== $projectOption) {
            if (!\is_string($projectOption) || !ctype_digit($projectOption)) {
                $io->error('Опция --project должна быть целым положительным числом.');

                return Command::FAILURE;
            }
            $project = $this->projectRepository->find((int) $projectOption);
            if (null === $project) {
                $io->error(sprintf('Проект с ID %s не найден.', $projectOption));

                return Command::FAILURE;
            }
            $projects = [$project];
        } else {
            $projects = array_values($this->projectRepository->findBy([], ['id' => 'ASC']));
        }

        if ([] === $projects) {
            $io->warning('Нет проектов для сканирования.');

            return Command::SUCCESS;
        }

        $io->title($sync ? 'Синхронное сканирование проектов' : 'Постановка проектов в очередь на сканирование');

        return $sync ? $this->scanSync($io, $projects) : $this->enqueue($io, $projects);
    }

    /**
     * @param list<Project> $projects
     */
    private function scanSync(SymfonyStyle $io, array $projects): int
    {
        $rows = [];
        $failed = 0;

        $io->progressStart(\count($projects));
        foreach ($projects as $project) {
            $run = $this->scanService->scan($project);
            $status = $run->getStatus();
            if (ScanStatus::Failed === $status) {
                ++$failed;
            }

            $riskScore = $project->getRiskScore();
            $rows[] = [
                $project->getId(),
                $project->getName(),
                self::statusLabel($status),
                null !== $riskScore ? sprintf('%d (%s)', $riskScore, $this->riskScoreCalculator->gradeFor($riskScore)) : '—',
                $run->getVulnerabilitiesCount(),
                $run->getNewVulnerabilitiesCount(),
            ];
            $io->progressAdvance();
        }
        $io->progressFinish();

        $io->table(['ID', 'Название', 'Статус', 'Риск', 'Уязвимостей', 'Новых'], $rows);

        if ($failed > 0) {
            $io->error(sprintf('Не удалось просканировать проектов: %d. Подробности — в логах и в истории сканирований.', $failed));

            return Command::FAILURE;
        }

        $io->success(sprintf('Просканировано проектов: %d.', \count($projects)));

        return Command::SUCCESS;
    }

    /**
     * @param list<Project> $projects
     */
    private function enqueue(SymfonyStyle $io, array $projects): int
    {
        // Mark as pending before dispatching so a fast worker cannot be overwritten by this flush.
        foreach ($projects as $project) {
            $project->setScanStatus(ScanStatus::Pending);
        }
        $this->entityManager->flush();

        $rows = [];
        $io->progressStart(\count($projects));
        foreach ($projects as $project) {
            $id = $project->getId();
            if (null !== $id) {
                $this->messageBus->dispatch(new ScanProjectMessage($id));
            }
            $rows[] = [$id, $project->getName(), 'в очереди'];
            $io->progressAdvance();
        }
        $io->progressFinish();

        $io->table(['ID', 'Название', 'Статус'], $rows);
        $io->success(sprintf(
            'Проектов поставлено в очередь: %d. Запустите воркер: php bin/console messenger:consume async',
            \count($projects),
        ));

        return Command::SUCCESS;
    }

    private static function statusLabel(?ScanStatus $status): string
    {
        return null !== $status ? $status->label() : '—';
    }
}
