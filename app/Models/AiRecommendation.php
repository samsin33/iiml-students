<?php

namespace App\Models;

use App\Enums\RecommendationScope;
use App\Enums\RecommendationSource;
use Database\Factories\AiRecommendationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A validated Gemini output or a labelled rule-based fallback, with the anonymised input it was based on.
 */
#[Fillable([
    'scope', 'student_id', 'school_class_id', 'source', 'provider', 'model', 'content',
    'input_payload', 'input_hash', 'validation_notes', 'generated_at',
])]
class AiRecommendation extends Model
{
    /** @use HasFactory<AiRecommendationFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scope' => RecommendationScope::class,
            'source' => RecommendationSource::class,
            'content' => 'array',
            'input_payload' => 'array',
            'validation_notes' => 'array',
            'generated_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<SchoolClass, $this>
     */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }
}
