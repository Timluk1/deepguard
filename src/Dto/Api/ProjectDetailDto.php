<?php

declare(strict_types=1);

namespace App\Dto\Api;

use App\Entity\Project;

/**
 * Карточка проекта (GET /api/projects/{id}).
 */
final readonly class ProjectDetailDto
{
    /**
     * @param array<string, int> $vulnerabilities счётчики по severity (CRITICAL..UNKNOWN)
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?string $description,
        public string $ecosystem,
        public string $ecosystemLabel,
        public string $scanStatus,
        public string $scanStatusLabel,
        public ?int $riskScore,
        public ?string $grade,
        public ?string $lastScannedAt,
        public ?string $createdAt,
        public int $dependenciesCount,
        public array $vulnerabilities,
        public ?ScanRunDto $lastScan,
    ) {
    }

    /**
     * @param array<string, int> $vulnerabilities
     */
    public static function fromEntity(Project $project, int $dependenciesCount, array $vulnerabilities): self
    {
        // scanRuns отсортированы по startedAt DESC (OrderBy в маппинге) — первый элемент самый свежий.
        $lastScanRun = $project->getScanRuns()->first();

        return new self(
            id: (int) $project->getId(),
            name: (string) $project->getName(),
            description: $project->getDescription(),
            ecosystem: ApiFormat::ecosystem($project->getEcosystem()),
            ecosystemLabel: ApiFormat::ecosystemLabel($project->getEcosystem()),
            scanStatus: ApiFormat::status($project->getScanStatus()),
            scanStatusLabel: ApiFormat::statusLabel($project->getScanStatus()),
            riskScore: $project->getRiskScore(),
            grade: RiskGrade::forScore($project->getRiskScore()),
            lastScannedAt: ApiFormat::date($project->getLastScannedAt()),
            createdAt: ApiFormat::date($project->getCreatedAt()),
            dependenciesCount: $dependenciesCount,
            vulnerabilities: $vulnerabilities,
            lastScan: false !== $lastScanRun ? ScanRunDto::fromEntity($lastScanRun) : null,
        );
    }
}
