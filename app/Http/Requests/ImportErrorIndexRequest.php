<?php

namespace App\Http\Requests;

use App\Enums\ImportIssueSeverity;
use App\Enums\ImportIssueType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ImportErrorIndexRequest extends FormRequest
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
            'severity' => ['nullable', Rule::enum(ImportIssueSeverity::class)],
            'type' => ['nullable', Rule::enum(ImportIssueType::class)],
            'per_page' => ['nullable', 'integer', 'between:5,200'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
