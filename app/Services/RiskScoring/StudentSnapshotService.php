<?php

namespace App\Services\RiskScoring;

use App\Enums\GapSeverity;
use App\Enums\PerformanceTrend;
use App\Enums\RiskCategory;
use App\Models\StudentRiskScore;
use App\Services\Analytics\MetricResolver;
use App\Services\Analytics\PerformanceDataset;
use App\Services\Analytics\PerformanceDatasetLoader;
use App\Services\Analytics\ResolvedMetrics;
use App\Services\Analytics\StatisticsCalculator;
use App\Services\Analytics\TrendClassifier;
use App\Services\Settings\AnalyzerSettings;
use App\Services\Settings\SettingsService;
use Illuminate\Support\Facades\DB;

/**
 * Recomputes every student's analytics snapshot (features, trend, risk score, attention flags).
 *
 * Runs after each import, import deletion and settings change so list filtering and sorting
 * can happen in SQL.
 */
class StudentSnapshotService
{
    public function __construct(
        private readonly PerformanceDatasetLoader $loader,
        private readonly MetricResolver $metricResolver,
        private readonly SettingsService $settings,
        private readonly TrendClassifier $trendClassifier,
    ) {}

    /**
     * @return int number of student snapshots written
     */
    public function recalculateAll(): int
    {
        $settings = $this->settings->current();
        $dataset = $this->loader->load();
        $metrics = $this->metricResolver->load();
        $calculatedAt = now();
        $records = [];

        foreach ($dataset->groupBy('student_id') as $studentId => $rows) {
            $records[] = $this->buildRecord((int) $studentId, new PerformanceDataset($rows), $metrics, $settings) + [
                'calculated_at' => $calculatedAt,
            ];
        }

        DB::transaction(function () use ($records): void {
            StudentRiskScore::query()->whereNotIn('student_id', array_column($records, 'student_id'))->delete();

            foreach (array_chunk($records, 200) as $chunk) {
                StudentRiskScore::query()->upsert($chunk, ['student_id'], array_keys($chunk[0]));
            }
        });

        return count($records);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildRecord(int $studentId, PerformanceDataset $studentRows, ResolvedMetrics $metrics, AnalyzerSettings $settings): array
    {
        $gapClassifier = $settings->gapClassifier();
        $overallAverage = (float) StatisticsCalculator::mean($studentRows->percentages());
        $series = $studentRows->assessmentSeries();
        $trend = $this->trendClassifier->classify(array_column($series, 'average'));
        $attendance = $metrics->attendanceAverage($studentId);
        $assignment = $metrics->assignmentAverage($studentId);
        $risk = $settings->riskCalculator()->calculate($overallAverage, $attendance, $assignment);

        $highGapCount = count(array_filter(
            $studentRows->meanBy('topic_id'),
            fn (float $average): bool => $gapClassifier->classify($average) === GapSeverity::High,
        ));

        $reasons = [];

        if ($risk->category !== RiskCategory::Low) {
            $reasons[] = sprintf('%s score of %.1f (rule-based).', $risk->category->label(), $risk->score);
        }

        if ($trend['trend'] === PerformanceTrend::Declining) {
            $reasons[] = sprintf('Declining trend: %+.1f pp across %d assessments.', $trend['total_change'], $trend['assessments']);
        }

        if ($highGapCount > 0) {
            $reasons[] = sprintf('%d topic(s) with a high-severity learning gap (below %.0f%%).', $highGapCount, $settings->gapModerateMinimum);
        }

        return [
            'student_id' => $studentId,
            'overall_average' => round($overallAverage, 2),
            'attendance_percentage' => $attendance === null ? null : round($attendance, 2),
            'assignment_completion_percentage' => $assignment === null ? null : round($assignment, 2),
            'academic_risk' => $risk->academicRisk,
            'attendance_risk' => $risk->attendanceRisk,
            'assignment_risk' => $risk->assignmentRisk,
            'risk_score' => $risk->score,
            'risk_category' => $risk->category->value,
            'is_incomplete' => $risk->isIncomplete,
            'factors' => json_encode($risk->factors, JSON_THROW_ON_ERROR),
            'academic_status' => $gapClassifier->status($overallAverage)->value,
            'trend' => $trend['trend']->value,
            'trend_change' => $trend['total_change'] === null ? null : round($trend['total_change'], 2),
            'requires_attention' => $reasons !== [],
            'attention_reasons' => json_encode($reasons, JSON_THROW_ON_ERROR),
            'results_count' => $studentRows->count(),
            'assessments_count' => count($series),
            'high_gap_count' => $highGapCount,
        ];
    }
}
