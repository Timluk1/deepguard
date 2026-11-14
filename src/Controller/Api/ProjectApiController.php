<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\Api\ProjectDetailDto;
use App\Dto\Api\ProjectSummaryDto;
use App\Dto\Api\ScanStatusDto;
use App\Entity\Project;
use App\Enum\ScanStatus;
use App\Enum\Severity;
use App\Repository\ProjectRepository;
use App\Security\Voter\ProjectVoter;
use App\Service\ProjectService;
use App\Service\ProjectStatsService;
use App\Service\VulnerabilityQueryService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api')]
#[IsGranted('ROLE_USER')]
final class ProjectApiController extends AbstractApiController
{
    public function __construct(
        private readonly ProjectRepository $projectRepository,
        private readonly ProjectService $projectService,
        private readonly ProjectStatsService $statsService,
        private readonly VulnerabilityQueryService $vulnerabilityQueryService,
    ) {
    }

    #[Route('/projects', name: 'api_projects_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $projects = $this->projectRepository->findByOwner($this->currentUser());
        $counts = $this->statsService->countsBySeverityForProjects($projects);
        $dependencyCounts = $this->statsService->dependencyCountsForProjects($projects);

        $items = array_map(
            static function (Project $project) use ($counts, $dependencyCounts): ProjectSummaryDto {
                $id = (int) $project->getId();

                return ProjectSummaryDto::fromEntity(
                    $project,
                    $dependencyCounts[$id] ?? 0,
                    $counts[$id] ?? ProjectStatsService::emptyCounts(),
                );
            },
            $projects,
        );

        return $this->json($items);
    }

    #[Route('/projects/{id}', name: 'api_project_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(ProjectVoter::VIEW, 'project')]
    public function show(#[MapEntity(id: 'id')] Project $project): JsonResponse
    {
        $id = (int) $project->getId();

        return $this->json(ProjectDetailDto::fromEntity(
            $project,
            $this->statsService->dependencyCountsForProjects([$project])[$id] ?? 0,
            $this->statsService->countsBySeverity($project),
        ));
    }

    #[Route('/projects/{id}/vulnerabilities', name: 'api_project_vulnerabilities', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(ProjectVoter::VIEW, 'project')]
    public function vulnerabilities(#[MapEntity(id: 'id')] Project $project, Request $request): JsonResponse
    {
        $severity = null;
        $severityParam = trim($request->query->getString('severity'));
        if ('' !== $severityParam) {
            $severity = Severity::tryFrom(strtoupper($severityParam));
            if (null === $severity) {
                return $this->error('Неизвестный уровень критичности: '.$severityParam, Response::HTTP_BAD_REQUEST);
            }
        }

        $sort = trim($request->query->getString('sort'));
        if ('' === $sort) {
            $sort = VulnerabilityQueryService::SORT_DEFAULT;
        }
        if (!VulnerabilityQueryService::isValidSort($sort)) {
            return $this->error('Неизвестная сортировка: '.$sort, Response::HTTP_BAD_REQUEST);
        }

        $query = trim($request->query->getString('q'));

        return $this->json($this->vulnerabilityQueryService->findForProject(
            $project,
            $severity,
            '' === $query ? null : $query,
            $sort,
        ));
    }

    #[Route('/projects/{id}/scan', name: 'api_project_scan', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(ProjectVoter::EDIT, 'project')]
    public function scan(#[MapEntity(id: 'id')] Project $project): JsonResponse
    {
        if (\in_array($project->getScanStatus(), [ScanStatus::Pending, ScanStatus::Running], true)) {
            return $this->error('Сканирование уже выполняется.', Response::HTTP_CONFLICT);
        }

        $this->projectService->requestRescan($project);

        return $this->json(['status' => ScanStatus::Pending->value], Response::HTTP_ACCEPTED);
    }

    #[Route('/projects/{id}/scan-status', name: 'api_project_scan_status', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(ProjectVoter::VIEW, 'project')]
    public function scanStatus(#[MapEntity(id: 'id')] Project $project): JsonResponse
    {
        return $this->json(ScanStatusDto::fromEntity($project));
    }

    #[Route('/projects/{id}', name: 'api_project_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    #[IsGranted(ProjectVoter::DELETE, 'project')]
    public function delete(#[MapEntity(id: 'id')] Project $project): JsonResponse
    {
        $this->projectService->delete($project);

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }
}
