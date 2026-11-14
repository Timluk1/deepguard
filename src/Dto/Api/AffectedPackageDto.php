<?php

declare(strict_types=1);

namespace App\Dto\Api;

use App\Entity\Dependency;

final readonly class AffectedPackageDto
{
    public function __construct(
        public string $name,
        public string $version,
        public bool $isDev,
    ) {
    }

    public static function fromEntity(Dependency $dependency): self
    {
        return new self(
            name: (string) $dependency->getName(),
            version: (string) $dependency->getVersion(),
            isDev: $dependency->isDev(),
        );
    }
}
