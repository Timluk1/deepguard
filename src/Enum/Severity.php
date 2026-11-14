<?php

declare(strict_types=1);

namespace App\Enum;

enum Severity: string
{
    case Critical = 'CRITICAL';
    case High = 'HIGH';
    case Medium = 'MEDIUM';
    case Low = 'LOW';
    case Unknown = 'UNKNOWN';

    /**
     * Вес для расчёта риск-скора.
     */
    public function weight(): int
    {
        return match ($this) {
            self::Critical => 10,
            self::High => 7,
            self::Medium => 4,
            self::Low => 1,
            self::Unknown => 2,
        };
    }

    /**
     * Порядок для сортировки: чем выше, тем опаснее.
     */
    public function rank(): int
    {
        return match ($this) {
            self::Critical => 5,
            self::High => 4,
            self::Medium => 3,
            self::Low => 2,
            self::Unknown => 0,
        };
    }

    public static function fromOsv(?string $value): self
    {
        if (null === $value) {
            return self::Unknown;
        }

        return match (strtoupper(trim($value))) {
            'CRITICAL' => self::Critical,
            'HIGH' => self::High,
            'MODERATE', 'MEDIUM' => self::Medium,
            'LOW' => self::Low,
            default => self::Unknown,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Critical => 'Критическая',
            self::High => 'Высокая',
            self::Medium => 'Средняя',
            self::Low => 'Низкая',
            self::Unknown => 'Неизвестно',
        };
    }
}
