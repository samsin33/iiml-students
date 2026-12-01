<?php

namespace App\Models;

use App\Enums\AcademicStatus;
use App\Enums\PerformanceTrend;
use App\Enums\RiskCategory;
use Database\Factories\StudentRiskScoreFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Per-student analytics snapshot: engineered features plus the explainable rule-based risk score.
 */
#[Fillable([
    'student_id', 'overall_average', 'attendance_percentage', 'assignment_completion_percentage',
    'academic_risk', 'attendance_risk', 'assignment_risk', 'risk_score', 'risk_category', 'is_incomplete',
    'factors', 'academic_status', 'trend', 'trend_change', 'requires_attention', 'attention_reasons',
    'results_count', 'assessments_count', 'high_gap_count', 'calculated_at',
])]
class StudentRiskScore extends Model
{
    /** @use HasFactory<StudentRiskScoreFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'overall_average' => 'float',
            'attendance_percentage' => 'float',
            'assignment_completion_percentage' => 'float',
            'academic_risk' => 'float',
            'attendance_risk' => 'float',
            'assignment_risk' => 'float',
            'risk_score' => 'float',
            'risk_category' => RiskCategory::class,
            'is_incomplete' => 'boolean',
            'factors' => 'array',
            'academic_status' => AcademicStatus::class,
            'trend' => PerformanceTrend::class,
            'trend_change' => 'float',
            'requires_attention' => 'boolean',
            'attention_reasons' => 'array',
            'results_count' => 'integer',
            'assessments_count' => 'integer',
            'high_gap_count' => 'integer',
            'calculated_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
