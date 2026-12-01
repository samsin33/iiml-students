<?php

namespace App\Services\AI;

use App\Enums\RiskCategory;
use App\Models\SchoolClass;
use App\Models\StudentRiskScore;
use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\MetricResolver;
use App\Services\Analytics\PerformanceAnalyticsService;
use App\Services\Analytics\PerformanceDataset;
use App\Services\Analytics\PerformanceDatasetLoader;
use App\Services\Analytics\StatisticsCalculator;
use App\Services\Analytics\TrendClassifier;
use App\Services\Settings\SettingsService;
use App\Support\UntrustedText;
use Illuminate\Support\Collection;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Builds aggregated, anonymised analytics for class-level or institution-level AI insights.
 *
 * Only aggregates are sent. Students who may need review appear as L01, L02, … references; the
 * mapping back to real students stays on the server.
 */
class GroupAiPayloadBuilder
{
    public function __construct(
        private readonly PerformanceDatasetLoader $loader,
        private readonly MetricResolver $metricResolver,
        private readonly SettingsService $settings,
        private readonly TrendClassifier $trendClassifier,
        private readonly PerformanceAnalyticsService $performance,
    ) {}

    public function build(?SchoolClass $class): GroundingContext
    {
        $dataset = $this->loader->load(new AnalyticsFilters(classId: $class?->id));

        if ($dataset->isEmpty()) {
            throw new UnprocessableEntityHttpException('There is no performance data to analyse yet. Import a dataset first.');
        }

        $settings = $this->settings->current();
        $classifier = $settings->gapClassifier();
        $benchmark = $settings->academicBenchmark;
        $studentIds = $dataset->studentIds();
        $snapshots = StudentRiskScore::query()
            ->with('student:id,student_code,name')
            ->whereIn('student_id', $studentIds)
            ->orderByDesc('risk_score')
            ->orderBy('student_id')
            ->get();
        $metrics = $this->metricResolver->load($studentIds);
        $assessmentIds = array_keys($dataset->assessments());
        $attendance = array_values(array_filter(array_map(
            fn (int $id): ?float => $metrics->attendanceAverage($id, $assessmentIds),
            $studentIds,
        ), fn (?float $value): bool => $value !== null));

        $subjects = [];
        $subjectPayload = [];
        $studentSubjectAverages = $dataset->studentAveragesBy('subject_id');

        foreach ($dataset->groupBy('subject_id') as $subjectId => $rows) {
            $name = UntrustedText::forPrompt($rows[0]['subject_name']);
            $average = (float) StatisticsCalculator::mean(array_column($rows, 'percentage'));
            $studentAverages = $studentSubjectAverages[$subjectId] ?? [];
            $below = count(array_filter($studentAverages, fn (float $value): bool => $value < $benchmark));
            $trend = $this->trendClassifier->classify(array_column((new PerformanceDataset($rows))->assessmentSeries(), 'average'));
            $subjects[UntrustedText::key($name)] = ['name' => $name, 'average' => round($average, 2)];
            $subjectPayload[] = [
                'subject' => $name,
                'average_percentage' => round($average, 2),
                'gap_to_benchmark_pp' => round($classifier->gap($average), 2),
                'severity' => $classifier->classify($average)?->label(),
                'students_below_benchmark' => $below,
                'percent_students_below_benchmark' => $studentAverages === [] ? 0.0 : round($below / count($studentAverages) * 100, 1),
                'trend' => $trend['trend']->label(),
                'total_change_pp' => StatisticsCalculator::round($trend['total_change']),
            ];
        }

        $topics = [];
        $topicPayload = [];
        $studentTopicAverages = $dataset->studentAveragesBy('topic_id');

        foreach ($dataset->groupBy('topic_id') as $topicId => $rows) {
            $subjectName = UntrustedText::forPrompt($rows[0]['subject_name']);
            $topicName = UntrustedText::forPrompt($rows[0]['topic_name']);
            $average = (float) StatisticsCalculator::mean(array_column($rows, 'percentage'));
            $studentAverages = $studentTopicAverages[$topicId] ?? [];
            $below = count(array_filter($studentAverages, fn (float $value): bool => $value < $benchmark));
            $topics[UntrustedText::key($subjectName).'|'.UntrustedText::key($topicName)] = [
                'subject' => $subjectName,
                'topic' => $topicName,
                'average' => round($average, 2),
                'class_average' => null,
            ];
            $topicPayload[] = [
                'subject' => $subjectName,
                'topic' => $topicName,
                'average_percentage' => round($average, 2),
                'gap_to_benchmark_pp' => round($classifier->gap($average), 2),
                'severity' => $classifier->classify($average)?->label(),
                'percent_students_below_benchmark' => $studentAverages === [] ? 0.0 : round($below / count($studentAverages) * 100, 1),
            ];
        }

        usort($topicPayload, fn (array $a, array $b): int => $a['average_percentage'] <=> $b['average_percentage']);

        $learners = [];
        $reviewPayload = [];
        $limit = (int) config('analyzer.ai.max_students_for_review');

        foreach ($snapshots->where('requires_attention', true)->take($limit)->values() as $index => $snapshot) {
            $reference = sprintf('L%02d', $index + 1);
            $learners[$reference] = [
                'student_id' => $snapshot->student_id,
                'student_code' => $snapshot->student->student_code,
                'student_name' => $snapshot->student->name,
            ];
            $reviewPayload[] = [
                'learner_ref' => $reference,
                'overall_average_percentage' => $snapshot->overall_average,
                'risk_category' => $snapshot->risk_category->label(),
                'risk_score' => $snapshot->risk_score,
                'trend' => $snapshot->trend->label(),
                'high_severity_gap_topics' => $snapshot->high_gap_count,
                'reasons' => $snapshot->attention_reasons ?? [],
            ];
        }

        $studentAverages = $dataset->studentAverages();
        $belowBenchmark = count(array_filter($studentAverages, fn (float $value): bool => $value < $benchmark));
        $requiringAttention = $snapshots->where('requires_attention', true)->count();
        $riskCounts = array_combine(
            array_map(fn (RiskCategory $category): string => $category->label(), RiskCategory::cases()),
            array_map(fn (RiskCategory $category): int => $snapshots->where('risk_category', $category)->count(), RiskCategory::cases()),
        );
        $payload = [
            'scope' => $class === null ? 'institution' : 'class',
            'group_label' => $class === null ? 'All classes' : UntrustedText::forPrompt($class->name),
            'benchmarks' => [
                'academic_benchmark' => $benchmark,
                'attendance_threshold' => $settings->attendanceThreshold,
                'assignment_threshold' => $settings->assignmentThreshold,
                'gap_bands' => ['low_min' => $settings->gapLowMinimum, 'moderate_min' => $settings->gapModerateMinimum],
            ],
            'overview' => [
                'students' => count($studentIds),
                'assessments' => count($assessmentIds),
                'average_percentage' => StatisticsCalculator::round($dataset->cohortAverage()),
                'median_percentage' => StatisticsCalculator::round(StatisticsCalculator::median($studentAverages)),
                'students_below_benchmark' => $belowBenchmark,
                'percent_students_below_benchmark' => $this->share($belowBenchmark, count($studentIds)),
                'students_requiring_attention' => $requiringAttention,
                'percent_students_requiring_attention' => $this->share($requiringAttention, count($studentIds)),
                'risk_distribution' => $riskCounts,
                'risk_distribution_percent' => array_map(fn (int $count): float => $this->share($count, count($studentIds)), $riskCounts),
                'average_attendance_percentage' => StatisticsCalculator::round(StatisticsCalculator::mean($attendance)),
            ],
            'subjects' => $subjectPayload,
            'weakest_topics' => array_slice($topicPayload, 0, 8),
            'assessment_trend' => array_map(fn (array $point): array => [
                'assessment' => UntrustedText::forPrompt($point['label']),
                'date' => $point['date'],
                'average_percentage' => round($point['average'], 2),
            ], $dataset->assessmentSeries()),
            'area_trends' => array_map(fn (array $area): array => [
                'area' => UntrustedText::forPrompt($area['class'].' – '.$area['subject']),
                'trend' => $area['trend_label'],
                'total_change_pp' => $area['total_change'],
            ], array_values(array_filter(
                $this->performance->areaTrends($dataset),
                fn (array $area): bool => in_array($area['trend'], ['improving', 'declining'], true),
            ))),
            'students_for_review' => $reviewPayload,
            'data_limitations' => $this->limitations($dataset, count($attendance), count($studentIds)),
        ];

        if ($class === null) {
            $payload['classes'] = $this->classes($dataset, $snapshots);
        }

        return new GroundingContext($payload, $subjects, $topics, $classifier, $learners);
    }

    /**
     * Percentage of a whole, rounded to one decimal (0 when the whole is empty).
     */
    private function share(int $part, int $whole): float
    {
        return $whole === 0 ? 0.0 : round($part / $whole * 100, 1);
    }

    /**
     * @param  Collection<int, StudentRiskScore>  $snapshots
     * @return list<array<string, mixed>>
     */
    private function classes(PerformanceDataset $dataset, $snapshots): array
    {
        $classes = [];

        foreach ($dataset->groupBy('class_id') as $rows) {
            $classRows = new PerformanceDataset($rows);
            $studentIds = $classRows->studentIds();
            $classSnapshots = $snapshots->whereIn('student_id', $studentIds);
            $classes[] = [
                'class' => UntrustedText::forPrompt($rows[0]['class_name']),
                'students' => count($studentIds),
                'average_percentage' => StatisticsCalculator::round($classRows->cohortAverage()),
                'students_requiring_attention' => $classSnapshots->where('requires_attention', true)->count(),
                'high_risk_students' => $classSnapshots->where('risk_category', RiskCategory::High)->count(),
            ];
        }

        return $classes;
    }

    /**
     * @return list<string>
     */
    private function limitations(PerformanceDataset $dataset, int $studentsWithAttendance, int $students): array
    {
        $assessments = $dataset->assessments();
        $first = reset($assessments);
        $last = end($assessments);
        $limitations = [sprintf('Analysis covers %d assessment(s) from %s to %s.', count($assessments), $first['date'], $last['date'])];

        if (count($assessments) < (int) config('analyzer.trend.min_assessments')) {
            $limitations[] = 'Too few assessments to describe trends reliably.';
        }

        if ($studentsWithAttendance < $students) {
            $limitations[] = sprintf('Attendance data is available for %d of %d students.', $studentsWithAttendance, $students);
        }

        $limitations[] = 'Only aggregated scores are analysed; individual circumstances and the reasons for performance are not represented.';

        return $limitations;
    }
}
