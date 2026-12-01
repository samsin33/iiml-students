<?php

namespace Database\Factories;

use App\Models\Assessment;
use App\Models\ImportBatch;
use App\Models\Student;
use App\Models\StudentAssessmentMetric;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentAssessmentMetric>
 */
class StudentAssessmentMetricFactory extends Factory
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
            'student_id' => Student::factory(),
            'assessment_id' => Assessment::factory(),
            'attendance_percentage' => fake()->numberBetween(60, 100),
            'assignment_completion_percentage' => fake()->numberBetween(50, 100),
            'attendance_conflict' => false,
            'assignment_conflict' => false,
        ];
    }
}
