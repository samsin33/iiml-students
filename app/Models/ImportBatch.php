<?php

namespace App\Models;

use App\Enums\ImportStatus;
use Database\Factories\ImportBatchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One uploaded dataset file and its import outcome.
 */
#[Fillable([
    'original_filename', 'stored_path', 'file_type', 'file_size', 'file_hash', 'source', 'status',
    'total_rows', 'imported_rows', 'rejected_rows', 'duplicate_rows', 'invalid_rows', 'blank_rows',
    'missing_value_warnings', 'warning_count', 'summary', 'failure_reason', 'started_at', 'completed_at',
])]
class ImportBatch extends Model
{
    /** @use HasFactory<ImportBatchFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ImportStatus::class,
            'file_size' => 'integer',
            'total_rows' => 'integer',
            'imported_rows' => 'integer',
            'rejected_rows' => 'integer',
            'duplicate_rows' => 'integer',
            'invalid_rows' => 'integer',
            'blank_rows' => 'integer',
            'missing_value_warnings' => 'integer',
            'warning_count' => 'integer',
            'summary' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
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

    /**
     * @return HasMany<ImportError, $this>
     */
    public function importErrors(): HasMany
    {
        return $this->hasMany(ImportError::class);
    }
}
