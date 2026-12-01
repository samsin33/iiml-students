<?php

namespace Database\Factories;

use App\Models\Assessment;
use App\Models\ImportBatch;
use App\Models\Student;
use App\Models\StudentAssessmentResult;
use App\Models\Topic;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentAssessmentResult>
 */
class StudentAssessmentResultFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * The class and subject are derived from the student and topic so the record stays consistent.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $maxScore = 50;
        $score = fake()->numberBetween(10, 50);

        return [
            'import_batch_id' => ImportBatch::factory(),
            'student_id' => Student::factory(),
            'school_class_id' => fn (array $attributes) => Student::query()->findOrFail($attributes['student_id'])->school_class_id,
            'topic_id' => Topic::factory(),
            'subject_id' => fn (array $attributes) => Topic::query()->findOrFail($attributes['topic_id'])->subject_id,
            'assessment_id' => Assessment::factory(),
            'score' => $score,
            'max_score' => $maxScore,
            'score_percentage' => round($score / $maxScore * 100, 2),
            'source_row_number' => null,
        ];
    }

    /**
     * Set the score as a percentage of a 100-mark assessment.
     */
    public function withPercentage(float $percentage): static
    {
        return $this->state(fn (array $attributes) => [
            'score' => $percentage,
            'max_score' => 100,
            'score_percentage' => $percentage,
        ]);
    }
}
