<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL') ?: 'gemini-3.8-flash',
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 45),
        'connect_timeout' => (int) env('GEMINI_CONNECT_TIMEOUT', 10),
        'max_retries' => (int) env('GEMINI_MAX_RETRIES', 2),
        'retry_delay_ms' => (int) env('GEMINI_RETRY_DELAY_MS', 1500),
        'max_output_tokens' => (int) env('GEMINI_MAX_OUTPUT_TOKENS', 8192),
        'temperature' => (float) env('GEMINI_TEMPERATURE', 0.3),
        'use_response_schema' => (bool) env('GEMINI_USE_RESPONSE_SCHEMA', true),
        // Reasoning effort for Gemini 3.x models: minimal, low, medium or high; empty uses the model default.
        'thinking_level' => env('GEMINI_THINKING_LEVEL', 'low'),
        // Comma-separated models tried in order when the primary model is overloaded, rate-limited, slow or
        // retired; empty disables fallbacks. Flash-Lite models usually stay available when Flash models are busy.
        'fallback_models' => env('GEMINI_FALLBACK_MODELS', 'gemini-3.6-flash,gemini-3.5-flash-lite'),
        // Seconds a model that just failed is tried last, so requests go straight to a model that answers (0 disables).
        'model_cooldown' => (int) env('GEMINI_MODEL_COOLDOWN', 300),
    ],

];
