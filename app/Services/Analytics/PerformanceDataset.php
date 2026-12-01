<?php

namespace App\Services\Analytics;

/**
 * In-memory, filtered set of topic-level results with the grouping helpers used by analytics services.
 *
 * Averaging conventions (documented in DATA_SCIENCE_METHODOLOGY.md):
 *  - subject, topic and assessment averages are means of row-level score percentages;
 *  - a student's overall average is the mean of that student's row-level percentages;
 *  - class and cohort averages are means of student averages, so each student counts equally.
 *
 * @phpstan-type ResultRow array{student_id: int, student_code: string, student_name: string, class_id: int, class_name: string, subject_id: int, subject_name: string, topic_id: int, topic_name: string, assessment_id: int, assessment_name: string, assessment_date: string, score: float, max_score: float, percentage: float}
 */
final class PerformanceDataset
{
    /** @var array<int, float>|null */
    private ?array $studentAverageCache = null;

    /**
     * @param  list<ResultRow>  $rows  ordered chronologically by assessment
     */
    public function __construct(private readonly array $rows) {}

    /**
     * @return list<ResultRow>
     */
    public function rows(): array
    {
        return $this->rows;
    }

    public function isEmpty(): bool
    {
        return $this->rows === [];
    }

    public function count(): int
    {
        return count($this->rows);
    }

    /**
     * @return list<float>
     */
    public function percentages(): array
    {
        return array_column($this->rows, 'percentage');
    }

    /**
     * @param  callable(array): bool  $callback
     */
    public function filter(callable $callback): self
    {
        return new self(array_values(array_filter($this->rows, $callback)));
    }

    public function forStudent(int $studentId): self
    {
        return $this->filter(fn (array $row): bool => $row['student_id'] === $studentId);
    }

    /**
     * Rows grouped by a column value, preserving chronological order within each group.
     *
     * @return array<int|string, list<ResultRow>>
     */
    public function groupBy(string $column): array
    {
        $groups = [];

        foreach ($this->rows as $row) {
            $groups[$row[$column]][] = $row;
        }

        return $groups;
    }

    /**
     * Mean row-level percentage per group.
     *
     * @return array<int|string, float>
     */
    public function meanBy(string $column): array
    {
        return array_map(
            fn (array $rows): float => (float) StatisticsCalculator::mean(array_column($rows, 'percentage')),
            $this->groupBy($column),
        );
    }

    /**
     * Each student's overall average (mean of their row-level percentages).
     *
     * @return array<int, float>
     */
    public function studentAverages(): array
    {
        return $this->studentAverageCache ??= $this->meanBy('student_id');
    }

    /**
     * Mean of student averages (each student weighted equally).
     */
    public function cohortAverage(): ?float
    {
        return StatisticsCalculator::mean($this->studentAverages());
    }

    /**
     * Per-student averages for each value of a column, e.g. each student's average per topic.
     *
     * @return array<int|string, array<int, float>> column value => [student_id => average]
     */
    public function studentAveragesBy(string $column): array
    {
        $sums = [];

        foreach ($this->rows as $row) {
            $sums[$row[$column]][$row['student_id']][] = $row['percentage'];
        }

        return array_map(
            fn (array $students): array => array_map(fn (array $values): float => array_sum($values) / count($values), $students),
            $sums,
        );
    }

    /**
     * @return array<int, array{id: int, code: string, name: string, class_id: int, class_name: string}>
     */
    public function students(): array
    {
        $students = [];

        foreach ($this->rows as $row) {
            $students[$row['student_id']] ??= [
                'id' => $row['student_id'],
                'code' => $row['student_code'],
                'name' => $row['student_name'],
                'class_id' => $row['class_id'],
                'class_name' => $row['class_name'],
            ];
        }

        return $students;
    }

    /**
     * @return list<int>
     */
    public function studentIds(): array
    {
        return array_keys($this->students());
    }

    /**
     * @return array<int, string>
     */
    public function classes(): array
    {
        return $this->distinct('class_id', 'class_name');
    }

    /**
     * @return array<int, string>
     */
    public function subjects(): array
    {
        return $this->distinct('subject_id', 'subject_name');
    }

    /**
     * @return array<int, array{id: int, name: string, subject_id: int, subject_name: string}>
     */
    public function topics(): array
    {
        $topics = [];

        foreach ($this->rows as $row) {
            $topics[$row['topic_id']] ??= [
                'id' => $row['topic_id'],
                'name' => $row['topic_name'],
                'subject_id' => $row['subject_id'],
                'subject_name' => $row['subject_name'],
            ];
        }

        return $topics;
    }

    /**
     * Assessments in chronological order (date, then id).
     *
     * @return array<int, array{id: int, name: string, date: string, label: string}>
     */
    public function assessments(): array
    {
        $assessments = [];

        foreach ($this->rows as $row) {
            $assessments[$row['assessment_id']] ??= [
                'id' => $row['assessment_id'],
                'name' => $row['assessment_name'],
                'date' => $row['assessment_date'],
                'label' => $row['assessment_name'],
            ];
        }

        uasort($assessments, fn (array $a, array $b): int => [$a['date'], $a['id']] <=> [$b['date'], $b['id']]);

        $nameCounts = array_count_values(array_column($assessments, 'name'));

        foreach ($assessments as $id => $assessment) {
            if ($nameCounts[$assessment['name']] > 1) {
                $assessments[$id]['label'] = sprintf('%s (%s)', $assessment['name'], $assessment['date']);
            }
        }

        return $assessments;
    }

    /**
     * Chronological series of the mean row-level percentage per assessment.
     *
     * @return list<array{assessment_id: int, name: string, label: string, date: string, average: float}>
     */
    public function assessmentSeries(): array
    {
        $means = $this->meanBy('assessment_id');
        $series = [];

        foreach ($this->assessments() as $id => $assessment) {
            if (isset($means[$id])) {
                $series[] = [
                    'assessment_id' => $id,
                    'name' => $assessment['name'],
                    'label' => $assessment['label'],
                    'date' => $assessment['date'],
                    'average' => $means[$id],
                ];
            }
        }

        return $series;
    }

    /**
     * @return array<int, string>
     */
    private function distinct(string $idColumn, string $nameColumn): array
    {
        $values = [];

        foreach ($this->rows as $row) {
            $values[$row[$idColumn]] ??= $row[$nameColumn];
        }

        asort($values, SORT_NATURAL | SORT_FLAG_CASE);

        return $values;
    }
}
