<?php

declare(strict_types=1);

namespace App\Enum;

enum Ecosystem: string
{
    case Packagist = 'Packagist';
    case Npm = 'npm';

    public function label(): string
    {
        return match ($this) {
            self::Packagist => 'PHP (Composer / Packagist)',
            self::Npm => 'JavaScript (npm)',
        };
    }
}
