<?php

namespace App\Services\AI;

use App\Services\AI\Contracts\AiProvider;
use App\Services\AI\Exceptions\AiException;
use App\Services\AI\Exceptions\AiInvalidResponseException;
use App\Services\AI\Exceptions\AiModelNotFoundException;
use App\Services\AI\Exceptions\AiNotConfiguredException;
use App\Services\AI\Exceptions\AiRateLimitedException;
use App\Services\AI\Exceptions\AiRequestRejectedException;
use App\Services\AI\Exceptions\AiUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use JsonException;

/**
 * Google Gemini client (REST `models/{model}:generateContent`) for structured JSON output.
 *
 * The API key is sent in the `x-goog-api-key` header, never in a URL, and never leaves the backend.
 * Models are tried in order: the primary model, then each fallback model. Every model but the last
 * gets one try within half of the remaining time, so an overloaded, rate-limited, slow, unreachable or
 * retired model hands over to the next one straight away; the last model gets the rest of the time and
 * retries connection failures, HTTP 429 and 5xx with backoff (timeouts are never retried on the same
 * model). A model that failed is tried last for the next few minutes (GEMINI_MODEL_COOLDOWN), so later
 * requests go straight to a model that answers. Every call's timeout is capped by the request's
 * Deadline. Other failures map to typed exceptions with user-safe messages.
 */
class GeminiService implements AiProvider
{
    private const BLOCKING_FINISH_REASONS = ['SAFETY', 'RECITATION', 'BLOCKLIST', 'PROHIBITED_CONTENT', 'SPII', 'IMAGE_SAFETY'];

    private const RETRYABLE_STATUSES = [429, 500, 502, 503, 504];

    private const THINKING_LEVELS = ['minimal', 'low', 'medium', 'high'];

    /**
     * No call is started with less time than this left before the deadline.
     */
    private const MIN_CALL_SECONDS = 5;

    private const COOLDOWN_KEY_PREFIX = 'analyzer:gemini-model-cooldown:';

    public function name(): string
    {
        return 'gemini';
    }

    public function model(): string
    {
        return $this->modelCode((string) config('services.gemini.model'));
    }

    public function fallbackModels(): array
    {
        $configured = explode(',', implode(',', (array) config('services.gemini.fallback_models')));
        $models = array_filter(array_map($this->modelCode(...), $configured));

        return array_values(array_diff(array_unique($models), [$this->model()]));
    }

    public function isConfigured(): bool
    {
        return filled(config('services.gemini.api_key'));
    }

    public function generateJson(string $systemInstruction, string $prompt, array $responseSchema, ?Deadline $deadline = null): array
    {
        if (! $this->isConfigured()) {
            throw new AiNotConfiguredException;
        }

        $models = $this->modelsInTryOrder();
        $lastIndex = array_key_last($models);
        $failures = [];

        foreach ($models as $index => $model) {
            $isLast = $index === $lastIndex;
            $modelDeadline = $isLast ? $deadline : $deadline?->portion(0.5);

            if (! $this->hasTimeForCall($modelDeadline)) {
                $failures[$model] = null;

                continue;
            }

            try {
                $result = $this->generateWithModel($model, $systemInstruction, $prompt, $responseSchema, $modelDeadline, $isLast ? $this->maxTries() : 1);
            } catch (AiUnavailableException|AiRateLimitedException|AiModelNotFoundException $failure) {
                $failures[$model] = $failure;
                $this->startCooldown($model);

                if (! $isLast) {
                    Log::notice('Gemini model unavailable; trying the next model.', [
                        'model' => $model,
                        'next_model' => $models[$index + 1],
                        'reason' => $failure->getMessage(),
                    ]);
                }

                continue;
            }

            Cache::forget(self::COOLDOWN_KEY_PREFIX.$model);

            return $result;
        }

        throw $this->failureOfAllModels($failures);
    }

    private function modelCode(string $model): string
    {
        return Str::after(trim($model), 'models/');
    }

    /**
     * The primary model and then the fallback models, except that models still cooling down after a failure go last.
     *
     * @return non-empty-list<string>
     */
    private function modelsInTryOrder(): array
    {
        $models = [$this->model(), ...$this->fallbackModels()];
        $coolingDown = array_filter($models, fn (string $model): bool => Cache::has(self::COOLDOWN_KEY_PREFIX.$model));

        return [...array_diff($models, $coolingDown), ...$coolingDown];
    }

    /**
     * Moves a model that just failed to the end of the try order for the configured number of seconds.
     */
    private function startCooldown(string $model): void
    {
        $seconds = (int) config('services.gemini.model_cooldown');

        if ($seconds > 0) {
            Cache::put(self::COOLDOWN_KEY_PREFIX.$model, true, $seconds);
        }
    }

    /**
     * The error for a request that no model could answer: the model's own error when only one model was
     * involved, otherwise a summary that names every model and why it failed.
     *
     * @param  array<string, AiUnavailableException|AiRateLimitedException|AiModelNotFoundException|null>  $failures  by model, in try order; null when no time was left to try it
     */
    private function failureOfAllModels(array $failures): AiException
    {
        $tried = array_filter($failures);

        if (count($failures) === 1 && count($tried) === 1) {
            return $tried[array_key_first($tried)];
        }

        $details = [];

        foreach ($failures as $model => $failure) {
            $details[] = $model.': '.match (true) {
                $failure === null => 'not tried, time ran out',
                $failure instanceof AiRateLimitedException => 'rate limit reached, HTTP 429',
                $failure instanceof AiModelNotFoundException => 'not available to this API key, HTTP 404',
                $failure instanceof AiUnavailableException => $failure->detail ?? 'unavailable',
            };
        }

        $summary = sprintf('None of the configured Gemini models could answer right now (%s).', implode('; ', $details));
        $everyModelFailedWith = fn (string $type): bool => count($tried) === count($failures)
            && collect($tried)->every(fn (AiException $failure): bool => $failure instanceof $type);

        return match (true) {
            $everyModelFailedWith(AiRateLimitedException::class) => new AiRateLimitedException($summary.' Wait a minute and retry, or use the rule-based fallback.'),
            $everyModelFailedWith(AiModelNotFoundException::class) => new AiModelNotFoundException($summary.' Check GEMINI_MODEL and GEMINI_FALLBACK_MODELS in the backend .env file.'),
            default => new AiUnavailableException($summary.' Please retry shortly.'),
        };
    }

    /**
     * @param  array<string, mixed>  $responseSchema
     * @return array{data: array<string, mixed>, model: string, usage: array<string, mixed>|null}
     */
    private function generateWithModel(string $model, string $systemInstruction, string $prompt, array $responseSchema, ?Deadline $deadline, int $maxTries): array
    {
        $schema = config('services.gemini.use_response_schema') ? $responseSchema : null;
        $thinkingLevel = $this->thinkingLevel();
        $response = $this->send($model, $this->payload($systemInstruction, $prompt, $schema, $thinkingLevel), $deadline, $maxTries);

        if ($thinkingLevel !== null && $response->status() === 400 && $this->complainsAbout($response, ['thinking'])) {
            Log::notice('Gemini rejected the thinking configuration; retrying with the model default.', ['model' => $model]);
            $thinkingLevel = null;
            $response = $this->send($model, $this->payload($systemInstruction, $prompt, $schema, null), $deadline, $maxTries);
        }

        if ($schema !== null && $response->status() === 400 && $this->complainsAbout($response, ['schema'])) {
            Log::notice('Gemini rejected the response schema; retrying in plain JSON mode.', ['model' => $model]);
            $response = $this->send($model, $this->payload($systemInstruction, $prompt, null, $thinkingLevel), $deadline, $maxTries);
        }

        $this->guardAgainstFailure($response, $model);

        $body = $response->json();

        return [
            'data' => $this->extractJson(is_array($body) ? $body : []),
            'model' => (string) ($body['modelVersion'] ?? $model),
            'usage' => $body['usageMetadata'] ?? null,
        ];
    }

    /**
     * Configured reasoning effort, or null to use the model default.
     */
    private function thinkingLevel(): ?string
    {
        $level = mb_strtolower(trim((string) config('services.gemini.thinking_level')));

        return in_array($level, self::THINKING_LEVELS, true) ? $level : null;
    }

    private function maxTries(): int
    {
        return max(1, (int) config('services.gemini.max_retries') + 1);
    }

    /**
     * @param  array<string, mixed>|null  $responseSchema  null requests plain JSON mode
     * @return array<string, mixed>
     */
    private function payload(string $systemInstruction, string $prompt, ?array $responseSchema, ?string $thinkingLevel): array
    {
        $generationConfig = [
            'responseMimeType' => 'application/json',
            'temperature' => (float) config('services.gemini.temperature'),
            'maxOutputTokens' => (int) config('services.gemini.max_output_tokens'),
        ];

        if ($responseSchema !== null) {
            $generationConfig['responseJsonSchema'] = $responseSchema;
        }

        if ($thinkingLevel !== null) {
            $generationConfig['thinkingConfig'] = ['thinkingLevel' => $thinkingLevel];
        }

        return [
            'systemInstruction' => ['parts' => [['text' => $systemInstruction]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
            'generationConfig' => $generationConfig,
        ];
    }

    /**
     * Sends one generateContent request, retrying transient failures while tries and time remain.
     * A timeout is not retried: an overloaded model rarely recovers within one request.
     *
     * @param  array<string, mixed>  $payload
     */
    private function send(string $model, array $payload, ?Deadline $deadline, int $maxTries): Response
    {
        for ($try = 1; ; $try++) {
            $timeout = $this->timeoutFor($model, $deadline);

            try {
                $response = Http::baseUrl(rtrim((string) config('services.gemini.base_url'), '/'))
                    ->withHeaders(['x-goog-api-key' => (string) config('services.gemini.api_key')])
                    ->acceptJson()
                    ->asJson()
                    ->timeout($timeout)
                    ->connectTimeout(min($timeout, max(1, (int) config('services.gemini.connect_timeout'))))
                    ->post(sprintf('models/%s:generateContent', $model), $payload);
            } catch (ConnectionException $exception) {
                $timedOut = str_contains($exception->getMessage(), 'timed out');

                if (! $timedOut && $try < $maxTries && $this->pauseBeforeRetry($try, null, $deadline)) {
                    continue;
                }

                Log::warning('Gemini connection failed.', ['model' => $model, 'timeout_seconds' => $timeout, 'error' => Str::limit($exception->getMessage(), 200)]);

                throw new AiUnavailableException(
                    sprintf('Gemini (%s) could not be reached or did not respond in time. Please retry shortly.', $model),
                    $timedOut ? sprintf('no response within %d s', $timeout) : 'could not be reached',
                );
            }

            if ($try < $maxTries && in_array($response->status(), self::RETRYABLE_STATUSES, true) && $this->pauseBeforeRetry($try, $response, $deadline)) {
                continue;
            }

            return $response;
        }
    }

    private function hasTimeForCall(?Deadline $deadline): bool
    {
        return $deadline === null || floor($deadline->remainingSeconds()) >= self::MIN_CALL_SECONDS;
    }

    /**
     * The configured timeout, capped by the time left before the deadline.
     *
     * @throws AiUnavailableException when too little time is left to start another call
     */
    private function timeoutFor(string $model, ?Deadline $deadline): int
    {
        $timeout = max(1, (int) config('services.gemini.timeout'));

        if ($deadline === null) {
            return $timeout;
        }

        $remaining = (int) floor($deadline->remainingSeconds());

        if ($remaining < self::MIN_CALL_SECONDS) {
            throw new AiUnavailableException(sprintf('Gemini (%s) did not respond within the time allowed for one request. Please retry shortly.', $model), 'time ran out');
        }

        return min($timeout, $remaining);
    }

    /**
     * Waits before another try, unless the wait would leave too little time for it.
     */
    private function pauseBeforeRetry(int $try, ?Response $response, ?Deadline $deadline): bool
    {
        $delayMilliseconds = $this->retryDelay($try, $response);

        if ($deadline !== null && $deadline->remainingSeconds() - $delayMilliseconds / 1000 < self::MIN_CALL_SECONDS) {
            return false;
        }

        Sleep::for($delayMilliseconds)->milliseconds();

        return true;
    }

    private function retryDelay(int $try, ?Response $response): int
    {
        $retryAfter = $response?->header('Retry-After');

        if (is_numeric($retryAfter)) {
            return (int) min(10_000, (float) $retryAfter * 1000);
        }

        return (int) config('services.gemini.retry_delay_ms') * $try;
    }

    /**
     * @param  list<string>  $keywords
     */
    private function complainsAbout(Response $response, array $keywords): bool
    {
        $message = mb_strtolower((string) $response->json('error.message'));

        foreach ($keywords as $keyword) {
            if (str_contains($message, $keyword)) {
                return true;
            }
        }

        return false;
    }

    private function guardAgainstFailure(Response $response, string $model): void
    {
        if ($response->successful()) {
            return;
        }

        $status = $response->status();

        Log::warning('Gemini request failed.', [
            'status' => $status,
            'error_status' => $response->json('error.status'),
            'error_message' => Str::limit((string) $response->json('error.message'), 300),
            'model' => $model,
        ]);

        throw match (true) {
            $status === 429 => new AiRateLimitedException,
            $status >= 500 => new AiUnavailableException(
                sprintf('Gemini (%s) is temporarily unavailable or overloaded (HTTP %d). Please retry shortly.', $model, $status),
                sprintf('%s, HTTP %d', $status === 503 ? 'overloaded' : 'server error', $status),
            ),
            $status === 404 => new AiModelNotFoundException(sprintf('Gemini model "%s" is not available to this API key (HTTP 404). Check GEMINI_MODEL and GEMINI_FALLBACK_MODELS in the backend .env file.', $model)),
            in_array($status, [401, 403], true) => new AiRequestRejectedException('Gemini rejected the API key (HTTP '.$status.'). Check GEMINI_API_KEY in the backend .env file.'),
            default => new AiRequestRejectedException(sprintf('Gemini rejected the request (HTTP %d): %s', $status, Str::limit((string) $response->json('error.message'), 200))),
        };
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function extractJson(array $body): array
    {
        if (isset($body['promptFeedback']['blockReason'])) {
            throw new AiInvalidResponseException(sprintf('the request was blocked by the provider (%s).', $body['promptFeedback']['blockReason']));
        }

        $candidate = $body['candidates'][0] ?? null;

        if (! is_array($candidate)) {
            throw new AiInvalidResponseException('the response contained no candidates.');
        }

        $finishReason = $candidate['finishReason'] ?? null;

        if (in_array($finishReason, self::BLOCKING_FINISH_REASONS, true)) {
            throw new AiInvalidResponseException(sprintf('generation was stopped by the provider (%s).', $finishReason));
        }

        if ($finishReason === 'MAX_TOKENS') {
            throw new AiInvalidResponseException('the output was truncated because it reached the token limit (GEMINI_MAX_OUTPUT_TOKENS).');
        }

        $text = '';

        foreach ($candidate['content']['parts'] ?? [] as $part) {
            if (isset($part['text']) && empty($part['thought'])) {
                $text .= $part['text'];
            }
        }

        $text = trim($text);

        if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/s', $text, $matches) === 1) {
            $text = $matches[1];
        }

        if ($text === '') {
            throw new AiInvalidResponseException('the response was empty.');
        }

        try {
            $data = json_decode($text, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new AiInvalidResponseException('the output was not valid JSON.');
        }

        if (! is_array($data) || array_is_list($data)) {
            throw new AiInvalidResponseException('the output was not a JSON object.');
        }

        return $data;
    }
}
