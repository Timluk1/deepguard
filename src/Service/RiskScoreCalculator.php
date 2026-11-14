<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\RiskScore;
use App\Enum\Severity;

/**
 * score = round(100 * (1 - e^(-S/20))), S — sum of severity weights.
 */
final class RiskScoreCalculator
{
    private const SCALE = 20;

    /**
     * @param iterable<Severity> $severities
     */
    public function calculate(iterable $severities): RiskScore
    {
        $sum = 0;
        foreach ($severities as $severity) {
            $sum += $severity->weight();
        }

        if ($sum <= 0) {
            return new RiskScore(0, 'A');
        }

        $score = (int) round(100 * (1 - exp(-$sum / self::SCALE)));

        return new RiskScore($score, $this->gradeFor($score));
    }

    public function gradeFor(int $score): string
    {
        return match (true) {
            $score <= 10 => 'A',
            $score <= 30 => 'B',
            $score <= 50 => 'C',
            $score <= 70 => 'D',
            $score <= 85 => 'E',
            default => 'F',
        };
    }
}
