<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Dependency;
use App\Entity\Project;
use App\Entity\User;
use App\Enum\ScanStatus;
use App\Enum\Severity;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Счётчики уязвимостей для проектов и сводка по пользователю.
 * Уязвимость считается один раз на проект, даже если затрагивает несколько пакетов.
 */
final class ProjectStatsService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Пустая карта счётчиков в порядке CRITICAL, HIGH, MEDIUM, LOW, UNKNOWN.
     *
     * @return array<string, int>
     */
    public static function emptyCounts(): array
    {
        $counts = [];
        foreach ([Severity::Critical, Severity::High, Severity::Medium, Severity::Low, Severity::Unknown] as $severity) {
            $counts[$severity->value] = 0;
        }

        return $counts;
    }

    /**
     * @return array<string, int> ключи CRITICAL..UNKNOWN
     */
    public function countsBySeverity(Project $project): array
    {
        return $this->countsBySeverityForProjects([$project])[(int) $project->getId()] ?? self::emptyCounts();
    }

    public function vulnerabilityCount(Project $project): int
    {
        return array_sum($this->countsBySeverity($project));
    }

    /**
     * Счётчики уязвимостей по severity сразу для нескольких проектов (один запрос).
     *
     * @param list<Project> $projects
     *
     * @return array<int, array<string, int>> id проекта → счётчики
     */
    public function countsBySeverityForProjects(array $projects): array
    {
        $result = [];
        foreach ($projects as $project) {
            $result[(int) $project->getId()] = self::emptyCounts();
        }
        if ([] === $projects) {
            return $result;
        }

        /** @var list<array{projectId: int|string, severity: Severity|string, cnt: int|string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(d.project) AS projectId', 'v.severity AS severity', 'COUNT(DISTINCT v.id) AS cnt')
            ->from(Dependency::class, 'd')
            ->join('d.vulnerabilities', 'v')
            ->where('d.project IN (:projects)')
            ->setParameter('projects', $projects)
            ->groupBy('d.project, v.severity')
            ->getQuery()
            ->getArrayResult();

        foreach ($rows as $row) {
            $projectId = (int) $row['projectId'];
            $key = self::severityKey($row['severity']);
            $result[$projectId] ??= self::emptyCounts();
            $result[$projectId][$key] = ($result[$projectId][$key] ?? 0) + (int) $row['cnt'];
        }

        return $result;
    }

    /**
     * Количество зависимостей для нескольких проектов (один запрос).
     *
     * @param list<Project> $projects
     *
     * @return array<int, int> id проекта → количество зависимостей
     */
    public function dependencyCountsForProjects(array $projects): array
    {
        $result = [];
        foreach ($projects as $project) {
            $result[(int) $project->getId()] = 0;
        }
        if ([] === $projects) {
            return $result;
        }

        /** @var list<array{projectId: int|string, cnt: int|string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(d.project) AS projectId', 'COUNT(d.id) AS cnt')
            ->from(Dependency::class, 'd')
            ->where('d.project IN (:projects)')
            ->setParameter('projects', $projects)
            ->groupBy('d.project')
            ->getQuery()
            ->getArrayResult();

        foreach ($rows as $row) {
            $result[(int) $row['projectId']] = (int) $row['cnt'];
        }

        return $result;
    }

    /**
     * @return array{
     *     projects: int,
     *     dependencies: int,
     *     vulnerabilities: int,
     *     bySeverity: array<string, int>,
     *     avgRisk: int|null,
     *     pending: int,
     *     running: int,
     *     failed: int
     * }
     */
    public function userSummary(User $user): array
    {
        /** @var list<array{status: ScanStatus|string, cnt: int|string}> $statusRows */
        $statusRows = $this->entityManager->createQueryBuilder()
            ->select('p.scanStatus AS status', 'COUNT(p.id) AS cnt')
            ->from(Project::class, 'p')
            ->where('p.owner = :owner')
            ->setParameter('owner', $user)
            ->groupBy('p.scanStatus')
            ->getQuery()
            ->getArrayResult();

        $byStatus = [];
        $projects = 0;
        foreach ($statusRows as $row) {
            $status = $row['status'] instanceof ScanStatus ? $row['status']->value : (string) $row['status'];
            $byStatus[$status] = (int) $row['cnt'];
            $projects += (int) $row['cnt'];
        }

        $dependencies = (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(d.id)')
            ->from(Dependency::class, 'd')
            ->join('d.project', 'p')
            ->where('p.owner = :owner')
            ->setParameter('owner', $user)
            ->getQuery()
            ->getSingleScalarResult();

        /** @var list<array{severity: Severity|string, cnt: int|string}> $severityRows */
        $severityRows = $this->entityManager->createQueryBuilder()
            ->select('v.severity AS severity', 'COUNT(DISTINCT v.id) AS cnt')
            ->from(Dependency::class, 'd')
            ->join('d.project', 'p')
            ->join('d.vulnerabilities', 'v')
            ->where('p.owner = :owner')
            ->setParameter('owner', $user)
            ->groupBy('v.severity')
            ->getQuery()
            ->getArrayResult();

        $bySeverity = self::emptyCounts();
        foreach ($severityRows as $row) {
            $key = self::severityKey($row['severity']);
            $bySeverity[$key] = ($bySeverity[$key] ?? 0) + (int) $row['cnt'];
        }

        $avgRisk = $this->entityManager->createQueryBuilder()
            ->select('AVG(p.riskScore)')
            ->from(Project::class, 'p')
            ->where('p.owner = :owner')
            ->andWhere('p.riskScore IS NOT NULL')
            ->setParameter('owner', $user)
            ->getQuery()
            ->getSingleScalarResult();

        return [
            'projects' => $projects,
            'dependencies' => $dependencies,
            'vulnerabilities' => array_sum($bySeverity),
            'bySeverity' => $bySeverity,
            'avgRisk' => is_numeric($avgRisk) ? (int) round((float) $avgRisk) : null,
            'pending' => $byStatus[ScanStatus::Pending->value] ?? 0,
            'running' => $byStatus[ScanStatus::Running->value] ?? 0,
            'failed' => $byStatus[ScanStatus::Failed->value] ?? 0,
        ];
    }

    private static function severityKey(Severity|string $severity): string
    {
        if ($severity instanceof Severity) {
            return $severity->value;
        }

        return (Severity::tryFrom($severity) ?? Severity::Unknown)->value;
    }
}
