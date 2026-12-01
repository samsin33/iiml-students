<?php

namespace App\Services\Analytics;

use App\Enums\RiskCategory;
use App\Models\StudentAssessmentResult;
use App\Models\StudentRiskScore;
use App\Services\Settings\SettingsService;

/**
 * KPIs and chart series for the dashboard, computed from the database for the applied filters.
 */
class DashboardService
{
    public function __construct(
        private readonly PerformanceDatasetLoader $loader,
        private readonly MetricResolver $metricResolver,
        private readonly SettingsService $settings,
        private readonly CorrelationService $correlations,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(AnalyticsFilters $filters): array
    {
        $settings = $this->settings->current();
        $base = ['has_data' => StudentAssessmentResult::query()->exists(), 'filtered_empty' => false, 'benchmark' => $settings->academicBenchmark];

        if (! $base['has_data']) {
            return $base;
        }

        $dataset = $this->loader->load($filters);

        if ($dataset->isEmpty()) {
            return ['filtered_empty' => true] + $base;
        }

        $studentIds = $dataset->studentIds();
        $snapshots = StudentRiskScore::query()
            ->whereIn('student_id', $studentIds)
            ->get(['student_id', 'risk_category', 'requires_attention'])
            ->keyBy('student_id');
        $metrics = $this->metricResolver->load($studentIds);
        $assessmentIds = array_keys($dataset->assessments());
        $attendance = array_values(array_filter(
            array_map(fn (int $studentId): ?float => $metrics->attendanceAverage($studentId, $assessmentIds), $studentIds),
            fn (?float $value): bool => $value !== null,
        ));

        $subjectAverages = $this->subjectAverages($dataset);
        $attendanceCorrelation = $this->correlations->fromDataset($dataset, $metrics)['attendance'];
        $attendanceCorrelation['threshold'] = $settings->attendanceThreshold;
        $attendanceCorrelation['points'] = array_map(fn (array $point): array => $point + [
            'risk_category' => $snapshots->get($point['student_id'])?->risk_category->value,
        ], $attendanceCorrelation['points']);

        return [
            'kpis' => [
                'total_students' => count($studentIds),
                'total_classes' => count($dataset->classes()),
                'total_subjects' => count($dataset->subjects()),
                'total_assessments' => count($assessmentIds),
                'total_results' => $dataset->count(),
                'average_performance' => StatisticsCalculator::round($dataset->cohortAverage()),
                'students_requiring_attention' => $snapshots->where('requires_attention', true)->count(),
                'high_risk_students' => $snapshots->where('risk_category', RiskCategory::High)->count(),
                'average_attendance' => StatisticsCalculator::round(StatisticsCalculator::mean($attendance)),
                'students_with_attendance' => count($attendance),
            ],
            'charts' => [
                'performance_distribution' => StatisticsCalculator::histogram($dataset->studentAverages()),
                'subject_averages' => $subjectAverages,
                'class_comparison' => $this->classComparison($dataset),
                'assessment_trend' => $this->assessmentTrend($dataset),
                'risk_distribution' => $this->riskDistribution($snapshots->pluck('risk_category')->all()),
                'attendance_vs_performance' => $attendanceCorrelation,
                'subject_gaps' => $this->subjectGaps($dataset, $settings->gapClassifier()),
                'subject_ranking' => $this->subjectRanking($subjectAverages, $settings->academicBenchmark),
            ],
        ] + $base;
    }

    /**
     * @return list<array{subject_id: int, subject: string, average: float, students: int, results: int}>
     */
    private function subjectAverages(PerformanceDataset $dataset): array
    {
        $subjects = [];

        foreach ($dataset->groupBy('subject_id') as $subjectId => $rows) {
            $subjects[] = [
                'subject_id' => (int) $subjectId,
                'subject' => $rows[0]['subject_name'],
                'average' => round((float) StatisticsCalculator::mean(array_column($rows, 'percentage')), 2),
                'students' => count(array_unique(array_column($rows, 'student_id'))),
                'results' => count($rows),
            ];
        }

        usort($subjects, fn (array $a, array $b): int => strnatcasecmp($a['subject'], $b['subject']));

        return $subjects;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function classComparison(PerformanceDataset $dataset): array
    {
        $classes = [];

        foreach ($dataset->groupBy('class_id') as $classId => $rows) {
            $classRows = new PerformanceDataset($rows);
            $classes[] = [
                'class_id' => (int) $classId,
                'class' => $rows[0]['class_name'],
                'average' => round((float) $classRows->cohortAverage(), 2),
                'students' => count($classRows->studentIds()),
                'subjects' => array_map(fn (float $average): float => round($average, 2), array_combine(
                    array_map(fn (int $subjectId): string => $classRows->subjects()[$subjectId], array_keys($classRows->meanBy('subject_id'))),
                    $classRows->meanBy('subject_id'),
                )),
            ];
        }

        usort($classes, fn (array $a, array $b): int => strnatcasecmp($a['class'], $b['class']));

        return $classes;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function assessmentTrend(PerformanceDataset $dataset): array
    {
        $byClass = [];

        foreach ($dataset->groupBy('class_id') as $rows) {
            foreach ((new PerformanceDataset($rows))->meanBy('assessment_id') as $assessmentId => $average) {
                $byClass[$assessmentId][$rows[0]['class_name']] = round($average, 2);
            }
        }

        return array_map(fn (array $point): array => [
            'assessment_id' => $point['assessment_id'],
            'label' => $point['label'],
            'date' => $point['date'],
            'average' => round($point['average'], 2),
            'by_class' => $byClass[$point['assessment_id']] ?? [],
        ], $dataset->assessmentSeries());
    }

    /**
     * @param  list<RiskCategory>  $categories
     * @return list<array{category: string, label: string, count: int}>
     */
    private function riskDistribution(array $categories): array
    {
        return array_map(fn (RiskCategory $category): array => [
            'category' => $category->value,
            'label' => $category->label(),
            'count' => count(array_filter($categories, fn (RiskCategory $value): bool => $value === $category)),
        ], RiskCategory::cases());
    }

    /**
     * Number of student–topic learning gaps per subject, by severity.
     *
     * @return list<array{subject_id: int, subject: string, low: int, moderate: int, high: int}>
     */
    private function subjectGaps(PerformanceDataset $dataset, GapSeverityClassifier $classifier): array
    {
        $topics = $dataset->topics();
        $counts = [];

        foreach ($dataset->subjects() as $subjectId => $subject) {
            $counts[$subjectId] = ['subject_id' => $subjectId, 'subject' => $subject, 'low' => 0, 'moderate' => 0, 'high' => 0];
        }

        foreach ($dataset->studentAveragesBy('topic_id') as $topicId => $studentAverages) {
            foreach ($studentAverages as $average) {
                $severity = $classifier->classify($average);

                if ($severity !== null) {
                    $counts[$topics[$topicId]['subject_id']][$severity->value]++;
                }
            }
        }

        return array_values($counts);
    }

    /**
     * @param  list<array{subject: string, average: float}>  $subjects
     * @return array{top: list<array<string, mixed>>, struggling: list<array<string, mixed>>}
     */
    private function subjectRanking(array $subjects, float $benchmark): array
    {
        usort($subjects, fn (array $a, array $b): int => $b['average'] <=> $a['average']);
        $ranked = array_map(fn (array $subject): array => [
            'subject_id' => $subject['subject_id'],
            'subject' => $subject['subject'],
            'average' => $subject['average'],
            'difference_from_benchmark' => round($subject['average'] - $benchmark, 2),
        ], $subjects);

        $topCount = min(3, (int) ceil(count($ranked) / 2));
        $strugglingCount = min(3, count($ranked) - $topCount);

        return [
            'top' => array_slice($ranked, 0, $topCount),
            'struggling' => $strugglingCount > 0 ? array_reverse(array_slice($ranked, -$strugglingCount)) : [],
        ];
    }
}
