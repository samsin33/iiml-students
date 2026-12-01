<?php

namespace App\Models;

use Database\Factories\StudentAssessmentMetricFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Attendance and assignment completion consolidated once per student, assessment and import batch.
 *
 * A null value with a `*_conflict` flag means the uploaded rows disagreed and no value was chosen.
 */
#[Fillable([
    'import_batch_id', 'student_id', 'assessment_id', 'attendance_percentage',
    'assignment_completion_percentage', 'attendance_conflict', 'assignment_conflict',
])]
class StudentAssessmentMetric extends Model
{
    /** @use HasFactory<StudentAssessmentMetricFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attendance_percentage' => 'float',
            'assignment_completion_percentage' => 'float',
            'attendance_conflict' => 'boolean',
            'assignment_conflict' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<ImportBatch, $this>
     */
    public function importBatch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class);
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<Assessment, $this>
     */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }
}
