<?php

namespace App\Services\Analytics;

use App\Models\Student;
use App\Models\StudentRiskScore;
use App\Services\RiskScoring\RiskAnalysisService;
use App\Services\Settings\SettingsService;

/**
 * Detailed analytics for one student, compared with their class (and with all peers for outliers).
 */
class StudentProfileService
{
    public function __construct(
        private readonly PerformanceDatasetLoader $loader,
        private readonly MetricResolver $metricResolver,
        private readonly SettingsService $settings,
        private readonly TrendClassifier $trendClassifier,
        private readonly LearningGapService $learningGaps,
        private readonly AnomalyDetectionService $anomalies,
        private readonly RiskAnalysisService $riskAnalysis,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(Student $student): array
    {
        $student->loadMissing('schoolClass', 'riskScore');
        $classDataset = $this->loader->load(new AnalyticsFilters(classId: $student->school_class_id));
        $classAverage = $classDataset->cohortAverage();
        $snapshot = $student->riskScore;
        $settings = $this->settings->current();

        return [
            'id' => $student->id,
            'student_code' => $student->student_code,
            'name' => $student->name,
            'class' => ['id' => $student->schoolClass->id, 'name' => $student->schoolClass->name],
            'snapshot' => $snapshot === null ? null : $this->snapshot($snapshot),
            'class_average' => StatisticsCalculator::round($classAverage),
            'difference_from_class' => $snapshot === null || $classAverage === null ? null : round($snapshot->overall_average - $classAverage, 2),
            'class_size' => count($classDataset->studentIds()),
            'thresholds' => [
                'academic_benchmark' => $settings->academicBenchmark,
                'attendance_threshold' => $settings->attendanceThreshold,
                'assignment_threshold' => $settings->assignmentThreshold,
            ],
            'risk_methodology' => $this->riskAnalysis->methodology($settings),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function performance(Student $student): array
    {
        $settings = $this->settings->current();
        $classifier = $settings->gapClassifier();
        $allStudents = $this->loader->load();
        $classDataset = $allStudents->filter(fn (array $row): bool => $row['class_id'] === $student->school_class_id);
        $studentDataset = $allStudents->forStudent($student->id);
        $assessments = $studentDataset->assessments();
        $metrics = $this->metricResolver->load([$student->id]);

        $classSubjectAverages = $this->learningGaps->classAverages($classDataset, 'subject_id')[$student->school_class_id] ?? [];
        $classTopicAverages = $this->learningGaps->classAverages($classDataset, 'topic_id')[$student->school_class_id] ?? [];
        $classAssessmentAverages = $this->classAssessmentAverages($classDataset);

        $subjects = [];

        foreach ($studentDataset->groupBy('subject_id') as $subjectId => $rows) {
            $average = (float) StatisticsCalculator::mean(array_column($rows, 'percentage'));
            $series = (new PerformanceDataset($rows))->assessmentSeries();
            $trend = $this->trendClassifier->classify(array_column($series, 'average'));
            $classAverage = $classSubjectAverages[$subjectId] ?? null;

            $subjects[] = [
                'subject_id' => (int) $subjectId,
                'subject' => $rows[0]['subject_name'],
                'average' => round($average, 2),
                'class_average' => StatisticsCalculator::round($classAverage),
                'difference_from_class' => $classAverage === null ? null : round($average - $classAverage, 2),
                'benchmark' => $classifier->benchmark,
                'gap' => round($classifier->gap($average), 2),
                'severity' => $classifier->classify($average)?->value,
                'trend' => $trend['trend']->value,
                'trend_label' => $trend['trend']->label(),
                'total_change' => StatisticsCalculator::round($trend['total_change']),
            ];
        }

        usort($subjects, fn (array $a, array $b): int => strnatcasecmp($a['subject'], $b['subject']));

        $topics = [];

        foreach ($studentDataset->groupBy('topic_id') as $topicId => $rows) {
            $average = (float) StatisticsCalculator::mean(array_column($rows, 'percentage'));
            $topics[] = [
                'topic_id' => (int) $topicId,
                'subject' => $rows[0]['subject_name'],
                'topic' => $rows[0]['topic_name'],
                'average' => round($average, 2),
                'class_average' => StatisticsCalculator::round($classTopicAverages[$topicId] ?? null),
                'gap' => round($classifier->gap($average), 2),
                'severity' => $classifier->classify($average)?->value,
                'assessments' => count($rows),
            ];
        }

        usort($topics, fn (array $a, array $b): int => $a['average'] <=> $b['average']);

        $overallSeries = array_map(fn (array $point): array => [
            'assessment_id' => $point['assessment_id'],
            'label' => $point['label'],
            'date' => $point['date'],
            'average' => round($point['average'], 2),
            'class_average' => StatisticsCalculator::round($classAssessmentAverages[$point['assessment_id']] ?? null),
        ], $studentDataset->assessmentSeries());

        $subjectSeries = [];

        foreach ($studentDataset->groupBy('subject_id') as $rows) {
            foreach ((new PerformanceDataset($rows))->meanBy('assessment_id') as $assessmentId => $average) {
                $subjectSeries[$assessmentId][$rows[0]['subject_name']] = round($average, 2);
            }
        }

        $history = array_map(fn (array $row): array => [
            'assessment' => $assessments[$row['assessment_id']]['label'],
            'date' => $row['assessment_date'],
            'subject' => $row['subject_name'],
            'topic' => $row['topic_name'],
            'score' => $row['score'],
            'max_score' => $row['max_score'],
            'percentage' => round($row['percentage'], 2),
        ], $studentDataset->rows());

        $metricHistory = [];

        foreach ($assessments as $assessmentId => $assessment) {
            $values = $metrics->forStudent($student->id)[$assessmentId] ?? null;
            $metricHistory[] = [
                'assessment' => $assessment['label'],
                'date' => $assessment['date'],
                'attendance' => $values['attendance'] ?? null,
                'assignment' => $values['assignment'] ?? null,
                'attendance_conflict' => $values['attendance_conflict'] ?? false,
                'assignment_conflict' => $values['assignment_conflict'] ?? false,
            ];
        }

        $overallTrend = $this->trendClassifier->classify(array_column($overallSeries, 'average'));

        return [
            'subjects' => $subjects,
            'topics' => $topics,
            'overall_series' => $overallSeries,
            'subject_series' => array_map(fn (array $point): array => [
                'label' => $point['label'],
                'date' => $point['date'],
            ] + ($subjectSeries[$point['assessment_id']] ?? []), $overallSeries),
            'subject_names' => array_values($studentDataset->subjects()),
            'trend' => [
                'trend' => $overallTrend['trend']->value,
                'label' => $overallTrend['trend']->label(),
                'total_change' => StatisticsCalculator::round($overallTrend['total_change']),
                'slope' => StatisticsCalculator::round($overallTrend['slope']),
                'explanation' => $overallTrend['explanation'],
            ],
            'history' => $history,
            'metrics' => $metricHistory,
            'learning_gaps' => array_values(array_filter(
                $this->learningGaps->studentGaps($classDataset, $classifier),
                fn (array $gap): bool => $gap['student_id'] === $student->id,
            )),
            'anomalies' => $this->anomalies->fromDataset($allStudents, $this->metricResolver->load($allStudents->studentIds()), $student->id),
            'benchmark' => $classifier->benchmark,
            'bands' => $classifier->bands(),
            'caveat' => LearningGapService::CAVEAT,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(StudentRiskScore $snapshot): array
    {
        return [
            'overall_average' => $snapshot->overall_average,
            'attendance_percentage' => $snapshot->attendance_percentage,
            'assignment_completion_percentage' => $snapshot->assignment_completion_percentage,
            'risk_score' => $snapshot->risk_score,
            'risk_category' => $snapshot->risk_category->value,
            'risk_category_label' => $snapshot->risk_category->label(),
            'is_incomplete' => $snapshot->is_incomplete,
            'academic_risk' => $snapshot->academic_risk,
            'attendance_risk' => $snapshot->attendance_risk,
            'assignment_risk' => $snapshot->assignment_risk,
            'factors' => $snapshot->factors,
            'academic_status' => $snapshot->academic_status->value,
            'academic_status_label' => $snapshot->academic_status->label(),
            'trend' => $snapshot->trend->value,
            'trend_label' => $snapshot->trend->label(),
            'trend_change' => $snapshot->trend_change,
            'requires_attention' => $snapshot->requires_attention,
            'attention_reasons' => $snapshot->attention_reasons ?? [],
            'results_count' => $snapshot->results_count,
            'assessments_count' => $snapshot->assessments_count,
            'high_gap_count' => $snapshot->high_gap_count,
            'calculated_at' => $snapshot->calculated_at?->toIso8601String(),
        ];
    }

    /**
     * Class average per assessment (mean of student assessment averages).
     *
     * @return array<int, float>
     */
    private function classAssessmentAverages(PerformanceDataset $classDataset): array
    {
        return array_map(
            fn (array $studentAverages): float => (float) StatisticsCalculator::mean($studentAverages),
            $classDataset->studentAveragesBy('assessment_id'),
        );
    }
}
