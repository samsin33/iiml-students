<?php

namespace App\Services\AI\Exceptions;

class AiDisabledException extends AiException
{
    public function __construct(string $message = 'AI recommendations are disabled (AI_ENABLED in .env or the AI toggle on the Settings page). A clearly labelled rule-based fallback is available.')
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return 503;
    }

    public function errorCode(): string
    {
        return 'ai_disabled';
    }

    public function retryable(): bool
    {
        return false;
    }
}
