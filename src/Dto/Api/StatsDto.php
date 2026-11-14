<?php

declare(strict_types=1);

namespace App\Dto\Api;

/**
 * Сводка по проектам пользователя (GET /api/stats).
 */
final readonly class StatsDto
{
    /**
     * @param array<string, int> $bySeverity
     */
    public function __construct(
        public int $projects,
        public int $dependencies,
        public int $vulnerabilities,
        public array $bySeverity,
        public ?int $avgRisk,
        public ?string $avgGrade,
        public int $pending,
        public int $running,
        public int $failed,
    ) {
    }

    /**
     * @param array{
     *     projects: int,
     *     dependencies: int,
     *     vulnerabilities: int,
     *     bySeverity: array<string, int>,
     *     avgRisk: int|null,
     *     pending: int,
     *     running: int,
     *     failed: int
     * } $summary результат ProjectStatsService::userSummary()
     */
    public static function fromSummary(array $summary): self
    {
        return new self(
            projects: $summary['projects'],
            dependencies: $summary['dependencies'],
            vulnerabilities: $summary['vulnerabilities'],
            bySeverity: $summary['bySeverity'],
            avgRisk: $summary['avgRisk'],
            avgGrade: RiskGrade::forScore($summary['avgRisk']),
            pending: $summary['pending'],
            running: $summary['running'],
            failed: $summary['failed'],
        );
    }
}
