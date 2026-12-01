<?php

namespace App\Services\Analytics;

use App\Enums\GapSeverity;
use App\Services\Settings\SettingsService;

/**
 * Identifies learning gaps against the configured academic benchmark.
 *
 * A gap is observed performance below the benchmark. It shows *where* support may be needed;
 * low marks alone do not identify *why*.
 */
class LearningGapService
{
    public const CAVEAT = 'Learning gaps show where observed performance is below the configured benchmark. Low marks alone do not identify the cause (prior knowledge, attendance, assessment design, language, wellbeing or other factors); teacher judgement is required before acting.';

    private const DECLINE_THRESHOLD = 10.0;

    private const BELOW_CLASS_THRESHOLD = 10.0;

    public function __construct(
        private readonly PerformanceDatasetLoader $loader,
        private readonly SettingsService $settings,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function analyze(AnalyticsFilters $filters, ?GapSeverity $severity = null, int $page = 1, int $perPage = 25): array
    {
        $dataset = $this->loader->load($filters);
        $classifier = $this->settings->current()->gapClassifier();
        $studentGaps = $this->studentGaps($dataset, $classifier);
        $listed = $severity === null
            ? $studentGaps
            : array_values(array_filter($studentGaps, fn (array $gap): bool => $gap['severity'] === $severity->value));
        $topicGaps = $this->cohortGaps($dataset, 'topic_id', $classifier);
        $lastPage = max(1, (int) ceil(count($listed) / $perPage));
        $page = min(max(1, $page), $lastPage);

        return [
            'has_data' => ! $dataset->isEmpty(),
            'benchmark' => $classifier->benchmark,
            'bands' => $classifier->bands(),
            'summary' => [
                'total_gaps' => count($studentGaps),
                'by_severity' => [
                    GapSeverity::Low->value => count(array_filter($studentGaps, fn (array $gap): bool => $gap['severity'] === GapSeverity::Low->value)),
                    GapSeverity::Moderate->value => count(array_filter($studentGaps, fn (array $gap): bool => $gap['severity'] === GapSeverity::Moderate->value)),
                    GapSeverity::High->value => count(array_filter($studentGaps, fn (array $gap): bool => $gap['severity'] === GapSeverity::High->value)),
                ],
                'students_assessed' => count($dataset->studentIds()),
                'students_with_gaps' => count(array_unique(array_column($studentGaps, 'student_id'))),
                'topics_below_benchmark' => count(array_filter($topicGaps, fn (array $topic): bool => $topic['severity'] !== null)),
                'topics_assessed' => count($topicGaps),
            ],
            'topic_gaps' => $topicGaps,
            'subject_gaps' => $this->cohortGaps($dataset, 'subject_id', $classifier),
            'subject_severity' => $this->severityBySubject($dataset, $studentGaps),
            'improvement_opportunities' => $this->improvementOpportunities($studentGaps),
            'below_class_average' => $this->belowClassAverage($dataset),
            'declines' => $this->declines($dataset),
            'student_gaps' => [
                'data' => array_slice($listed, ($page - 1) * $perPage, $perPage),
                'meta' => ['current_page' => $page, 'per_page' => $perPage, 'total' => count($listed), 'last_page' => $lastPage],
            ],
            'caveat' => self::CAVEAT,
        ];
    }

    /**
     * Student × topic gaps, most severe first.
     *
     * @return list<array<string, mixed>>
     */
    public function studentGaps(PerformanceDataset $dataset, GapSeverityClassifier $classifier): array
    {
        $students = $dataset->students();
        $assessments = $dataset->assessments();
        $byStudentTopic = [];

        foreach ($dataset->rows() as $row) {
            $byStudentTopic[$row['student_id']][$row['topic_id']][] = $row;
        }

        $classTopicAverages = $this->classAverages($dataset, 'topic_id');
        $gaps = [];

        foreach ($byStudentTopic as $studentId => $topics) {
            foreach ($topics as $topicId => $rows) {
                $average = (float) StatisticsCalculator::mean(array_column($rows, 'percentage'));
                $severity = $classifier->classify($average);

                if ($severity === null) {
                    continue;
                }

                $classId = $students[$studentId]['class_id'];
                $classAverage = $classTopicAverages[$classId][$topicId] ?? null;
                $history = array_map(fn (array $row): array => [
                    'assessment' => $assessments[$row['assessment_id']]['label'],
                    'date' => $row['assessment_date'],
                    'percentage' => round($row['percentage'], 2),
                ], $rows);

                $gaps[] = [
                    'student_id' => $studentId,
                    'student_code' => $students[$studentId]['code'],
                    'student_name' => $students[$studentId]['name'],
                    'class_name' => $students[$studentId]['class_name'],
                    'subject_id' => $rows[0]['subject_id'],
                    'subject' => $rows[0]['subject_name'],
                    'topic_id' => $topicId,
                    'topic' => $rows[0]['topic_name'],
                    'score_percentage' => round($average, 2),
                    'benchmark' => $classifier->benchmark,
                    'class_average' => StatisticsCalculator::round($classAverage),
                    'gap' => round($classifier->gap($average), 2),
                    'severity' => $severity->value,
                    'severity_label' => $severity->label(),
                    'assessments' => $history,
                    'evidence' => sprintf(
                        'Topic average %.1f%% across %d assessment(s) (%s)%s; benchmark %.0f%%.',
                        $average,
                        count($rows),
                        implode(', ', array_map(fn (array $item): string => sprintf('%s: %.1f%%', $item['assessment'], $item['percentage']), $history)),
                        $classAverage === null ? '' : sprintf('; class average %.1f%%', $classAverage),
                        $classifier->benchmark,
                    ),
                ];
            }
        }

        usort($gaps, fn (array $a, array $b): int => [GapSeverity::from($b['severity'])->rank(), $b['gap'], $a['student_name']] <=> [GapSeverity::from($a['severity'])->rank(), $a['gap'], $b['student_name']]);

        return $gaps;
    }

    /**
     * Mean of student averages per class for each value of a column.
     *
     * @return array<int, array<int, float>> class_id => [column value => average]
     */
    public function classAverages(PerformanceDataset $dataset, string $column): array
    {
        $averages = [];

        foreach ($dataset->groupBy('class_id') as $classId => $rows) {
            foreach ((new PerformanceDataset($rows))->studentAveragesBy($column) as $value => $studentAverages) {
                $averages[$classId][$value] = (float) StatisticsCalculator::mean($studentAverages);
            }
        }

        return $averages;
    }

    /**
     * Cohort-level gaps for each topic or subject, weakest first.
     *
     * @return list<array<string, mixed>>
     */
    private function cohortGaps(PerformanceDataset $dataset, string $column, GapSeverityClassifier $classifier): array
    {
        $studentAverages = $dataset->studentAveragesBy($column);
        $groups = [];

        foreach ($dataset->groupBy($column) as $id => $rows) {
            $average = (float) StatisticsCalculator::mean(array_column($rows, 'percentage'));
            $students = $studentAverages[$id] ?? [];
            $below = count(array_filter($students, fn (float $value): bool => $value < $classifier->benchmark));
            $severity = $classifier->classify($average);

            $groups[] = [
                'id' => (int) $id,
                'subject' => $rows[0]['subject_name'],
                'topic' => $column === 'topic_id' ? $rows[0]['topic_name'] : null,
                'average' => round($average, 2),
                'median' => StatisticsCalculator::round(StatisticsCalculator::median(array_column($rows, 'percentage'))),
                'gap' => round($classifier->gap($average), 2),
                'severity' => $severity?->value,
                'students_assessed' => count($students),
                'students_below_benchmark' => $below,
                'percent_below_benchmark' => $students === [] ? 0.0 : round($below / count($students) * 100, 1),
            ];
        }

        usort($groups, fn (array $a, array $b): int => $a['average'] <=> $b['average']);

        return $groups;
    }

    /**
     * Number of student–topic gaps per subject and severity (every subject in scope, including those without gaps).
     *
     * @param  list<array<string, mixed>>  $studentGaps
     * @return list<array{subject_id: int, subject: string, low: int, moderate: int, high: int}>
     */
    private function severityBySubject(PerformanceDataset $dataset, array $studentGaps): array
    {
        $counts = [];

        foreach ($dataset->subjects() as $subjectId => $subject) {
            $counts[$subjectId] = ['subject_id' => $subjectId, 'subject' => $subject, 'low' => 0, 'moderate' => 0, 'high' => 0];
        }

        foreach ($studentGaps as $gap) {
            $counts[$gap['subject_id']][$gap['severity']]++;
        }

        return array_values($counts);
    }

    /**
     * Gaps in the Low band (closest to the benchmark): likely quickest wins.
     *
     * @param  list<array<string, mixed>>  $studentGaps
     * @return list<array<string, mixed>>
     */
    private function improvementOpportunities(array $studentGaps): array
    {
        $low = array_values(array_filter($studentGaps, fn (array $gap): bool => $gap['severity'] === GapSeverity::Low->value));
        usort($low, fn (array $a, array $b): int => $a['gap'] <=> $b['gap']);

        return array_map(fn (array $gap): array => array_intersect_key($gap, array_flip([
            'student_id', 'student_code', 'student_name', 'class_name', 'subject', 'topic', 'score_percentage', 'gap',
        ])), array_slice($low, 0, 15));
    }

    /**
     * Student subject averages at least 10 pp below their class's average in that subject.
     *
     * @return list<array<string, mixed>>
     */
    private function belowClassAverage(PerformanceDataset $dataset): array
    {
        $students = $dataset->students();
        $classAverages = $this->classAverages($dataset, 'subject_id');
        $subjects = $dataset->subjects();
        $flagged = [];

        foreach ($dataset->studentAveragesBy('subject_id') as $subjectId => $studentAverages) {
            foreach ($studentAverages as $studentId => $average) {
                $classAverage = $classAverages[$students[$studentId]['class_id']][$subjectId] ?? null;

                if ($classAverage === null || $average - $classAverage > -self::BELOW_CLASS_THRESHOLD) {
                    continue;
                }

                $flagged[] = [
                    'student_id' => $studentId,
                    'student_code' => $students[$studentId]['code'],
                    'student_name' => $students[$studentId]['name'],
                    'class_name' => $students[$studentId]['class_name'],
                    'subject' => $subjects[$subjectId],
                    'student_average' => round($average, 2),
                    'class_average' => round($classAverage, 2),
                    'difference' => round($average - $classAverage, 2),
                ];
            }
        }

        usort($flagged, fn (array $a, array $b): int => $a['difference'] <=> $b['difference']);

        return array_slice($flagged, 0, 20);
    }

    /**
     * Subjects where a student's latest assessment average is at least 10 pp below their first.
     *
     * @return list<array<string, mixed>>
     */
    private function declines(PerformanceDataset $dataset): array
    {
        $students = $dataset->students();
        $declines = [];

        foreach ($dataset->groupBy('student_id') as $studentId => $rows) {
            foreach ((new PerformanceDataset($rows))->groupBy('subject_id') as $subjectRows) {
                $series = (new PerformanceDataset($subjectRows))->assessmentSeries();

                if (count($series) < 2) {
                    continue;
                }

                $first = $series[0];
                $latest = $series[count($series) - 1];
                $change = $latest['average'] - $first['average'];

                if ($change > -self::DECLINE_THRESHOLD) {
                    continue;
                }

                $declines[] = [
                    'student_id' => (int) $studentId,
                    'student_code' => $students[$studentId]['code'],
                    'student_name' => $students[$studentId]['name'],
                    'class_name' => $students[$studentId]['class_name'],
                    'subject' => $subjectRows[0]['subject_name'],
                    'from_assessment' => $first['label'],
                    'from_average' => round($first['average'], 2),
                    'to_assessment' => $latest['label'],
                    'to_average' => round($latest['average'], 2),
                    'change' => round($change, 2),
                ];
            }
        }

        usort($declines, fn (array $a, array $b): int => $a['change'] <=> $b['change']);

        return array_slice($declines, 0, 20);
    }
}
