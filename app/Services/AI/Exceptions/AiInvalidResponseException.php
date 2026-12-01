<?php

namespace App\Services\AI\Exceptions;

/**
 * The provider answered, but the output was not valid JSON, did not match the schema, or contradicted the data.
 */
class AiInvalidResponseException extends AiException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('Gemini returned a response that failed validation, so it was not saved or displayed: '.$reason);
    }

    public function status(): int
    {
        return 502;
    }

    public function errorCode(): string
    {
        return 'ai_invalid_response';
    }
}
