<?php

namespace App\Services\AI\Exceptions;

class AiRateLimitedException extends AiException
{
    public function __construct(string $message = 'The Gemini rate limit or quota was reached. Wait a minute and retry, or use the rule-based fallback.')
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return 429;
    }

    public function errorCode(): string
    {
        return 'ai_rate_limited';
    }
}
