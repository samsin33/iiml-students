<?php

namespace App\Services\RiskScoring;

use App\Enums\RiskCategory;

/**
 * Outcome of the rule-based academic risk calculation, including per-factor explanations.
 */
final readonly class RiskScoreResult
{
    /**
     * @param  list<array{key: string, label: string, status: string, value: float|null, threshold: float, component_risk: float|null, nominal_weight: float, effective_weight: float|null, contribution: float|null, explanation: string}>  $factors
     */
    public function __construct(
        public float $score,
        public RiskCategory $category,
        public bool $isIncomplete,
        public ?float $academicRisk,
        public ?float $attendanceRisk,
        public ?float $assignmentRisk,
        public array $factors,
    ) {}
}
