<?php

namespace App\Services\Settings;

use App\Services\Analytics\GapSeverityClassifier;
use App\Services\RiskScoring\RiskScoreCalculator;

/**
 * Immutable snapshot of the user-editable analysis settings.
 */
final readonly class AnalyzerSettings
{
    /**
     * @param  array{academic: array{enabled: bool, weight: float}, attendance: array{enabled: bool, weight: float}, assignment: array{enabled: bool, weight: float}}  $riskComponents
     */
    public function __construct(
        public string $institutionName,
        public float $academicBenchmark,
        public float $attendanceThreshold,
        public float $assignmentThreshold,
        public float $excellenceThreshold,
        public array $riskComponents,
        public float $riskModerateMinimum,
        public float $riskHighMinimum,
        public float $gapLowMinimum,
        public float $gapModerateMinimum,
        public bool $aiEnabled,
    ) {}

    /**
     * @param  array<string, mixed>  $values  merged defaults and saved overrides
     */
    public static function fromArray(array $values): self
    {
        $components = [];

        foreach (['academic', 'attendance', 'assignment'] as $key) {
            $components[$key] = [
                'enabled' => (bool) ($values['risk_components'][$key]['enabled'] ?? true),
                'weight' => (float) ($values['risk_components'][$key]['weight'] ?? 0),
            ];
        }

        return new self(
            institutionName: (string) $values['institution_name'],
            academicBenchmark: (float) $values['academic_benchmark'],
            attendanceThreshold: (float) $values['attendance_threshold'],
            assignmentThreshold: (float) $values['assignment_threshold'],
            excellenceThreshold: (float) $values['excellence_threshold'],
            riskComponents: $components,
            riskModerateMinimum: (float) $values['risk_categories']['moderate_min'],
            riskHighMinimum: (float) $values['risk_categories']['high_min'],
            gapLowMinimum: (float) $values['gap_severity']['low_min'],
            gapModerateMinimum: (float) $values['gap_severity']['moderate_min'],
            aiEnabled: (bool) $values['ai_enabled'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'institution_name' => $this->institutionName,
            'academic_benchmark' => $this->academicBenchmark,
            'attendance_threshold' => $this->attendanceThreshold,
            'assignment_threshold' => $this->assignmentThreshold,
            'excellence_threshold' => $this->excellenceThreshold,
            'risk_components' => $this->riskComponents,
            'risk_categories' => [
                'moderate_min' => $this->riskModerateMinimum,
                'high_min' => $this->riskHighMinimum,
            ],
            'gap_severity' => [
                'low_min' => $this->gapLowMinimum,
                'moderate_min' => $this->gapModerateMinimum,
            ],
            'ai_enabled' => $this->aiEnabled,
        ];
    }

    public function gapClassifier(): GapSeverityClassifier
    {
        return new GapSeverityClassifier(
            benchmark: $this->academicBenchmark,
            lowMinimum: $this->gapLowMinimum,
            moderateMinimum: $this->gapModerateMinimum,
            excellenceThreshold: $this->excellenceThreshold,
        );
    }

    public function riskCalculator(): RiskScoreCalculator
    {
        return new RiskScoreCalculator(
            academicBenchmark: $this->academicBenchmark,
            attendanceThreshold: $this->attendanceThreshold,
            assignmentThreshold: $this->assignmentThreshold,
            components: $this->riskComponents,
            moderateMinimum: $this->riskModerateMinimum,
            highMinimum: $this->riskHighMinimum,
        );
    }
}
