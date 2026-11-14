<?php

declare(strict_types=1);

namespace App\Dto\Api;

use App\Service\RiskScoreCalculator;

/**
 * Буква риска по числовой оценке — делегирует RiskScoreCalculator::gradeFor() (единые пороги A…F).
 * null — проект ещё не оценён.
 */
final class RiskGrade
{
    public static function forScore(?int $score): ?string
    {
        if (null === $score) {
            return null;
        }

        return (new RiskScoreCalculator())->gradeFor($score);
    }
}
