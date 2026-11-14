<?php

declare(strict_types=1);

namespace App\Dto\Api;

use App\Entity\Project;

/**
 * Ответ GET /api/projects/{id}/scan-status (используется для опроса).
 */
final readonly class ScanStatusDto
{
    public function __construct(
        public string $status,
        public string $statusLabel,
        public ?int $riskScore,
        public ?string $grade,
        public ?string $lastScannedAt,
    ) {
    }

    public static function fromEntity(Project $project): self
    {
        return new self(
            status: ApiFormat::status($project->getScanStatus()),
            statusLabel: ApiFormat::statusLabel($project->getScanStatus()),
            riskScore: $project->getRiskScore(),
            grade: RiskGrade::forScore($project->getRiskScore()),
            lastScannedAt: ApiFormat::date($project->getLastScannedAt()),
        );
    }
}
