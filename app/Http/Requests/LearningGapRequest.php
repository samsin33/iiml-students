<?php

namespace App\Http\Requests;

use App\Enums\GapSeverity;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class LearningGapRequest extends AnalyticsFilterRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return parent::rules() + [
            'severity' => ['nullable', Rule::enum(GapSeverity::class)],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:5,100'],
        ];
    }

    public function severity(): ?GapSeverity
    {
        return GapSeverity::tryFrom((string) $this->validated('severity'));
    }
}
