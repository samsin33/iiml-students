<?php

namespace Database\Factories;

use App\Enums\RecommendationScope;
use App\Enums\RecommendationSource;
use App\Models\AiRecommendation;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiRecommendation>
 */
class AiRecommendationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'scope' => RecommendationScope::Student,
            'student_id' => Student::factory(),
            'school_class_id' => null,
            'source' => RecommendationSource::Fallback,
            'provider' => null,
            'model' => null,
            'content' => [
                'summary' => 'Overall performance summary.',
                'strengths' => [],
                'learning_gaps' => [],
                'recommendations' => [],
                'study_plan' => [],
                'teacher_summary' => 'Teacher summary.',
                'limitations' => [],
            ],
            'input_payload' => [],
            'input_hash' => hash('sha256', 'payload'),
            'validation_notes' => [],
            'generated_at' => now(),
        ];
    }
}
