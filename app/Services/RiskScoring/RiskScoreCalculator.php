<?php

namespace App\Services\RiskScoring;

use App\Enums\RiskCategory;

/**
 * Explainable, rule-based academic risk score (0–100). This is not a trained predictive model.
 *
 * Each component is a normalised shortfall below its threshold, clamped to 0–100:
 *   component risk = max(0, (threshold − observed) / threshold × 100)
 *
 * The overall score is the weighted average of the components that are enabled and have data.
 * Missing attendance or assignment data is never treated as zero: the component is excluded,
 * the remaining weights are re-normalised, and the score is flagged as incomplete.
 */
final class RiskScoreCalculator
{
    private const LABELS = [
        'academic' => 'Academic performance',
        'attendance' => 'Attendance',
        'assignment' => 'Assignment completion',
    ];

    /**
     * @param  array<string, array{enabled: bool, weight: float|int}>  $components  keyed by academic, attendance, assignment
     */
    public function __construct(
        private readonly float $academicBenchmark,
        private readonly float $attendanceThreshold,
        private readonly float $assignmentThreshold,
        private readonly array $components,
        private readonly float $moderateMinimum,
        private readonly float $highMinimum,
    ) {}

    /**
     * Normalised shortfall below a threshold, clamped to 0–100; null when the value is unavailable.
     */
    public static function componentRisk(?float $value, float $threshold): ?float
    {
        if ($value === null) {
            return null;
        }

        if ($threshold <= 0.0) {
            return 0.0;
        }

        return max(0.0, min(100.0, ($threshold - $value) / $threshold * 100));
    }

    public function calculate(float $academicPercentage, ?float $attendancePercentage, ?float $assignmentPercentage): RiskScoreResult
    {
        $inputs = [
            'academic' => [$academicPercentage, $this->academicBenchmark],
            'attendance' => [$attendancePercentage, $this->attendanceThreshold],
            'assignment' => [$assignmentPercentage, $this->assignmentThreshold],
        ];

        $risks = [];
        $availableWeight = 0.0;
        $isIncomplete = false;

        foreach ($inputs as $key => [$value, $threshold]) {
            $enabled = (bool) ($this->components[$key]['enabled'] ?? false);
            $risks[$key] = self::componentRisk($value, $threshold);

            if ($enabled && $risks[$key] !== null) {
                $availableWeight += (float) $this->components[$key]['weight'];
            }

            if ($enabled && $risks[$key] === null) {
                $isIncomplete = true;
            }
        }

        $score = 0.0;
        $factors = [];

        foreach ($inputs as $key => [$value, $threshold]) {
            $enabled = (bool) ($this->components[$key]['enabled'] ?? false);
            $nominalWeight = (float) ($this->components[$key]['weight'] ?? 0);
            $risk = $risks[$key];
            $status = match (true) {
                ! $enabled => 'disabled',
                $risk === null => 'unavailable',
                default => 'included',
            };

            $effectiveWeight = null;
            $contribution = null;

            if ($status === 'included' && $availableWeight > 0.0) {
                $effectiveWeight = $nominalWeight / $availableWeight * 100;
                $contribution = $risk * $nominalWeight / $availableWeight;
                $score += $contribution;
            }

            $factors[] = [
                'key' => $key,
                'label' => self::LABELS[$key],
                'status' => $status,
                'value' => $value === null ? null : round($value, 2),
                'threshold' => $threshold,
                'component_risk' => $risk === null ? null : round($risk, 2),
                'nominal_weight' => $nominalWeight,
                'effective_weight' => $effectiveWeight === null ? null : round($effectiveWeight, 2),
                'contribution' => $contribution === null ? null : round($contribution, 2),
                'explanation' => $this->explain($key, $status, $value, $threshold, $risk, $effectiveWeight, $contribution),
            ];
        }

        $score = round(max(0.0, min(100.0, $score)), 2);

        return new RiskScoreResult(
            score: $score,
            category: $this->categorize($score),
            isIncomplete: $isIncomplete || $availableWeight <= 0.0,
            academicRisk: $risks['academic'] === null ? null : round($risks['academic'], 2),
            attendanceRisk: $risks['attendance'] === null ? null : round($risks['attendance'], 2),
            assignmentRisk: $risks['assignment'] === null ? null : round($risks['assignment'], 2),
            factors: $factors,
        );
    }

    public function categorize(float $score): RiskCategory
    {
        return match (true) {
            $score >= $this->highMinimum => RiskCategory::High,
            $score >= $this->moderateMinimum => RiskCategory::Moderate,
            default => RiskCategory::Low,
        };
    }

    private function explain(string $key, string $status, ?float $value, float $threshold, ?float $risk, ?float $effectiveWeight, ?float $contribution): string
    {
        $label = self::LABELS[$key];

        if ($status === 'disabled') {
            return sprintf('%s is disabled in Settings and does not contribute to the score.', $label);
        }

        if ($status === 'unavailable') {
            return sprintf('No %s data is available, so this factor is excluded (not treated as zero) and the remaining weights are re-normalised.', mb_strtolower($label));
        }

        $comparison = $value >= $threshold
            ? sprintf('%s of %.1f%% meets the %.0f%% threshold, so its risk is 0.', $label, $value, $threshold)
            : sprintf(
                '%s of %.1f%% is %.1f pp below the %.0f%% threshold: risk = (%.0f − %.1f) / %.0f × 100 = %.2f.',
                $label,
                $value,
                $threshold - $value,
                $threshold,
                $threshold,
                $value,
                $threshold,
                $risk,
            );

        return sprintf('%s Weighted at %.1f%%, it contributes %.2f points.', $comparison, $effectiveWeight, $contribution);
    }
}
