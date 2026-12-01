<?php

namespace App\Services\Analytics;

use App\Enums\RiskCategory;

/**
 * Filters shared by the dashboard, analytics endpoints and reports.
 */
final readonly class AnalyticsFilters
{
    public function __construct(
        public ?int $classId = null,
        public ?int $subjectId = null,
        public ?int $assessmentId = null,
        public ?string $dateFrom = null,
        public ?string $dateTo = null,
        public ?RiskCategory $riskCategory = null,
    ) {}

    /**
     * @param  array<string, mixed>  $values  validated request input
     */
    public static function fromArray(array $values): self
    {
        $riskCategory = $values['risk_category'] ?? null;

        return new self(
            classId: isset($values['class_id']) ? (int) $values['class_id'] : null,
            subjectId: isset($values['subject_id']) ? (int) $values['subject_id'] : null,
            assessmentId: isset($values['assessment_id']) ? (int) $values['assessment_id'] : null,
            dateFrom: $values['date_from'] ?? null,
            dateTo: $values['date_to'] ?? null,
            riskCategory: $riskCategory instanceof RiskCategory ? $riskCategory : RiskCategory::tryFrom((string) $riskCategory),
        );
    }

    public function withClass(?int $classId): self
    {
        return new self($classId, $this->subjectId, $this->assessmentId, $this->dateFrom, $this->dateTo, $this->riskCategory);
    }

    public function isEmpty(): bool
    {
        return $this->toArray() === [];
    }

    /**
     * @return array<string, int|string>
     */
    public function toArray(): array
    {
        return array_filter([
            'class_id' => $this->classId,
            'subject_id' => $this->subjectId,
            'assessment_id' => $this->assessmentId,
            'date_from' => $this->dateFrom,
            'date_to' => $this->dateTo,
            'risk_category' => $this->riskCategory?->value,
        ], fn (mixed $value): bool => $value !== null);
    }
}
