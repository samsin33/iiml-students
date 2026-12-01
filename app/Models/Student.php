<?php

namespace App\Models;

use Database\Factories\StudentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A learner identified by the dataset's `student_id` (stored as `student_code`).
 */
#[Fillable(['student_code', 'name', 'school_class_id'])]
class Student extends Model
{
    /** @use HasFactory<StudentFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<SchoolClass, $this>
     */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    /**
     * @return HasMany<StudentAssessmentResult, $this>
     */
    public function results(): HasMany
    {
        return $this->hasMany(StudentAssessmentResult::class);
    }

    /**
     * @return HasMany<StudentAssessmentMetric, $this>
     */
    public function metrics(): HasMany
    {
        return $this->hasMany(StudentAssessmentMetric::class);
    }

    /**
     * @return HasOne<StudentRiskScore, $this>
     */
    public function riskScore(): HasOne
    {
        return $this->hasOne(StudentRiskScore::class);
    }

    /**
     * @return HasMany<AiRecommendation, $this>
     */
    public function aiRecommendations(): HasMany
    {
        return $this->hasMany(AiRecommendation::class);
    }
}
