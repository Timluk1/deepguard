<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\Api\StatsDto;
use App\Service\ProjectStatsService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api')]
#[IsGranted('ROLE_USER')]
final class StatsApiController extends AbstractApiController
{
    public function __construct(
        private readonly ProjectStatsService $statsService,
    ) {
    }

    #[Route('/stats', name: 'api_stats', methods: ['GET'])]
    public function stats(): JsonResponse
    {
        return $this->json(StatsDto::fromSummary($this->statsService->userSummary($this->currentUser())));
    }
}
