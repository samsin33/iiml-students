<?php

namespace App\Http\Resources;

use App\Models\ImportError;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ImportError
 */
class ImportErrorResource extends JsonResource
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
            'row_number' => $this->source_row_number,
            'severity' => $this->severity->value,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'column' => $this->column_name,
            'value' => $this->raw_value,
            'message' => $this->message,
        ];
    }
}
