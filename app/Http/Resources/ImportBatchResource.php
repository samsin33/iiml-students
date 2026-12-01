<?php

namespace App\Http\Resources;

use App\Models\ImportBatch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ImportBatch
 */
class ImportBatchResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'original_filename' => $this->original_filename,
            'file_type' => $this->file_type,
            'file_size' => $this->file_size,
            'source' => $this->source,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'summary' => [
                'total_rows' => $this->total_rows,
                'imported_rows' => $this->imported_rows,
                'rejected_rows' => $this->rejected_rows,
                'duplicate_rows' => $this->duplicate_rows,
                'invalid_rows' => $this->invalid_rows,
                'blank_rows' => $this->blank_rows,
                'missing_value_warnings' => $this->missing_value_warnings,
                'warning_count' => $this->warning_count,
            ],
            'details' => $this->summary ?? [],
            'failure_reason' => $this->failure_reason,
            'error_preview' => ImportErrorResource::collection($this->whenLoaded('importErrors')),
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
