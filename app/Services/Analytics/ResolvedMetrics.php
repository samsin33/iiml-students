<?php

namespace App\Services\Analytics;

/**
 * Attendance and assignment completion resolved to one value (or a conflict) per student and assessment.
 */
final class ResolvedMetrics
{
    /**
     * @param  array<int, array<int, array{attendance: float|null, assignment: float|null, attendance_conflict: bool, assignment_conflict: bool}>>  $values  student_id => assessment_id => metrics
     */
    public function __construct(private readonly array $values) {}

    /**
     * @return array<int, array{attendance: float|null, assignment: float|null, attendance_conflict: bool, assignment_conflict: bool}>
     */
    public function forStudent(int $studentId): array
    {
        return $this->values[$studentId] ?? [];
    }

    /**
     * Mean attendance across assessments, counting each assessment once; null when unavailable.
     *
     * @param  list<int>|null  $assessmentIds  restrict to these assessments
     */
    public function attendanceAverage(int $studentId, ?array $assessmentIds = null): ?float
    {
        return $this->average($studentId, 'attendance', $assessmentIds);
    }

    /**
     * @param  list<int>|null  $assessmentIds
     */
    public function assignmentAverage(int $studentId, ?array $assessmentIds = null): ?float
    {
        return $this->average($studentId, 'assignment', $assessmentIds);
    }

    /**
     * @return list<array{student_id: int, assessment_id: int, metric: string}>
     */
    public function conflicts(): array
    {
        $conflicts = [];

        foreach ($this->values as $studentId => $assessments) {
            foreach ($assessments as $assessmentId => $metrics) {
                foreach (['attendance', 'assignment'] as $metric) {
                    if ($metrics[$metric.'_conflict']) {
                        $conflicts[] = ['student_id' => $studentId, 'assessment_id' => $assessmentId, 'metric' => $metric];
                    }
                }
            }
        }

        return $conflicts;
    }

    /**
     * @param  list<int>|null  $assessmentIds
     */
    private function average(int $studentId, string $metric, ?array $assessmentIds): ?float
    {
        $values = [];

        foreach ($this->values[$studentId] ?? [] as $assessmentId => $metrics) {
            if ($assessmentIds !== null && ! in_array($assessmentId, $assessmentIds, true)) {
                continue;
            }

            if ($metrics[$metric] !== null) {
                $values[] = $metrics[$metric];
            }
        }

        return StatisticsCalculator::mean($values);
    }
}
