<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * A single package (name + exact version) extracted from a lock file.
 */
final readonly class PackageRef
{
    public function __construct(
        public string $name,
        public string $version,
        public bool $isDev,
    ) {
    }

    public function key(): string
    {
        return $this->name.'@'.$this->version;
    }
}
