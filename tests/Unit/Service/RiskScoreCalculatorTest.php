<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Enum\Severity;
use App\Service\RiskScoreCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RiskScoreCalculatorTest extends TestCase
{
    private RiskScoreCalculator $calculator;

    protected function setUp(): void
    {
        $this->calculator = new RiskScoreCalculator();
    }

    public function testNoVulnerabilitiesGivesZeroAndGradeA(): void
    {
        $result = $this->calculator->calculate([]);

        self::assertSame(0, $result->score);
        self::assertSame('A', $result->grade);
    }

    public function testSingleCriticalGives39AndGradeC(): void
    {
        // S = 10, 100 * (1 - e^(-10/20)) = 39.35 -> 39
        $result = $this->calculator->calculate([Severity::Critical]);

        self::assertSame(39, $result->score);
        self::assertSame('C', $result->grade);
    }

    public function testAcceptsAnyIterable(): void
    {
        $generator = (static function (): \Generator {
            yield Severity::Critical;
        })();

        self::assertSame(39, $this->calculator->calculate($generator)->score);
    }

    public function testSingleVulnerabilityScoresFollowWeights(): void
    {
        // S = 1, 2, 4, 7: 5 / 10 / 18 / 30
        self::assertSame(5, $this->calculator->calculate([Severity::Low])->score);
        self::assertSame(10, $this->calculator->calculate([Severity::Unknown])->score);
        self::assertSame(18, $this->calculator->calculate([Severity::Medium])->score);
        self::assertSame(30, $this->calculator->calculate([Severity::High])->score);
    }

    public function testScoreIsMonotonicWhenVulnerabilitiesAreAdded(): void
    {
        $severities = [];
        $previous = 0;

        foreach (array_merge(
            array_fill(0, 3, Severity::Low),
            array_fill(0, 3, Severity::Medium),
            array_fill(0, 3, Severity::High),
            array_fill(0, 6, Severity::Critical),
        ) as $severity) {
            $severities[] = $severity;
            $score = $this->calculator->calculate($severities)->score;

            self::assertGreaterThanOrEqual($previous, $score);
            self::assertLessThanOrEqual(100, $score);
            $previous = $score;
        }

        self::assertGreaterThan(0, $previous);
    }

    public function testMoreSevereVulnerabilityScoresHigher(): void
    {
        $scores = array_map(
            fn (Severity $s): int => $this->calculator->calculate([$s])->score,
            [Severity::Low, Severity::Medium, Severity::High, Severity::Critical],
        );

        $sorted = $scores;
        sort($sorted);
        self::assertSame($sorted, $scores);
        self::assertSame(array_values(array_unique($scores)), $scores);
    }

    public function testBoundaryBetweenEAndF(): void
    {
        // S = 38: 100 * (1 - e^(-1.9)) = 85.04 -> 85 (E)
        $e = $this->calculator->calculate([
            Severity::Critical, Severity::Critical, Severity::Critical, Severity::High, Severity::Low,
        ]);
        self::assertSame(85, $e->score);
        self::assertSame('E', $e->grade);

        // S = 39: 100 * (1 - e^(-1.95)) = 85.77 -> 86 (F)
        $f = $this->calculator->calculate([
            Severity::Critical, Severity::Critical, Severity::Critical, Severity::High, Severity::Low, Severity::Low,
        ]);
        self::assertSame(86, $f->score);
        self::assertSame('F', $f->grade);
    }

    public function testManyVulnerabilitiesNeverExceed100(): void
    {
        $result = $this->calculator->calculate(array_fill(0, 500, Severity::Critical));

        self::assertSame(100, $result->score);
        self::assertSame('F', $result->grade);
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function gradeBoundariesProvider(): iterable
    {
        yield '0' => [0, 'A'];
        yield '10' => [10, 'A'];
        yield '11' => [11, 'B'];
        yield '30' => [30, 'B'];
        yield '31' => [31, 'C'];
        yield '50' => [50, 'C'];
        yield '51' => [51, 'D'];
        yield '70' => [70, 'D'];
        yield '71' => [71, 'E'];
        yield '85' => [85, 'E'];
        yield '86' => [86, 'F'];
        yield '100' => [100, 'F'];
    }

    #[DataProvider('gradeBoundariesProvider')]
    public function testGradeForOnThresholds(int $score, string $expectedGrade): void
    {
        self::assertSame($expectedGrade, $this->calculator->gradeFor($score));
    }
}
