<?php

declare(strict_types=1);

namespace App\Dto\Api;

use App\Entity\ScanRun;

final readonly class ScanRunDto
{
    public function __construct(
        public int $id,
        public string $status,
        public string $statusLabel,
        public ?string $startedAt,
        public ?string $finishedAt,
        public int $dependenciesCount,
        public int $vulnerabilitiesCount,
        public int $newVulnerabilitiesCount,
        public ?string $errorMessage,
    ) {
    }

    public static function fromEntity(ScanRun $scanRun): self
    {
        return new self(
            id: (int) $scanRun->getId(),
            status: ApiFormat::status($scanRun->getStatus()),
            statusLabel: ApiFormat::statusLabel($scanRun->getStatus()),
            startedAt: ApiFormat::date($scanRun->getStartedAt()),
            finishedAt: ApiFormat::date($scanRun->getFinishedAt()),
            dependenciesCount: $scanRun->getDependenciesCount(),
            vulnerabilitiesCount: $scanRun->getVulnerabilitiesCount(),
            newVulnerabilitiesCount: $scanRun->getNewVulnerabilitiesCount(),
            errorMessage: $scanRun->getErrorMessage(),
        );
    }
}
