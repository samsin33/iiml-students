<?php

namespace App\Services\AI\Contracts;

use App\Services\AI\Deadline;
use App\Services\AI\Exceptions\AiException;

/**
 * A generative AI provider that returns structured JSON. Implementations run on the backend only.
 */
interface AiProvider
{
    public function name(): string;

    public function model(): string;

    /**
     * Models tried in order when the primary model cannot answer (empty when none are configured).
     *
     * @return list<string>
     */
    public function fallbackModels(): array;

    /**
     * Whether credentials are present (does not check that they are valid).
     */
    public function isConfigured(): bool;

    /**
     * @param  array<string, mixed>  $responseSchema  JSON Schema describing the expected object
     * @param  Deadline|null  $deadline  no provider call may run past it; without one, each call uses the configured timeout
     * @return array{data: array<string, mixed>, model: string, usage: array<string, mixed>|null}
     *
     * @throws AiException
     */
    public function generateJson(string $systemInstruction, string $prompt, array $responseSchema, ?Deadline $deadline = null): array;
}
