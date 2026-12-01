<?php

namespace App\Services\AI\Exceptions;

/**
 * The provider rejected the request (invalid key, unknown model, bad request). Retrying will not help.
 */
class AiRequestRejectedException extends AiException
{
    public function status(): int
    {
        return 502;
    }

    public function errorCode(): string
    {
        return 'ai_request_rejected';
    }

    public function retryable(): bool
    {
        return false;
    }
}
