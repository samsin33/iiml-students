<?php

namespace App\Services\AI\Exceptions;

class AiNotConfiguredException extends AiException
{
    public function __construct(string $message = 'Gemini is not configured. Add GEMINI_API_KEY (and optionally GEMINI_MODEL) to the backend .env file, then run "php artisan config:clear". Analytics keep working without AI, and a clearly labelled rule-based fallback is available.')
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return 503;
    }

    public function errorCode(): string
    {
        return 'ai_not_configured';
    }

    public function retryable(): bool
    {
        return false;
    }
}
