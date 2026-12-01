<?php

namespace Database\Factories;

use App\Enums\AcademicStatus;
use App\Enums\PerformanceTrend;
use App\Enums\RiskCategory;
use App\Models\Student;
use App\Models\StudentRiskScore;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentRiskScore>
 */
class StudentRiskScoreFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'overall_average' => 72.5,
            'attendance_percentage' => 90,
            'assignment_completion_percentage' => 85,
            'academic_risk' => 0,
            'attendance_risk' => 0,
            'assignment_risk' => 0,
            'risk_score' => 0,
            'risk_category' => RiskCategory::Low,
            'is_incomplete' => false,
            'factors' => [],
            'academic_status' => AcademicStatus::OnTrack,
            'trend' => PerformanceTrend::Consistent,
            'trend_change' => 0,
            'requires_attention' => false,
            'attention_reasons' => [],
            'results_count' => 10,
            'assessments_count' => 3,
            'high_gap_count' => 0,
            'calculated_at' => now(),
        ];
    }
}
