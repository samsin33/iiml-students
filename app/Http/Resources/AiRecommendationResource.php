<?php

namespace App\Http\Resources;

use App\Enums\RecommendationSource;
use App\Models\AiRecommendation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AiRecommendation
 */
class AiRecommendationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isAi = $this->source === RecommendationSource::Gemini;

        return [
            'id' => $this->id,
            'scope' => $this->scope->value,
            'scope_label' => $this->scope->label(),
            'source' => $this->source->value,
            'source_label' => $this->source->label(),
            'is_ai_generated' => $isAi,
            'provider' => $this->provider,
            'model' => $this->model,
            'student' => $this->whenLoaded('student', fn () => $this->student === null ? null : [
                'id' => $this->student->id,
                'student_code' => $this->student->student_code,
                'name' => $this->student->name,
            ]),
            'class' => $this->whenLoaded('schoolClass', fn () => $this->schoolClass === null ? null : [
                'id' => $this->schoolClass->id,
                'name' => $this->schoolClass->name,
            ]),
            'content' => $this->content,
            'validation_notes' => $this->validation_notes ?? [],
            'disclaimer' => $isAi
                ? 'AI-generated suggestions (Google Gemini). They are based on the analytics shown and require teacher review before any action.'
                : 'Rule-based fallback generated from database values. It is not Gemini output and requires teacher review.',
            'generated_at' => $this->generated_at?->toIso8601String(),
        ];
    }
}
