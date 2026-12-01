<?php

namespace App\Http\Requests;

use App\Enums\AcademicStatus;
use App\Enums\PerformanceTrend;
use App\Enums\RiskCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StudentIndexRequest extends FormRequest
{
    public const SORTS = ['overall_average', 'risk_score', 'name', 'student_code', 'attendance_percentage'];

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
            'search' => ['nullable', 'string', 'max:100'],
            'class_id' => ['nullable', 'integer', 'exists:classes,id'],
            'risk_category' => ['nullable', Rule::enum(RiskCategory::class)],
            'status' => ['nullable', Rule::enum(AcademicStatus::class)],
            'trend' => ['nullable', Rule::enum(PerformanceTrend::class)],
            'requires_attention' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(self::SORTS)],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'between:5,100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
