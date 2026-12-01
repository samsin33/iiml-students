<?php

namespace App\Models;

use App\Enums\ImportIssueSeverity;
use App\Enums\ImportIssueType;
use Database\Factories\ImportErrorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A rejection reason or data-quality warning recorded during an import.
 */
#[Fillable(['import_batch_id', 'source_row_number', 'severity', 'type', 'column_name', 'raw_value', 'message'])]
class ImportError extends Model
{
    /** @use HasFactory<ImportErrorFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source_row_number' => 'integer',
            'severity' => ImportIssueSeverity::class,
            'type' => ImportIssueType::class,
        ];
    }

    /**
     * @return BelongsTo<ImportBatch, $this>
     */
    public function importBatch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class);
    }
}
