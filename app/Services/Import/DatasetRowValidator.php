<?php

namespace App\Services\Import;

use App\Enums\ImportIssueType;
use App\Support\UntrustedText;

/**
 * Validates and normalises one dataset row.
 *
 * Invalid values are never corrected or coerced: the row is rejected with one issue per problem.
 * A blank optional metric is allowed and handled as a missing-value warning during consolidation.
 *
 * @phpstan-type RowIssue array{type: ImportIssueType, column: string|null, value: string|null, message: string}
 * @phpstan-type NormalizedRow array{student_code: string, student_name: string, class_name: string, subject: string, topic: string, assessment_name: string, assessment_date: string, score: float, max_score: float, score_percentage: float, attendance: float|null, assignment: float|null}
 */
class DatasetRowValidator
{
    private const LENGTH_LIMITS = [
        'student_id' => 50,
        'student_name' => 150,
        'class_name' => 100,
        'subject' => 100,
        'topic' => 150,
        'assessment_name' => 150,
    ];

    private const MAXIMUM_MARKS = 999999.99;

    /**
     * @param  array<string, string|null>  $values
     * @param  string  $today  the latest acceptable assessment date (Y-m-d)
     * @return array{errors: list<RowIssue>, data: NormalizedRow|null}
     */
    public function validate(array $values, string $today): array
    {
        $errors = [];
        $text = [];

        foreach (DatasetColumns::REQUIRED as $column) {
            $text[$column] = UntrustedText::clean($values[$column] ?? null);

            if ($text[$column] === '') {
                $errors[] = $this->issue(ImportIssueType::MissingValue, $column, null, sprintf('Required value "%s" is missing.', $column));
            }
        }

        foreach (self::LENGTH_LIMITS as $column => $limit) {
            if (mb_strlen($text[$column]) > $limit) {
                $errors[] = $this->issue(ImportIssueType::InvalidValue, $column, $text[$column], sprintf('"%s" must not exceed %d characters.', $column, $limit));
            }
        }

        if ($text['student_id'] !== '' && preg_match('/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/', $text['student_id']) !== 1) {
            $errors[] = $this->issue(ImportIssueType::InvalidValue, 'student_id', $text['student_id'], 'student_id may only contain letters, digits, ".", "_", "-" and "/", and must start with a letter or digit.');
        }

        if ($text['assessment_date'] !== '') {
            $dateError = $this->validateDate($text['assessment_date'], $today);

            if ($dateError !== null) {
                $errors[] = $this->issue(ImportIssueType::InvalidDate, 'assessment_date', $text['assessment_date'], $dateError);
            }
        }

        [$score, $scoreErrors] = $this->validateMarks('score', $text['score'], allowZero: true);
        [$maxScore, $maxScoreErrors] = $this->validateMarks('max_score', $text['max_score'], allowZero: false);
        array_push($errors, ...$scoreErrors, ...$maxScoreErrors);

        if ($score !== null && $maxScore !== null && $score > $maxScore) {
            $errors[] = $this->issue(
                ImportIssueType::ScoreExceedsMax,
                'score',
                $text['score'],
                sprintf('Score %s exceeds the maximum score %s. Invalid scores are not modified; correct the source data.', $text['score'], $text['max_score']),
            );
        }

        [$attendance, $attendanceErrors] = $this->validatePercentage('attendance_percentage', $values['attendance_percentage'] ?? null);
        [$assignment, $assignmentErrors] = $this->validatePercentage('assignment_completion_percentage', $values['assignment_completion_percentage'] ?? null);
        array_push($errors, ...$attendanceErrors, ...$assignmentErrors);

        if ($errors !== []) {
            return ['errors' => $errors, 'data' => null];
        }

        return [
            'errors' => [],
            'data' => [
                'student_code' => $text['student_id'],
                'student_name' => $text['student_name'],
                'class_name' => $text['class_name'],
                'subject' => $text['subject'],
                'topic' => $text['topic'],
                'assessment_name' => $text['assessment_name'],
                'assessment_date' => $text['assessment_date'],
                'score' => $score,
                'max_score' => $maxScore,
                'score_percentage' => round($score / $maxScore * 100, 2),
                'attendance' => $attendance,
                'assignment' => $assignment,
            ],
        ];
    }

    private function validateDate(string $value, string $today): ?string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1) {
            return sprintf('Date "%s" must use the YYYY-MM-DD format.', $value);
        }

        if (! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return sprintf('"%s" is not a valid calendar date.', $value);
        }

        if ((int) $parts[1] < 1900) {
            return sprintf('Date "%s" is not a plausible assessment date.', $value);
        }

        if ($value > $today) {
            return sprintf('Assessment date %s is in the future; results cannot exist yet.', $value);
        }

        return null;
    }

    /**
     * @return array{0: float|null, 1: list<RowIssue>}
     */
    private function validateMarks(string $column, string $raw, bool $allowZero): array
    {
        if ($raw === '') {
            return [null, []];
        }

        $number = $this->parseNumber($raw);

        if ($number === null) {
            return [null, [$this->issue(ImportIssueType::InvalidType, $column, $raw, sprintf('"%s" must be a number (use "." as the decimal separator); "%s" given.', $column, $raw))]];
        }

        if ($this->decimalPlaces($raw) > 2) {
            return [null, [$this->issue(ImportIssueType::InvalidValue, $column, $raw, sprintf('"%s" may have at most 2 decimal places.', $column))]];
        }

        if (! $allowZero && $number == 0.0) {
            return [null, [$this->issue(ImportIssueType::ZeroMaxScore, $column, $raw, 'Maximum score must be greater than zero (a percentage cannot be calculated from a zero maximum).')]];
        }

        if ($number < 0) {
            $message = $allowZero ? 'Score must be zero or greater.' : 'Maximum score must be greater than zero.';

            return [null, [$this->issue(ImportIssueType::InvalidScore, $column, $raw, $message)]];
        }

        if ($number > self::MAXIMUM_MARKS) {
            return [null, [$this->issue(ImportIssueType::InvalidScore, $column, $raw, sprintf('"%s" exceeds the supported maximum of %s.', $column, self::MAXIMUM_MARKS))]];
        }

        return [$number, []];
    }

    /**
     * @return array{0: float|null, 1: list<RowIssue>}
     */
    private function validatePercentage(string $column, ?string $raw): array
    {
        $value = UntrustedText::clean($raw);

        if ($value === '') {
            return [null, []];
        }

        $numeric = rtrim($value, ' %');
        $number = $this->parseNumber($numeric);

        if ($number === null) {
            return [null, [$this->issue(ImportIssueType::InvalidType, $column, $value, sprintf('"%s" must be a number between 0 and 100; "%s" given.', $column, $value))]];
        }

        if ($number < 0 || $number > 100) {
            return [null, [$this->issue(ImportIssueType::PercentageOutOfRange, $column, $value, sprintf('"%s" must be between 0 and 100; %s given.', $column, $value))]];
        }

        if ($this->decimalPlaces($numeric) > 2) {
            return [null, [$this->issue(ImportIssueType::InvalidValue, $column, $value, sprintf('"%s" may have at most 2 decimal places.', $column))]];
        }

        return [$number, []];
    }

    private function parseNumber(string $value): ?float
    {
        $value = trim($value);

        if (preg_match('/^[+-]?(\d+(\.\d*)?|\.\d+)$/', $value) !== 1) {
            return null;
        }

        return (float) $value;
    }

    private function decimalPlaces(string $value): int
    {
        $position = strpos($value, '.');

        return $position === false ? 0 : strlen(rtrim(substr($value, $position + 1), '0'));
    }

    /**
     * @return RowIssue
     */
    private function issue(ImportIssueType $type, ?string $column, ?string $value, string $message): array
    {
        return ['type' => $type, 'column' => $column, 'value' => $value, 'message' => $message];
    }
}
