<?php

namespace App\Services\Analytics;

use App\Enums\AcademicStatus;
use App\Enums\GapSeverity;

/**
 * Classifies observed performance against the configured benchmark and severity bands.
 *
 * Bands (defaults): no gap ≥ benchmark (70) · Low [60, 70) · Moderate [40, 60) · High < 40.
 */
final class GapSeverityClassifier
{
    public function __construct(
        public readonly float $benchmark,
        public readonly float $lowMinimum,
        public readonly float $moderateMinimum,
        public readonly float $excellenceThreshold = 85.0,
    ) {}

    /**
     * The severity of a learning gap, or null when performance meets the benchmark.
     */
    public function classify(float $percentage): ?GapSeverity
    {
        return match (true) {
            $percentage >= $this->benchmark => null,
            $percentage >= $this->lowMinimum => GapSeverity::Low,
            $percentage >= $this->moderateMinimum => GapSeverity::Moderate,
            default => GapSeverity::High,
        };
    }

    /**
     * Gap in percentage points below the benchmark (zero when the benchmark is met).
     */
    public function gap(float $percentage): float
    {
        return max(0.0, $this->benchmark - $percentage);
    }

    public function status(float $overallAverage): AcademicStatus
    {
        return match (true) {
            $overallAverage >= $this->excellenceThreshold => AcademicStatus::Excelling,
            $overallAverage >= $this->benchmark => AcademicStatus::OnTrack,
            $overallAverage >= $this->lowMinimum => AcademicStatus::ApproachingBenchmark,
            $overallAverage >= $this->moderateMinimum => AcademicStatus::BelowBenchmark,
            default => AcademicStatus::WellBelowBenchmark,
        };
    }

    /**
     * Human-readable severity bands for the current configuration.
     *
     * @return list<array{severity: string, label: string, from: float, to: float}>
     */
    public function bands(): array
    {
        return [
            ['severity' => GapSeverity::Low->value, 'label' => GapSeverity::Low->label(), 'from' => $this->lowMinimum, 'to' => $this->benchmark],
            ['severity' => GapSeverity::Moderate->value, 'label' => GapSeverity::Moderate->label(), 'from' => $this->moderateMinimum, 'to' => $this->lowMinimum],
            ['severity' => GapSeverity::High->value, 'label' => GapSeverity::High->label(), 'from' => 0.0, 'to' => $this->moderateMinimum],
        ];
    }
}
