<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class ReportRequest extends AnalyticsFilterRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return parent::rules() + [
            'format' => ['nullable', Rule::in(['pdf', 'csv'])],
        ];
    }

    public function exportFormat(): string
    {
        return $this->validated('format') ?? 'pdf';
    }
}
