<?php

declare(strict_types=1);

namespace App\Dto\Api;

use App\Enum\Ecosystem;
use App\Enum\ScanStatus;
use App\Enum\Severity;

/**
 * Вспомогательные преобразования значений сущностей в скаляры для JSON.
 * Параметры nullable — чтобы одинаково работать с геттерами в стиле make:entity (?T) и с non-null геттерами.
 */
final class ApiFormat
{
    public static function date(?\DateTimeInterface $date): ?string
    {
        return null === $date ? null : $date->format(\DateTimeInterface::ATOM);
    }

    public static function ecosystem(?Ecosystem $ecosystem): string
    {
        return null === $ecosystem ? '' : $ecosystem->value;
    }

    public static function ecosystemLabel(?Ecosystem $ecosystem): string
    {
        return null === $ecosystem ? '' : $ecosystem->label();
    }

    public static function status(?ScanStatus $status): string
    {
        return ($status ?? ScanStatus::Pending)->value;
    }

    public static function statusLabel(?ScanStatus $status): string
    {
        return ($status ?? ScanStatus::Pending)->label();
    }

    public static function severity(?Severity $severity): Severity
    {
        return $severity ?? Severity::Unknown;
    }
}
