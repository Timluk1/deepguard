<?php

declare(strict_types=1);

namespace App\Message;

final readonly class ScanProjectMessage
{
    public function __construct(
        public int $projectId,
    ) {
    }
}
