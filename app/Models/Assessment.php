<?php

namespace App\Models;

use Database\Factories\AssessmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An assessment event, identified by its name and date.
 */
#[Fillable(['name', 'assessment_date'])]
class Assessment extends Model
{
    /** @use HasFactory<AssessmentFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'assessment_date' => 'date',
        ];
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
}
