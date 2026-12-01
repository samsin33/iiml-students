<?php

namespace App\Services\Import;

/**
 * The dataset format: one row = one student's result for one topic in one assessment.
 */
final class DatasetColumns
{
    public const REQUIRED = [
        'student_id',
        'student_name',
        'class_name',
        'subject',
        'topic',
        'assessment_name',
        'assessment_date',
        'score',
        'max_score',
    ];

    public const OPTIONAL = [
        'attendance_percentage',
        'assignment_completion_percentage',
    ];

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [...self::REQUIRED, ...self::OPTIONAL];
    }

    /**
     * Column definitions for documentation and the upload page.
     *
     * @return list<array{name: string, required: bool, description: string}>
     */
    public static function definitions(): array
    {
        $descriptions = [
            'student_id' => 'Unique student identifier (letters, digits, . _ - /; max 50 characters).',
            'student_name' => 'Student name.',
            'class_name' => 'Class or section, e.g. "Grade 10-A".',
            'subject' => 'Academic subject.',
            'topic' => 'Topic or chapter within the subject.',
            'assessment_name' => 'Assessment name, e.g. "Unit Test 1".',
            'assessment_date' => 'Assessment date in YYYY-MM-DD format (not in the future).',
            'score' => 'Marks obtained (≥ 0, at most 2 decimals, not above max_score).',
            'max_score' => 'Maximum marks (> 0).',
            'attendance_percentage' => 'Optional. Attendance 0–100 for this assessment period; repeated on each row of the same student and assessment.',
            'assignment_completion_percentage' => 'Optional. Assignment completion 0–100; repeated on each row of the same student and assessment.',
        ];

        return array_map(fn (string $column): array => [
            'name' => $column,
            'required' => in_array($column, self::REQUIRED, true),
            'description' => $descriptions[$column],
        ], self::all());
    }

    /**
     * Normalise a header cell: "Student ID" → "student_id".
     */
    public static function normalizeHeader(mixed $header): string
    {
        $normalized = mb_strtolower(trim((string) $header));
        $normalized = preg_replace('/^\x{FEFF}/u', '', $normalized) ?? $normalized;
        $normalized = preg_replace('/[^a-z0-9]+/', '_', $normalized) ?? $normalized;

        return trim($normalized, '_');
    }
}
