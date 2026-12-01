<?php

namespace App\Services\Analytics;

use App\Enums\PerformanceTrend;
use App\Enums\RiskCategory;
use App\Models\StudentRiskScore;
use App\Services\Settings\SettingsService;

/**
 * Exploratory data analysis: descriptive statistics by subject, topic, class and assessment, plus trends.
 */
class PerformanceAnalyticsService
{
    public function __construct(
        private readonly PerformanceDatasetLoader $loader,
        private readonly SettingsService $settings,
        private readonly TrendClassifier $trendClassifier,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function overview(AnalyticsFilters $filters): array
    {
        $dataset = $this->loader->load($filters);

        return [
            'has_data' => ! $dataset->isEmpty(),
            'benchmark' => $this->settings->current()->academicBenchmark,
            'student_average_stats' => StatisticsCalculator::describeRounded($dataset->studentAverages()),
            'result_stats' => StatisticsCalculator::describeRounded($dataset->percentages()),
            'distribution' => StatisticsCalculator::histogram($dataset->studentAverages()),
            'by_subject' => $this->describeGroups($dataset, 'subject_id', 'subject_name'),
            'by_class' => $this->describeClasses($dataset),
            'by_assessment' => $this->describeAssessments($dataset),
            'by_topic' => $this->describeGroups($dataset, 'topic_id', 'topic_name', withSubject: true),
            'definitions' => [
                'result_level' => 'Statistics over individual topic-level score percentages (score ÷ max score × 100).',
                'student_level' => 'Statistics over student overall averages, so each student counts once.',
                'standard_deviation' => 'Sample standard deviation (n − 1); shown only when at least two values exist.',
                'quartiles' => 'Linear interpolation between closest ranks (same as Excel QUARTILE.INC).',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function subjects(AnalyticsFilters $filters): array
    {
        $dataset = $this->loader->load($filters);
        $classifier = $this->settings->current()->gapClassifier();
        $studentSubjectAverages = $dataset->studentAveragesBy('subject_id');
        $studentTopicAverages = $dataset->studentAveragesBy('topic_id');
        $subjects = [];

        foreach ($dataset->groupBy('subject_id') as $subjectId => $rows) {
            $subjectRows = new PerformanceDataset($rows);
            $topics = [];

            foreach ($subjectRows->groupBy('topic_id') as $topicId => $topicRows) {
                $topics[] = $this->summarise(
                    ['topic_id' => (int) $topicId, 'topic' => $topicRows[0]['topic_name']],
                    array_column($topicRows, 'percentage'),
                    $studentTopicAverages[$topicId] ?? [],
                    $classifier,
                );
            }

            usort($topics, fn (array $a, array $b): int => $a['mean'] <=> $b['mean']);

            $subjects[] = $this->summarise(
                ['subject_id' => (int) $subjectId, 'subject' => $rows[0]['subject_name']],
                array_column($rows, 'percentage'),
                $studentSubjectAverages[$subjectId] ?? [],
                $classifier,
            ) + ['topics' => $topics];
        }

        usort($subjects, fn (array $a, array $b): int => strnatcasecmp($a['subject'], $b['subject']));

        return [
            'has_data' => ! $dataset->isEmpty(),
            'benchmark' => $classifier->benchmark,
            'subjects' => $subjects,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function classes(AnalyticsFilters $filters): array
    {
        $dataset = $this->loader->load($filters);
        $snapshots = StudentRiskScore::query()
            ->whereIn('student_id', $dataset->studentIds())
            ->get(['student_id', 'risk_category', 'requires_attention'])
            ->keyBy('student_id');
        $classes = [];

        foreach ($dataset->groupBy('class_id') as $classId => $rows) {
            $classRows = new PerformanceDataset($rows);
            $studentIds = $classRows->studentIds();
            $classSnapshots = $snapshots->only($studentIds);
            $subjectAverages = [];

            foreach ($classRows->meanBy('subject_id') as $subjectId => $average) {
                $subjectAverages[$classRows->subjects()[$subjectId]] = round($average, 2);
            }

            $classes[] = [
                'class_id' => (int) $classId,
                'class' => $rows[0]['class_name'],
                'students' => count($studentIds),
                'stats' => StatisticsCalculator::describeRounded($classRows->studentAverages()),
                'subject_averages' => $subjectAverages,
                'risk' => array_combine(
                    array_map(fn (RiskCategory $category): string => $category->value, RiskCategory::cases()),
                    array_map(fn (RiskCategory $category): int => $classSnapshots->where('risk_category', $category)->count(), RiskCategory::cases()),
                ),
                'requiring_attention' => $classSnapshots->where('requires_attention', true)->count(),
            ];
        }

        usort($classes, fn (array $a, array $b): int => strnatcasecmp($a['class'], $b['class']));

        return [
            'has_data' => ! $dataset->isEmpty(),
            'benchmark' => $this->settings->current()->academicBenchmark,
            'subjects' => array_values($dataset->subjects()),
            'classes' => $classes,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function trends(AnalyticsFilters $filters): array
    {
        $dataset = $this->loader->load($filters);
        $bySubject = $this->seriesBy($dataset, 'subject_id', 'subject_name');
        $byClass = $this->seriesBy($dataset, 'class_id', 'class_name');
        $studentTrends = $this->studentTrends($dataset);

        $series = array_map(fn (array $point): array => [
            'assessment_id' => $point['assessment_id'],
            'label' => $point['label'],
            'date' => $point['date'],
            'average' => round($point['average'], 2),
            'by_subject' => $bySubject[$point['assessment_id']] ?? [],
            'by_class' => $byClass[$point['assessment_id']] ?? [],
        ], $dataset->assessmentSeries());

        $distribution = array_map(fn (PerformanceTrend $trend): array => [
            'trend' => $trend->value,
            'label' => $trend->label(),
            'count' => count(array_filter($studentTrends, fn (array $student): bool => $student['trend'] === $trend->value)),
        ], PerformanceTrend::cases());

        $ranked = array_values(array_filter($studentTrends, fn (array $student): bool => $student['total_change'] !== null));
        usort($ranked, fn (array $a, array $b): int => $b['total_change'] <=> $a['total_change']);

        return [
            'has_data' => ! $dataset->isEmpty(),
            'benchmark' => $this->settings->current()->academicBenchmark,
            'parameters' => config('analyzer.trend'),
            'series' => $series,
            'subjects' => array_values($dataset->subjects()),
            'classes' => array_values($dataset->classes()),
            'distribution' => $distribution,
            'improving_students' => array_slice(array_values(array_filter($ranked, fn (array $s): bool => $s['trend'] === PerformanceTrend::Improving->value)), 0, 10),
            'declining_students' => array_slice(array_reverse(array_values(array_filter($ranked, fn (array $s): bool => $s['trend'] === PerformanceTrend::Declining->value))), 0, 10),
            'areas' => $this->areaTrends($dataset),
            'note' => 'Trends describe past assessments only. No future performance is predicted.',
        ];
    }

    /**
     * Trend classification of each class × subject average across assessments ("improving and declining areas").
     *
     * @return list<array<string, mixed>>
     */
    public function areaTrends(PerformanceDataset $dataset): array
    {
        $areas = [];

        foreach ($dataset->groupBy('class_id') as $rows) {
            foreach ((new PerformanceDataset($rows))->groupBy('subject_id') as $subjectRows) {
                $series = (new PerformanceDataset($subjectRows))->assessmentSeries();
                $trend = $this->trendClassifier->classify(array_column($series, 'average'));

                $areas[] = [
                    'class' => $subjectRows[0]['class_name'],
                    'subject' => $subjectRows[0]['subject_name'],
                    'trend' => $trend['trend']->value,
                    'trend_label' => $trend['trend']->label(),
                    'total_change' => StatisticsCalculator::round($trend['total_change']),
                    'first_average' => round($series[0]['average'], 2),
                    'latest_average' => round($series[count($series) - 1]['average'], 2),
                    'assessments' => count($series),
                ];
            }
        }

        usort($areas, fn (array $a, array $b): int => ($a['total_change'] ?? 0) <=> ($b['total_change'] ?? 0));

        return $areas;
    }

    /**
     * Trend of each student's chronological assessment averages within the filtered scope.
     *
     * @return list<array{student_id: int, student_code: string, name: string, class_name: string, trend: string, total_change: float|null, first_average: float, latest_average: float}>
     */
    public function studentTrends(PerformanceDataset $dataset): array
    {
        $students = $dataset->students();
        $trends = [];

        foreach ($dataset->groupBy('student_id') as $studentId => $rows) {
            $series = (new PerformanceDataset($rows))->assessmentSeries();
            $trend = $this->trendClassifier->classify(array_column($series, 'average'));

            $trends[] = [
                'student_id' => (int) $studentId,
                'student_code' => $students[$studentId]['code'],
                'name' => $students[$studentId]['name'],
                'class_name' => $students[$studentId]['class_name'],
                'trend' => $trend['trend']->value,
                'total_change' => StatisticsCalculator::round($trend['total_change']),
                'first_average' => round($series[0]['average'], 2),
                'latest_average' => round($series[count($series) - 1]['average'], 2),
            ];
        }

        return $trends;
    }

    /**
     * @return array<int, array<string, float>> assessment_id => [group name => average]
     */
    private function seriesBy(PerformanceDataset $dataset, string $idColumn, string $nameColumn): array
    {
        $series = [];

        foreach ($dataset->groupBy($idColumn) as $rows) {
            foreach ((new PerformanceDataset($rows))->meanBy('assessment_id') as $assessmentId => $average) {
                $series[$assessmentId][$rows[0][$nameColumn]] = round($average, 2);
            }
        }

        return $series;
    }

    /**
     * @param  array<string, int|string>  $identity
     * @param  list<float>  $percentages
     * @param  array<int, float>  $studentAverages
     * @return array<string, mixed>
     */
    private function summarise(array $identity, array $percentages, array $studentAverages, GapSeverityClassifier $classifier): array
    {
        $stats = StatisticsCalculator::describeRounded($percentages);
        $belowBenchmark = count(array_filter($studentAverages, fn (float $average): bool => $average < $classifier->benchmark));

        return $identity + $stats + [
            'students' => count($studentAverages),
            'students_below_benchmark' => $belowBenchmark,
            'percent_below_benchmark' => $studentAverages === [] ? 0.0 : round($belowBenchmark / count($studentAverages) * 100, 1),
            'gap' => round($classifier->gap((float) $stats['mean']), 2),
            'severity' => $classifier->classify((float) $stats['mean'])?->value,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function describeGroups(PerformanceDataset $dataset, string $idColumn, string $nameColumn, bool $withSubject = false): array
    {
        $groups = [];

        foreach ($dataset->groupBy($idColumn) as $id => $rows) {
            $group = ['id' => (int) $id, 'name' => $rows[0][$nameColumn]];

            if ($withSubject) {
                $group['subject'] = $rows[0]['subject_name'];
            }

            $groups[] = $group + StatisticsCalculator::describeRounded(array_column($rows, 'percentage')) + [
                'students' => count(array_unique(array_column($rows, 'student_id'))),
            ];
        }

        usort($groups, fn (array $a, array $b): int => strnatcasecmp(($a['subject'] ?? '').$a['name'], ($b['subject'] ?? '').$b['name']));

        return $groups;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function describeClasses(PerformanceDataset $dataset): array
    {
        $classes = [];

        foreach ($dataset->groupBy('class_id') as $id => $rows) {
            $classes[] = ['id' => (int) $id, 'name' => $rows[0]['class_name']]
                + StatisticsCalculator::describeRounded((new PerformanceDataset($rows))->studentAverages())
                + ['students' => count(array_unique(array_column($rows, 'student_id')))];
        }

        usort($classes, fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));

        return $classes;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function describeAssessments(PerformanceDataset $dataset): array
    {
        $groups = $dataset->groupBy('assessment_id');

        return array_values(array_map(fn (array $assessment): array => [
            'id' => $assessment['id'],
            'name' => $assessment['name'],
            'label' => $assessment['label'],
            'date' => $assessment['date'],
        ] + StatisticsCalculator::describeRounded(array_column($groups[$assessment['id']], 'percentage')) + [
            'students' => count(array_unique(array_column($groups[$assessment['id']], 'student_id'))),
        ], $dataset->assessments()));
    }
}
