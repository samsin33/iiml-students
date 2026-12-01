<?php

namespace Database\Factories;

use App\Enums\ImportStatus;
use App\Models\ImportBatch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ImportBatch>
 */
class ImportBatchFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'original_filename' => fake()->slug(2).'.csv',
            'stored_path' => null,
            'file_type' => 'csv',
            'file_size' => fake()->numberBetween(1_000, 200_000),
            'file_hash' => hash('sha256', fake()->unique()->uuid()),
            'source' => 'upload',
            'status' => ImportStatus::Completed,
            'total_rows' => 0,
            'imported_rows' => 0,
            'rejected_rows' => 0,
            'duplicate_rows' => 0,
            'invalid_rows' => 0,
            'blank_rows' => 0,
            'missing_value_warnings' => 0,
            'warning_count' => 0,
            'summary' => [],
            'started_at' => now(),
            'completed_at' => now(),
        ];
    }

    /**
     * Indicate that the import failed.
     */
    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ImportStatus::Failed,
            'failure_reason' => 'The file is missing required columns.',
        ]);
    }
}
