<?php

namespace App\Services\AI;

use App\Enums\RecommendationScope;
use App\Enums\RecommendationSource;
use App\Models\AiRecommendation;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Services\AI\Contracts\AiProvider;
use App\Services\AI\Exceptions\AiDisabledException;
use App\Services\AI\Exceptions\AiException;
use App\Services\AI\Exceptions\AiInvalidResponseException;
use App\Services\AI\Exceptions\AiNotConfiguredException;
use App\Services\Settings\SettingsService;
use Closure;
use Illuminate\Support\Facades\Log;

/**
 * Generates, validates and stores AI recommendations (student) and insights (class and institution).
 *
 * Gemini output is accepted only after validation, and every request runs within the AI time budget
 * (analyzer.ai.request_time_budget). Fallback output is generated only on explicit request and is
 * always labelled as such.
 */
class RecommendationService
{
    /**
     * How much longer than the time budget PHP may run, so the budget (not PHP's execution time limit)
     * decides when a slow provider is abandoned and the request still ends with a JSON response.
     */
    private const EXECUTION_TIME_MARGIN_SECONDS = 20;

    public function __construct(
        private readonly AiProvider $provider,
        private readonly SettingsService $settings,
        private readonly StudentAiPayloadBuilder $studentPayloads,
        private readonly GroupAiPayloadBuilder $groupPayloads,
        private readonly PromptFactory $prompts,
        private readonly AiResponseValidator $validator,
        private readonly FallbackRecommendationGenerator $fallback,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function status(): array
    {
        $environmentEnabled = (bool) config('analyzer.ai.enabled');
        $settingEnabled = $this->settings->current()->aiEnabled;
        $configured = $this->provider->isConfigured();
        $ready = $environmentEnabled && $settingEnabled && $configured;

        return [
            'provider' => $this->provider->name(),
            'provider_label' => 'Google Gemini',
            'model' => $this->provider->model(),
            'fallback_models' => $this->provider->fallbackModels(),
            'environment_enabled' => $environmentEnabled,
            'setting_enabled' => $settingEnabled,
            'configured' => $configured,
            'ready' => $ready,
            'status' => match (true) {
                $ready => 'ready',
                ! $environmentEnabled || ! $settingEnabled => 'disabled',
                default => 'not_configured',
            },
            'message' => match (true) {
                $ready => 'Gemini is configured. Recommendations are generated on demand and validated before display.',
                ! $environmentEnabled => 'AI is disabled by AI_ENABLED=false in the backend .env file.',
                ! $settingEnabled => 'AI is switched off on the Settings page.',
                default => 'Gemini is not configured: add GEMINI_API_KEY to the backend .env file and run "php artisan config:clear".',
            },
            'fallback_available' => true,
        ];
    }

    public function generateForStudent(Student $student): AiRecommendation
    {
        $context = $this->studentPayloads->build($student);

        return $this->generate(
            RecommendationScope::Student,
            $context,
            fn (string $retryNotice): string => $this->prompts->studentPrompt($context->payload).$retryNotice,
            AiResponseSchemas::student(),
            fn (array $data, bool $finalAttempt): array => $this->validator->validateStudent($data, $context, $finalAttempt),
            ['student_id' => $student->id],
        );
    }

    public function fallbackForStudent(Student $student): AiRecommendation
    {
        $context = $this->studentPayloads->build($student);

        return $this->store(RecommendationScope::Student, RecommendationSource::Fallback, $context, $this->fallback->student($context), [], null, ['student_id' => $student->id]);
    }

    public function generateForGroup(?SchoolClass $class): AiRecommendation
    {
        $context = $this->groupPayloads->build($class);

        return $this->generate(
            $class === null ? RecommendationScope::Institution : RecommendationScope::SchoolClass,
            $context,
            fn (string $retryNotice): string => $this->prompts->groupPrompt($context->payload).$retryNotice,
            AiResponseSchemas::group(),
            fn (array $data, bool $finalAttempt): array => $this->validator->validateGroup($data, $context, $finalAttempt),
            ['school_class_id' => $class?->id],
        );
    }

    public function fallbackForGroup(?SchoolClass $class): AiRecommendation
    {
        $context = $this->groupPayloads->build($class);

        return $this->store(
            $class === null ? RecommendationScope::Institution : RecommendationScope::SchoolClass,
            RecommendationSource::Fallback,
            $context,
            $this->fallback->group($context),
            [],
            null,
            ['school_class_id' => $class?->id],
        );
    }

    public function latest(RecommendationScope $scope, ?int $studentId = null, ?int $classId = null): ?AiRecommendation
    {
        return AiRecommendation::query()
            ->with('student:id,student_code,name', 'schoolClass:id,name')
            ->where('scope', $scope)
            ->when($studentId !== null, fn ($query) => $query->where('student_id', $studentId))
            ->when($scope === RecommendationScope::SchoolClass, fn ($query) => $query->where('school_class_id', $classId))
            ->latest('generated_at')
            ->latest('id')
            ->first();
    }

    /**
     * Whether the analytics behind a recommendation have changed since it was generated.
     */
    public function isStale(AiRecommendation $recommendation): bool
    {
        $student = $recommendation->student_id === null ? null : Student::query()->find($recommendation->student_id);
        $class = $recommendation->school_class_id === null ? null : SchoolClass::query()->find($recommendation->school_class_id);

        $context = match ($recommendation->scope) {
            RecommendationScope::Student => $student === null ? null : $this->studentPayloads->build($student),
            RecommendationScope::SchoolClass => $class === null ? null : $this->groupPayloads->build($class),
            RecommendationScope::Institution => $this->groupPayloads->build(null),
        };

        return $context === null || $this->hash($context->payload) !== $recommendation->input_hash;
    }

    /**
     * @return array{ok: bool, model: string, latency_ms: int}
     */
    public function testConnection(): array
    {
        $this->ensureReady();
        $deadline = $this->startDeadline();
        $started = hrtime(true);
        $result = $this->provider->generateJson(
            'You are a connectivity check. Reply only with the requested JSON.',
            'Return exactly {"status": "ok"}.',
            AiResponseSchemas::connectionTest(),
            $deadline,
        );

        if (($result['data']['status'] ?? null) !== 'ok') {
            throw new AiInvalidResponseException('the connectivity check did not return the expected JSON.');
        }

        return ['ok' => true, 'model' => $result['model'], 'latency_ms' => (int) ((hrtime(true) - $started) / 1_000_000)];
    }

    /**
     * The first answer is validated strictly. When it is rejected, one retry is made if at least as much
     * time remains as the first attempt took, and the retry may have unverifiable summary figures
     * redacted. When the first answer was rejected only for such figures, its redacted copy is used if
     * there is no time for the retry or the retry fails.
     *
     * @param  Closure(string): string  $prompt  receives the retry notice ('' on the first attempt)
     * @param  array<string, mixed>  $schema
     * @param  Closure(array<string, mixed>, bool): array{content: array<string, mixed>, notes: list<string>}  $validate  receives whether unverifiable summary figures may be redacted
     * @param  array<string, int|null>  $owner
     */
    private function generate(RecommendationScope $scope, GroundingContext $context, Closure $prompt, array $schema, Closure $validate, array $owner): AiRecommendation
    {
        $this->ensureReady();
        $deadline = $this->startDeadline();
        $first = null;

        try {
            $first = $this->provider->generateJson($this->prompts->systemInstruction(), $prompt(''), $schema, $deadline);

            return $this->storeGemini($scope, $context, $validate($first['data'], false), $first['model'], $owner);
        } catch (AiInvalidResponseException $rejection) {
            $this->logRejection($scope, 1, $first['model'] ?? null, $rejection);
        }

        $redacted = $first === null ? null : $this->validateWithRedaction($validate, $first);

        if ($deadline->remainingSeconds() < $deadline->elapsedSeconds()) {
            if ($redacted === null) {
                throw $rejection;
            }

            return $this->storeRedacted($scope, $context, $redacted, $owner, 'there is not enough time left for a retry');
        }

        $retry = null;

        try {
            $retry = $this->provider->generateJson($this->prompts->systemInstruction(), $prompt($this->prompts->retryNotice($rejection->reason)), $schema, $deadline);

            return $this->storeGemini($scope, $context, $validate($retry['data'], true), $retry['model'], $owner);
        } catch (AiException $exception) {
            if ($exception instanceof AiInvalidResponseException) {
                $this->logRejection($scope, 2, $retry['model'] ?? null, $exception);
            }

            if ($redacted === null) {
                throw $exception;
            }

            return $this->storeRedacted($scope, $context, $redacted, $owner, 'the retry failed: '.$exception->getMessage());
        }
    }

    /**
     * Starts the time budget for one AI request and makes sure PHP does not end the request first.
     *
     * PHP's max_execution_time (30 s by default under PHP-FPM) counts wall-clock time on some platforms
     * (Windows, macOS on Apple silicon), including time spent waiting for the provider, and terminates
     * the worker when it runs out, which the web server reports as a 502. An unlimited limit (0, as in
     * the CLI) is left alone.
     */
    private function startDeadline(): Deadline
    {
        $budget = max(10, (int) config('analyzer.ai.request_time_budget'));
        $executionLimit = $budget + self::EXECUTION_TIME_MARGIN_SECONDS;
        $currentLimit = (int) ini_get('max_execution_time');

        if ($currentLimit > 0 && $currentLimit < $executionLimit && function_exists('set_time_limit')) {
            set_time_limit($executionLimit);
        }

        return Deadline::in($budget);
    }

    /**
     * The answer with unverifiable summary figures redacted, or null when redaction cannot make it valid.
     *
     * @param  Closure(array<string, mixed>, bool): array{content: array<string, mixed>, notes: list<string>}  $validate
     * @param  array{data: array<string, mixed>, model: string, usage: array<string, mixed>|null}  $answer
     * @return array{content: array<string, mixed>, notes: list<string>, model: string}|null
     */
    private function validateWithRedaction(Closure $validate, array $answer): ?array
    {
        try {
            return $validate($answer['data'], true) + ['model' => $answer['model']];
        } catch (AiInvalidResponseException) {
            return null;
        }
    }

    /**
     * @param  array{content: array<string, mixed>, notes: list<string>}  $validated
     * @param  array<string, int|null>  $owner
     */
    private function storeGemini(RecommendationScope $scope, GroundingContext $context, array $validated, string $model, array $owner): AiRecommendation
    {
        return $this->store($scope, RecommendationSource::Gemini, $context, $validated['content'], $validated['notes'], $model, $owner);
    }

    /**
     * @param  array{content: array<string, mixed>, notes: list<string>, model: string}  $redacted
     * @param  array<string, int|null>  $owner
     */
    private function storeRedacted(RecommendationScope $scope, GroundingContext $context, array $redacted, array $owner, string $reason): AiRecommendation
    {
        Log::notice('Using the first Gemini answer with unverifiable summary figures redacted.', ['scope' => $scope->value, 'model' => $redacted['model'], 'reason' => $reason]);

        return $this->storeGemini($scope, $context, $redacted, $redacted['model'], $owner);
    }

    private function logRejection(RecommendationScope $scope, int $attempt, ?string $model, AiInvalidResponseException $exception): void
    {
        Log::warning('Gemini output rejected by validation.', [
            'scope' => $scope->value,
            'attempt' => $attempt,
            'model' => $model ?? $this->provider->model(),
            'reason' => $exception->reason,
        ]);
    }

    /**
     * @param  array<string, mixed>  $content
     * @param  list<string>  $notes
     * @param  array<string, int|null>  $owner
     */
    private function store(RecommendationScope $scope, RecommendationSource $source, GroundingContext $context, array $content, array $notes, ?string $model, array $owner): AiRecommendation
    {
        $recommendation = AiRecommendation::query()->create($owner + [
            'scope' => $scope,
            'source' => $source,
            'provider' => $source === RecommendationSource::Gemini ? $this->provider->name() : null,
            'model' => $model,
            'content' => $content,
            'input_payload' => $context->payload,
            'input_hash' => $this->hash($context->payload),
            'validation_notes' => $notes,
            'generated_at' => now(),
        ]);

        return $recommendation->load('student:id,student_code,name', 'schoolClass:id,name');
    }

    private function ensureReady(): void
    {
        if (! config('analyzer.ai.enabled') || ! $this->settings->current()->aiEnabled) {
            throw new AiDisabledException;
        }

        if (! $this->provider->isConfigured()) {
            throw new AiNotConfiguredException;
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function hash(array $payload): string
    {
        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    }
}
