<?php

namespace App\Services\AI\Exceptions;

class AiUnavailableException extends AiException
{
    /**
     * @param  string|null  $detail  short cause such as "overloaded, HTTP 503", used when the failures of several models are summarised in one message
     */
    public function __construct(
        string $message = 'Gemini is temporarily unavailable or did not respond in time. Please retry shortly.',
        public readonly ?string $detail = null,
    ) {
        parent::__construct($message);
    }

    public function status(): int
    {
        return 503;
    }

    public function errorCode(): string
    {
        return 'ai_unavailable';
    }
}
