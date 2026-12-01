<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreImportRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * File type is checked twice: by content sniffing (mimes) and by the client file extension.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'max:'.(int) config('analyzer.import.max_file_size_kb'),
                'mimes:csv,txt,xlsx',
                'extensions:csv,xlsx',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $limitKb = (int) config('analyzer.import.max_file_size_kb');

        return [
            'file.required' => 'Choose a CSV or XLSX dataset file to upload.',
            'file.max' => sprintf('The file may not be larger than %s.', $limitKb >= 1024 ? round($limitKb / 1024, 1).' MB' : $limitKb.' KB'),
            'file.mimes' => 'Only CSV and XLSX files are supported.',
            'file.extensions' => 'Only .csv and .xlsx files are supported.',
        ];
    }
}
