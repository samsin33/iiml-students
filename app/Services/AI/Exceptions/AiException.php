<?php

namespace App\Services\AI\Exceptions;

use RuntimeException;

/**
 * Base class for AI failures. Messages are safe to show to users and never contain credentials.
 */
abstract class AiException extends RuntimeException
{
    abstract public function status(): int;

    abstract public function errorCode(): string;

    public function retryable(): bool
    {
        return true;
    }
}
