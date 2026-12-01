<?php

namespace Database\Factories;

use App\Models\Assessment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Assessment>
 */
class AssessmentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Unit Test '.fake()->unique()->numberBetween(1, 999),
            'assessment_date' => fake()->dateTimeBetween('-6 months', '-1 day')->format('Y-m-d'),
        ];
    }
}
