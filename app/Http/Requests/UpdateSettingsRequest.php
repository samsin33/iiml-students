<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Validates analysis settings, including cross-field rules:
 * enabled risk weights must total 100, and thresholds must be correctly ordered.
 */
class UpdateSettingsRequest extends FormRequest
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
        $percentage = ['required', 'numeric', 'between:1,100'];

        return [
            'institution_name' => ['required', 'string', 'max:150'],
            'academic_benchmark' => $percentage,
            'attendance_threshold' => $percentage,
            'assignment_threshold' => $percentage,
            'excellence_threshold' => $percentage,
            'risk_components' => ['required', 'array:academic,attendance,assignment'],
            'risk_components.academic' => ['required', 'array:enabled,weight'],
            'risk_components.attendance' => ['required', 'array:enabled,weight'],
            'risk_components.assignment' => ['required', 'array:enabled,weight'],
            'risk_components.*.enabled' => ['required', 'boolean'],
            'risk_components.*.weight' => ['required', 'numeric', 'between:0,100'],
            'risk_categories' => ['required', 'array:moderate_min,high_min'],
            'risk_categories.moderate_min' => ['required', 'numeric', 'between:1,99'],
            'risk_categories.high_min' => ['required', 'numeric', 'between:1,100', 'gt:risk_categories.moderate_min'],
            'gap_severity' => ['required', 'array:low_min,moderate_min'],
            'gap_severity.low_min' => ['required', 'numeric', 'between:1,100', 'lte:academic_benchmark'],
            'gap_severity.moderate_min' => ['required', 'numeric', 'between:1,100', 'lt:gap_severity.low_min'],
            'ai_enabled' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $components = $this->input('risk_components');

                if (! filter_var($components['academic']['enabled'], FILTER_VALIDATE_BOOLEAN)) {
                    $validator->errors()->add('risk_components.academic.enabled', 'Academic performance must remain enabled: it is the core of the risk score.');
                }

                $total = 0.0;

                foreach ($components as $component) {
                    if (filter_var($component['enabled'], FILTER_VALIDATE_BOOLEAN)) {
                        $total += (float) $component['weight'];
                    }
                }

                if (abs($total - 100) > 0.01) {
                    $validator->errors()->add('risk_components', sprintf('The weights of the enabled risk components must total 100%% (currently %s%%).', rtrim(rtrim(number_format($total, 2, '.', ''), '0'), '.')));
                }

                if ((float) $this->input('excellence_threshold') < (float) $this->input('academic_benchmark')) {
                    $validator->errors()->add('excellence_threshold', 'The excellence threshold must be at least the academic benchmark.');
                }
            },
        ];
    }

    /**
     * Validated settings normalised to the stored types.
     *
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        $validated = $this->validated();

        foreach ($validated['risk_components'] as $key => $component) {
            $validated['risk_components'][$key] = [
                'enabled' => (bool) filter_var($component['enabled'], FILTER_VALIDATE_BOOLEAN),
                'weight' => (float) $component['weight'],
            ];
        }

        foreach (['academic_benchmark', 'attendance_threshold', 'assignment_threshold', 'excellence_threshold'] as $key) {
            $validated[$key] = (float) $validated[$key];
        }

        $validated['risk_categories'] = array_map('floatval', $validated['risk_categories']);
        $validated['gap_severity'] = array_map('floatval', $validated['gap_severity']);
        $validated['ai_enabled'] = (bool) filter_var($validated['ai_enabled'], FILTER_VALIDATE_BOOLEAN);
        $validated['institution_name'] = trim(strip_tags($validated['institution_name']));

        return $validated;
    }
}
