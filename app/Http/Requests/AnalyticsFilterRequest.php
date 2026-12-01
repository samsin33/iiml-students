<?php

namespace App\Http\Requests;

use App\Enums\RiskCategory;
use App\Services\Analytics\AnalyticsFilters;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters shared by the dashboard, analytics and report endpoints.
 */
class AnalyticsFilterRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'class_id' => ['nullable', 'integer', 'exists:classes,id'],
            'subject_id' => ['nullable', 'integer', 'exists:subjects,id'],
            'assessment_id' => ['nullable', 'integer', 'exists:assessments,id'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'risk_category' => ['nullable', Rule::enum(RiskCategory::class)],
        ];
    }

    public function filters(): AnalyticsFilters
    {
        return AnalyticsFilters::fromArray($this->safe()->only(['class_id', 'subject_id', 'assessment_id', 'date_from', 'date_to', 'risk_category']));
    }
}
