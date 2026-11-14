<?php

declare(strict_types=1);

namespace App\Dto\Api;

use App\Entity\Project;

/**
 * Элемент списка проектов (GET /api/projects).
 */
final readonly class ProjectSummaryDto
{
    /**
     * @param array<string, int> $vulnerabilities счётчики по severity (CRITICAL..UNKNOWN)
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $ecosystem,
        public string $ecosystemLabel,
        public string $scanStatus,
        public string $scanStatusLabel,
        public ?int $riskScore,
        public ?string $grade,
        public ?string $lastScannedAt,
        public int $dependenciesCount,
        public array $vulnerabilities,
    ) {
    }

    /**
     * @param array<string, int> $vulnerabilities
     */
    public static function fromEntity(Project $project, int $dependenciesCount, array $vulnerabilities): self
    {
        return new self(
            id: (int) $project->getId(),
            name: (string) $project->getName(),
            ecosystem: ApiFormat::ecosystem($project->getEcosystem()),
            ecosystemLabel: ApiFormat::ecosystemLabel($project->getEcosystem()),
            scanStatus: ApiFormat::status($project->getScanStatus()),
            scanStatusLabel: ApiFormat::statusLabel($project->getScanStatus()),
            riskScore: $project->getRiskScore(),
            grade: RiskGrade::forScore($project->getRiskScore()),
            lastScannedAt: ApiFormat::date($project->getLastScannedAt()),
            dependenciesCount: $dependenciesCount,
            vulnerabilities: $vulnerabilities,
        );
    }
}
