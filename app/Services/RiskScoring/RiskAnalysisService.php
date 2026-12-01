<?php

namespace App\Services\RiskScoring;

use App\Enums\RiskCategory;
use App\Models\StudentRiskScore;
use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\PerformanceDatasetLoader;
use App\Services\Analytics\StatisticsCalculator;
use App\Services\Settings\AnalyzerSettings;
use App\Services\Settings\SettingsService;

/**
 * Risk distribution and factor contributions for the students in scope.
 *
 * Filters select which students are shown; each student's score is computed from their full history.
 */
class RiskAnalysisService
{
    public const LABEL = 'Rule-based academic risk scoring — an explainable weighted index, not a trained predictive machine-learning model.';

    public function __construct(
        private readonly PerformanceDatasetLoader $loader,
        private readonly SettingsService $settings,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function distribution(AnalyticsFilters $filters): array
    {
        $settings = $this->settings->current();
        $studentIds = $this->loader->load($filters)->studentIds();
        $scores = StudentRiskScore::query()
            ->with('student:id,student_code,name,school_class_id', 'student.schoolClass:id,name')
            ->whereIn('student_id', $studentIds)
            ->orderByDesc('risk_score')
            ->orderBy('student_id')
            ->get();
        $total = $scores->count();

        $categories = array_map(function (RiskCategory $category) use ($scores, $total): array {
            $count = $scores->where('risk_category', $category)->count();

            return [
                'category' => $category->value,
                'label' => $category->label(),
                'count' => $count,
                'percentage' => $total === 0 ? 0.0 : round($count / $total * 100, 1),
            ];
        }, RiskCategory::cases());

        $contributions = [];

        foreach (RiskCategory::cases() as $category) {
            $inCategory = $scores->where('risk_category', $category);
            $row = ['category' => $category->value, 'label' => $category->label(), 'students' => $inCategory->count()];

            foreach (['academic', 'attendance', 'assignment'] as $component) {
                $values = $inCategory
                    ->map(fn (StudentRiskScore $score): ?float => collect($score->factors)->firstWhere('key', $component)['contribution'] ?? null)
                    ->filter(fn (?float $value): bool => $value !== null)
                    ->values()
                    ->all();
                $row[$component] = StatisticsCalculator::round(StatisticsCalculator::mean($values)) ?? 0.0;
            }

            $contributions[] = $row;
        }

        return [
            'has_data' => $total > 0,
            'label' => self::LABEL,
            'total_students' => $total,
            'categories' => $categories,
            'score_histogram' => StatisticsCalculator::histogram($scores->pluck('risk_score')->all()),
            'component_averages' => [
                'academic' => StatisticsCalculator::round(StatisticsCalculator::mean($scores->pluck('academic_risk')->filter(fn ($value) => $value !== null)->all())),
                'attendance' => StatisticsCalculator::round(StatisticsCalculator::mean($scores->pluck('attendance_risk')->filter(fn ($value) => $value !== null)->all())),
                'assignment' => StatisticsCalculator::round(StatisticsCalculator::mean($scores->pluck('assignment_risk')->filter(fn ($value) => $value !== null)->all())),
            ],
            'contributions_by_category' => $contributions,
            'incomplete_count' => $scores->where('is_incomplete', true)->count(),
            'students' => $scores->map(fn (StudentRiskScore $score): array => [
                'student_id' => $score->student_id,
                'student_code' => $score->student->student_code,
                'student_name' => $score->student->name,
                'class_name' => $score->student->schoolClass->name,
                'risk_score' => $score->risk_score,
                'risk_category' => $score->risk_category->value,
                'is_incomplete' => $score->is_incomplete,
                'overall_average' => $score->overall_average,
                'attendance_percentage' => $score->attendance_percentage,
                'assignment_completion_percentage' => $score->assignment_completion_percentage,
                'academic_risk' => $score->academic_risk,
                'attendance_risk' => $score->attendance_risk,
                'assignment_risk' => $score->assignment_risk,
                'trend' => $score->trend->value,
                'requires_attention' => $score->requires_attention,
                'attention_reasons' => $score->attention_reasons ?? [],
                'factors' => $score->factors,
            ])->values()->all(),
            'methodology' => $this->methodology($settings),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function methodology(AnalyzerSettings $settings): array
    {
        return [
            'label' => self::LABEL,
            'components' => [
                [
                    'key' => 'academic',
                    'label' => 'Academic performance',
                    'threshold' => $settings->academicBenchmark,
                    'formula' => sprintf('max(0, (%1$.0f − overall average) / %1$.0f × 100)', $settings->academicBenchmark),
                ] + $settings->riskComponents['academic'],
                [
                    'key' => 'attendance',
                    'label' => 'Attendance',
                    'threshold' => $settings->attendanceThreshold,
                    'formula' => sprintf('max(0, (%1$.0f − attendance) / %1$.0f × 100)', $settings->attendanceThreshold),
                ] + $settings->riskComponents['attendance'],
                [
                    'key' => 'assignment',
                    'label' => 'Assignment completion',
                    'threshold' => $settings->assignmentThreshold,
                    'formula' => sprintf('max(0, (%1$.0f − assignment completion) / %1$.0f × 100)', $settings->assignmentThreshold),
                ] + $settings->riskComponents['assignment'],
            ],
            'categories' => [
                ['category' => RiskCategory::Low->value, 'label' => RiskCategory::Low->label(), 'from' => 0, 'to' => $settings->riskModerateMinimum],
                ['category' => RiskCategory::Moderate->value, 'label' => RiskCategory::Moderate->label(), 'from' => $settings->riskModerateMinimum, 'to' => $settings->riskHighMinimum],
                ['category' => RiskCategory::High->value, 'label' => RiskCategory::High->label(), 'from' => $settings->riskHighMinimum, 'to' => 100],
            ],
            'overall' => 'Weighted average of the enabled components that have data. Each component is clamped to 0–100. Missing attendance or assignment data is excluded (never treated as zero), the remaining weights are re-normalised, and the score is marked incomplete.',
        ];
    }
}
