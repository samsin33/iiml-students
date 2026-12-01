<?php

namespace App\Services\Analytics;

use App\Models\StudentAssessmentMetric;

/**
 * Consolidates student-assessment metrics across import batches.
 *
 * A metric is used only when exactly one distinct value exists for the student and assessment.
 * Several distinct values, or a conflict flagged at import time, make the metric unavailable;
 * no value is chosen arbitrarily.
 */
class MetricResolver
{
    /**
     * @param  list<int>|null  $studentIds
     */
    public function load(?array $studentIds = null): ResolvedMetrics
    {
        $rows = StudentAssessmentMetric::query()
            ->toBase()
            ->select(['student_id', 'assessment_id', 'attendance_percentage', 'assignment_completion_percentage', 'attendance_conflict', 'assignment_conflict'])
            ->when($studentIds !== null, fn ($query) => $query->whereIn('student_id', $studentIds))
            ->orderBy('id')
            ->get()
            ->map(fn (object $row): array => [
                'student_id' => (int) $row->student_id,
                'assessment_id' => (int) $row->assessment_id,
                'attendance' => $row->attendance_percentage === null ? null : (float) $row->attendance_percentage,
                'assignment' => $row->assignment_completion_percentage === null ? null : (float) $row->assignment_completion_percentage,
                'attendance_conflict' => (bool) $row->attendance_conflict,
                'assignment_conflict' => (bool) $row->assignment_conflict,
            ])
            ->all();

        return self::resolve($rows);
    }

    /**
     * @param  iterable<array{student_id: int, assessment_id: int, attendance: float|null, assignment: float|null, attendance_conflict: bool, assignment_conflict: bool}>  $rows
     */
    public static function resolve(iterable $rows): ResolvedMetrics
    {
        $collected = [];

        foreach ($rows as $row) {
            $entry = &$collected[$row['student_id']][$row['assessment_id']];
            $entry ??= ['attendance' => [], 'assignment' => [], 'attendance_conflict' => false, 'assignment_conflict' => false];

            foreach (['attendance', 'assignment'] as $metric) {
                $entry[$metric.'_conflict'] = $entry[$metric.'_conflict'] || $row[$metric.'_conflict'];

                if ($row[$metric] !== null) {
                    $entry[$metric][number_format($row[$metric], 2, '.', '')] = $row[$metric];
                }
            }

            unset($entry);
        }

        $resolved = [];

        foreach ($collected as $studentId => $assessments) {
            foreach ($assessments as $assessmentId => $entry) {
                foreach (['attendance', 'assignment'] as $metric) {
                    $conflict = $entry[$metric.'_conflict'] || count($entry[$metric]) > 1;
                    $resolved[$studentId][$assessmentId][$metric] = $conflict ? null : (array_values($entry[$metric])[0] ?? null);
                    $resolved[$studentId][$assessmentId][$metric.'_conflict'] = $conflict;
                }
            }
        }

        return new ResolvedMetrics($resolved);
    }
}
