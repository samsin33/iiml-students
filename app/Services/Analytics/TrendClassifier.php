<?php

namespace App\Services\Analytics;

use App\Enums\PerformanceTrend;

/**
 * Rule-based, descriptive classification of chronological assessment averages.
 *
 * With Δ = consecutive changes and total = last − first (percentage points):
 *  - fewer than the minimum number of assessments → Insufficient historical data
 *  - every Δ ≥ −tolerance and total ≥ +threshold  → Improving
 *  - every Δ ≤ +tolerance and total ≤ −threshold  → Declining
 *  - max |Δ| < threshold                           → Consistent
 *  - otherwise                                     → Fluctuating
 *
 * The least-squares slope is reported as supporting evidence only. No forecasting is performed.
 */
final class TrendClassifier
{
    public function __construct(
        private readonly int $minimumAssessments = 3,
        private readonly float $changeThreshold = 5.0,
        private readonly float $tolerance = 2.0,
    ) {}

    /**
     * @param  list<float|int>  $chronologicalAverages
     * @return array{trend: PerformanceTrend, assessments: int, total_change: float|null, changes: list<float>, max_abs_change: float|null, slope: float|null, explanation: string}
     */
    public function classify(array $chronologicalAverages): array
    {
        $values = array_map('floatval', array_values($chronologicalAverages));
        $count = count($values);
        $changes = [];

        for ($i = 1; $i < $count; $i++) {
            $changes[] = $values[$i] - $values[$i - 1];
        }

        $totalChange = $count >= 2 ? $values[$count - 1] - $values[0] : null;
        $maxAbsoluteChange = $changes === [] ? null : max(array_map('abs', $changes));
        $slope = StatisticsCalculator::linearSlope($values);

        $trend = $this->determineTrend($count, $changes, $totalChange, $maxAbsoluteChange);

        return [
            'trend' => $trend,
            'assessments' => $count,
            'total_change' => $totalChange,
            'changes' => $changes,
            'max_abs_change' => $maxAbsoluteChange,
            'slope' => $slope,
            'explanation' => $this->explain($trend, $count, $totalChange, $maxAbsoluteChange),
        ];
    }

    /**
     * @param  list<float>  $changes
     */
    private function determineTrend(int $count, array $changes, ?float $totalChange, ?float $maxAbsoluteChange): PerformanceTrend
    {
        if ($count < $this->minimumAssessments || $totalChange === null || $maxAbsoluteChange === null) {
            return PerformanceTrend::InsufficientData;
        }

        $neverDropsMeaningfully = array_reduce($changes, fn (bool $carry, float $change): bool => $carry && $change >= -$this->tolerance, true);
        $neverRisesMeaningfully = array_reduce($changes, fn (bool $carry, float $change): bool => $carry && $change <= $this->tolerance, true);

        return match (true) {
            $neverDropsMeaningfully && $totalChange >= $this->changeThreshold => PerformanceTrend::Improving,
            $neverRisesMeaningfully && $totalChange <= -$this->changeThreshold => PerformanceTrend::Declining,
            $maxAbsoluteChange < $this->changeThreshold => PerformanceTrend::Consistent,
            default => PerformanceTrend::Fluctuating,
        };
    }

    private function explain(PerformanceTrend $trend, int $count, ?float $totalChange, ?float $maxAbsoluteChange): string
    {
        $total = $totalChange === null ? '' : sprintf('%+.1f pp', $totalChange);
        $largest = $maxAbsoluteChange === null ? '' : sprintf('%.1f pp', $maxAbsoluteChange);

        return match ($trend) {
            PerformanceTrend::InsufficientData => sprintf(
                '%d assessment(s) available; at least %d are required before a trend is assigned.',
                $count,
                $this->minimumAssessments,
            ),
            PerformanceTrend::Improving => sprintf('Scores rose across %d assessments (total change %s) without a drop larger than %.1f pp.', $count, $total, $this->tolerance),
            PerformanceTrend::Declining => sprintf('Scores fell across %d assessments (total change %s) without a rise larger than %.1f pp.', $count, $total, $this->tolerance),
            PerformanceTrend::Consistent => sprintf('Every change between assessments was smaller than %.1f pp (largest change %s).', $this->changeThreshold, $largest),
            PerformanceTrend::Fluctuating => sprintf('Scores moved in both directions by up to %s between assessments (total change %s).', $largest, $total),
        };
    }
}
