<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\ScanProjectMessage;
use App\Repository\ProjectRepository;
use App\Service\ScanService;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class ScanProjectMessageHandler
{
    public function __construct(
        private readonly ProjectRepository $projectRepository,
        private readonly ScanService $scanService,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(ScanProjectMessage $message): void
    {
        $project = $this->projectRepository->find($message->projectId);
        if (null === $project) {
            $this->logger->warning('Scan skipped: project not found', ['project' => $message->projectId]);

            return;
        }

        // ScanService never throws: failures are stored in the ScanRun (status "failed").
        $this->scanService->scan($project);
    }
}
