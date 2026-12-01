<?php

namespace App\Services\Import;

use App\Enums\ImportIssueSeverity;
use App\Enums\ImportIssueType;
use App\Support\UntrustedText;

/**
 * Consolidates attendance and assignment completion to one observation per student and assessment.
 *
 * The same value is usually repeated on every subject/topic row of a student's assessment. Repeated
 * rows are not separate observations. When the repeated values disagree, the metric is flagged as a
 * conflict and stored as unavailable: no value is chosen arbitrarily.
 *
 * @phpstan-type ConsolidatedMetric array{student_code: string, assessment_name: string, assessment_date: string, attendance: float|null, assignment: float|null, attendance_conflict: bool, assignment_conflict: bool, first_row: int}
 * @phpstan-type MetricIssue array{row_number: int|null, severity: ImportIssueSeverity, type: ImportIssueType, column: string|null, value: string|null, message: string}
 */
class MetricConsolidator
{
    private const METRICS = [
        'attendance' => 'attendance_percentage',
        'assignment' => 'assignment_completion_percentage',
    ];

    /**
     * @param  array<int, array{student_code: string, assessment_name: string, assessment_date: string, attendance: float|null, assignment: float|null}>  $rows  keyed by row number
     * @return array{metrics: array<string, ConsolidatedMetric>, issues: list<MetricIssue>, missing_value_warnings: int, conflicts: int}
     */
    public function consolidate(array $rows): array
    {
        $groups = [];

        foreach ($rows as $rowNumber => $row) {
            $key = self::groupKey($row['student_code'], $row['assessment_name'], $row['assessment_date']);
            $groups[$key]['row'] ??= $row + ['first_row' => $rowNumber];

            foreach (array_keys(self::METRICS) as $metric) {
                if ($row[$metric] !== null) {
                    $groups[$key][$metric][number_format($row[$metric], 2, '.', '')][] = $rowNumber;
                }
            }
        }

        $metrics = [];
        $issues = [];
        $missingWarnings = 0;
        $conflicts = 0;

        foreach ($groups as $key => $group) {
            $row = $group['row'];
            $consolidated = [
                'student_code' => $row['student_code'],
                'assessment_name' => $row['assessment_name'],
                'assessment_date' => $row['assessment_date'],
                'first_row' => $row['first_row'],
            ];

            foreach (self::METRICS as $metric => $column) {
                $values = $group[$metric] ?? [];
                $consolidated[$metric] = null;
                $consolidated[$metric.'_conflict'] = false;

                if ($values === []) {
                    $missingWarnings++;
                    $issues[] = [
                        'row_number' => $row['first_row'],
                        'severity' => ImportIssueSeverity::Warning,
                        'type' => ImportIssueType::MissingMetric,
                        'column' => $column,
                        'value' => null,
                        'message' => sprintf(
                            '%s was not provided for student %s in "%s" (%s). It is excluded from risk scoring rather than treated as zero.',
                            $column,
                            $row['student_code'],
                            $row['assessment_name'],
                            $row['assessment_date'],
                        ),
                    ];

                    continue;
                }

                if (count($values) > 1) {
                    $conflicts++;
                    $consolidated[$metric.'_conflict'] = true;
                    $issues[] = [
                        'row_number' => min(array_merge(...array_values($values))),
                        'severity' => ImportIssueSeverity::Warning,
                        'type' => ImportIssueType::MetricConflict,
                        'column' => $column,
                        'value' => implode(' / ', array_keys($values)),
                        'message' => sprintf(
                            'Inconsistent %s for student %s in "%s" (%s): %s. No value was chosen; this metric is treated as unavailable for this assessment.',
                            $column,
                            $row['student_code'],
                            $row['assessment_name'],
                            $row['assessment_date'],
                            $this->describeValues($values),
                        ),
                    ];

                    continue;
                }

                $consolidated[$metric] = (float) array_key_first($values);
            }

            $metrics[$key] = $consolidated;
        }

        return ['metrics' => $metrics, 'issues' => $issues, 'missing_value_warnings' => $missingWarnings, 'conflicts' => $conflicts];
    }

    public static function groupKey(string $studentCode, string $assessmentName, string $assessmentDate): string
    {
        return UntrustedText::key($studentCode).'|'.UntrustedText::key($assessmentName).'|'.$assessmentDate;
    }

    /**
     * @param  array<string, list<int>>  $values
     */
    private function describeValues(array $values): string
    {
        $parts = [];

        foreach ($values as $value => $rowNumbers) {
            $parts[] = sprintf('%s (row%s %s)', rtrim(rtrim($value, '0'), '.'), count($rowNumbers) > 1 ? 's' : '', implode(', ', $rowNumbers));
        }

        return implode('; ', $parts);
    }
}
