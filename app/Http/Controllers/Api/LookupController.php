<?php

namespace App\Http\Controllers\Api;

use App\Enums\AcademicStatus;
use App\Enums\GapSeverity;
use App\Enums\PerformanceTrend;
use App\Enums\RiskCategory;
use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\SchoolClass;
use App\Models\StudentAssessmentResult;
use App\Models\Subject;
use App\Services\Import\DatasetColumns;
use App\Services\Settings\SettingsService;
use Illuminate\Http\JsonResponse;

class LookupController extends Controller
{
    /**
     * Options for filters and forms, plus application metadata.
     */
    public function __invoke(SettingsService $settings): JsonResponse
    {
        $assessments = Assessment::query()->orderBy('assessment_date')->orderBy('id')->get(['id', 'name', 'assessment_date']);

        return response()->json(['data' => [
            'project_name' => config('analyzer.project_name'),
            'institution_name' => $settings->current()->institutionName,
            'has_data' => StudentAssessmentResult::query()->exists(),
            'classes' => SchoolClass::query()->orderBy('name')->get(['id', 'name']),
            'subjects' => Subject::query()->with('topics:id,subject_id,name')->orderBy('name')->get(['id', 'name']),
            'assessments' => $assessments->map(fn (Assessment $assessment): array => [
                'id' => $assessment->id,
                'name' => $assessment->name,
                'date' => $assessment->assessment_date->format('Y-m-d'),
                'label' => sprintf('%s (%s)', $assessment->name, $assessment->assessment_date->format('j M Y')),
            ]),
            'date_range' => [
                'min' => $assessments->first()?->assessment_date->format('Y-m-d'),
                'max' => $assessments->last()?->assessment_date->format('Y-m-d'),
            ],
            'risk_categories' => $this->options(RiskCategory::cases()),
            'academic_statuses' => $this->options(AcademicStatus::cases()),
            'trends' => $this->options(PerformanceTrend::cases()),
            'gap_severities' => $this->options(GapSeverity::cases()),
            'import' => [
                'max_file_size_kb' => (int) config('analyzer.import.max_file_size_kb'),
                'max_rows' => (int) config('analyzer.import.max_rows'),
                'accepted_extensions' => ['csv', 'xlsx'],
                'columns' => DatasetColumns::definitions(),
            ],
        ]]);
    }

    /**
     * @param  list<RiskCategory|AcademicStatus|PerformanceTrend|GapSeverity>  $cases
     * @return list<array{value: string, label: string}>
     */
    private function options(array $cases): array
    {
        return array_map(fn ($case): array => ['value' => $case->value, 'label' => $case->label()], $cases);
    }
}
