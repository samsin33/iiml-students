<?php

namespace Database\Factories;

use App\Enums\ImportIssueSeverity;
use App\Enums\ImportIssueType;
use App\Models\ImportBatch;
use App\Models\ImportError;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ImportError>
 */
class ImportErrorFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'import_batch_id' => ImportBatch::factory(),
            'source_row_number' => fake()->numberBetween(2, 500),
            'severity' => ImportIssueSeverity::Error,
            'type' => ImportIssueType::InvalidScore,
            'column_name' => 'score',
            'raw_value' => '-5',
            'message' => 'Score must be zero or greater.',
        ];
    }
}
