<?php

use App\Enums\RecommendationSource;
use App\Models\AiRecommendation;
use App\Models\ApplicationSetting;
use App\Models\Student;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\Support\DatasetFactory;

const GEMINI_URL = 'generativelanguage.googleapis.com/v1beta/models/gemini-test-model:generateContent';

function geminiModelUrl(string $model): string
{
    return "generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";
}

function configureGemini(): void
{
    config([
        'services.gemini.api_key' => 'test-key',
        'services.gemini.model' => 'gemini-test-model',
        'services.gemini.base_url' => 'https://generativelanguage.googleapis.com/v1beta',
        'services.gemini.max_retries' => 2,
        'services.gemini.thinking_level' => 'low',
        'services.gemini.fallback_models' => null,
    ]);
    Http::preventStrayRequests();
    Sleep::fake();
}

function importLearners(): Student
{
    importDataset([
        ...DatasetFactory::cohort(1, fn (int $student, string $subject, string $topic) => $topic === 'Algebra' ? 42 : 76, ['prefix' => 'S']),
        ...DatasetFactory::cohort(3, fn (int $student) => 60 + $student * 5, ['prefix' => 'T']),
    ]);

    return Student::query()->where('student_code', 'S001')->sole();
}

function geminiReply(array|string $content, string $model = 'gemini-test-model'): array
{
    return [
        'candidates' => [[
            'content' => ['role' => 'model', 'parts' => [['text' => is_array($content) ? json_encode($content) : $content]]],
            'finishReason' => 'STOP',
        ]],
        'modelVersion' => $model,
    ];
}

function promptData(Request $request): array
{
    preg_match('/<<<DATA\s*(.*?)\s*DATA>>>/s', $request['contents'][0]['parts'][0]['text'], $matches);

    return json_decode($matches[1], true);
}

/**
 * A response a well-behaved model could produce from the DATA block of the prompt.
 */
function studentContent(array $data, array $overrides = []): array
{
    $gap = collect($data['topics'])->firstWhere('severity', '!==', null);

    return array_replace([
        'summary' => sprintf('The learner averages %s%% overall.', $data['overall']['average_percentage']),
        'strengths' => [['subject' => 'Science', 'evidence' => 'Science is at or above the benchmark.']],
        'learning_gaps' => [[
            'subject' => $gap['subject'],
            'topic' => $gap['topic'],
            'observed_performance' => $gap['average_percentage'],
            'severity' => $gap['severity'],
            'evidence' => sprintf('Topic average %s%%.', $gap['average_percentage']),
        ]],
        'priority_subjects' => [['subject' => $gap['subject'], 'reason' => 'Contains the weakest topic.']],
        'recommendations' => [['priority' => 'High', 'subject' => $gap['subject'], 'topic' => $gap['topic'], 'action' => 'Practise core problems daily.', 'reason' => 'The topic is below the benchmark.', 'duration' => '1 week']],
        'practice_activities' => [['topic' => $gap['topic'], 'activity' => 'Ten graded questions.']],
        'study_plan' => [['day' => 1, 'focus' => $gap['topic'], 'activity' => 'Review notes.', 'duration_minutes' => 30]],
        'follow_up_assessments' => [['topic' => $gap['topic'], 'suggestion' => 'Short quiz.', 'timing' => 'In 2 weeks']],
        'teacher_summary' => 'Focus support on the weakest topic.',
        'limitations' => ['Only three assessments are available.'],
    ], $overrides);
}

/**
 * A fake Gemini model that records [model, timeout] for every call, then either answers with grounded
 * content or times out after moving the frozen clock past its timeout.
 *
 * @param  list<array{string, int}>  $calls
 */
function fakeGeminiModel(string $model, array &$calls, bool $timesOut = false): Closure
{
    return function (Request $request, array $options) use ($model, &$calls, $timesOut) {
        $calls[] = [$model, $options['timeout']];

        if ($timesOut) {
            test()->travel($options['timeout'])->seconds();

            return Http::failedConnection('cURL error 28: Operation timed out')($request);
        }

        return Http::response(geminiReply(studentContent(promptData($request)), $model));
    };
}

it('generates validated Gemini recommendations without sending the student name or ID', function () {
    configureGemini();
    $student = importLearners();
    Http::fake([GEMINI_URL => fn (Request $request) => Http::response(geminiReply(studentContent(promptData($request))))]);

    $this->postJson("/api/ai/students/{$student->id}/recommendations")
        ->assertCreated()
        ->assertJsonPath('data.source', 'gemini')
        ->assertJsonPath('data.is_ai_generated', true)
        ->assertJsonPath('data.model', 'gemini-test-model')
        ->assertJsonPath('data.content.learning_gaps.0.topic', 'Algebra')
        ->assertJsonPath('data.content.learning_gaps.0.observed_performance', 42)
        ->assertJsonPath('data.validation_notes', []);

    Http::assertSent(fn (Request $request) => $request->hasHeader('x-goog-api-key', 'test-key')
        && ! str_contains($request->url(), 'test-key')
        && ! str_contains($request->body(), 'Learner S001')
        && ! str_contains($request->body(), 'S001')
        && str_contains($request->body(), 'untrusted'));

    expect(AiRecommendation::sole()->source)->toBe(RecommendationSource::Gemini);
});

it('corrects a learning-gap figure that contradicts the database', function () {
    configureGemini();
    $student = importLearners();
    Http::fake([GEMINI_URL => function (Request $request) {
        $content = studentContent(promptData($request));
        $content['learning_gaps'][0]['observed_performance'] = 99;
        $content['learning_gaps'][0]['severity'] = 'Low';

        return Http::response(geminiReply($content));
    }]);

    $response = $this->postJson("/api/ai/students/{$student->id}/recommendations")
        ->assertCreated()
        ->assertJsonPath('data.content.learning_gaps.0.observed_performance', 42)
        ->assertJsonPath('data.content.learning_gaps.0.severity', 'Moderate');

    expect($response->json('data.validation_notes'))->toBe([
        'Corrected the observed performance for Mathematics / Algebra from 99.0% to the database value 42.0%.',
        'Corrected the severity for Mathematics / Algebra from Low to Moderate using the configured bands.',
    ]);
});

it('removes items about subjects that are not in the data', function () {
    configureGemini();
    $student = importLearners();
    Http::fake([GEMINI_URL => fn (Request $request) => Http::response(geminiReply(studentContent(promptData($request), [
        'strengths' => [['subject' => 'Astronomy', 'evidence' => 'Excellent results.']],
    ])))]);

    $response = $this->postJson("/api/ai/students/{$student->id}/recommendations")
        ->assertCreated()
        ->assertJsonPath('data.content.strengths', []);

    expect($response->json('data.validation_notes'))->toContain('Removed a strength for "Astronomy": the subject is not in the student data.');
});

it('retries once and accepts a corrected answer when the summary cites figures not in the data', function () {
    configureGemini();
    $student = importLearners();
    Http::fake([GEMINI_URL => function (Request $request) {
        static $attempt = 0;
        $attempt++;

        return Http::response(geminiReply(studentContent(promptData($request), $attempt === 1 ? ['summary' => 'The learner averages 99.9% overall.'] : [])));
    }]);

    $this->postJson("/api/ai/students/{$student->id}/recommendations")->assertCreated();

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request) => str_contains($request->body(), 'your previous answer was rejected'));
});

it('returns 502 after a retry when Gemini keeps returning invalid JSON', function () {
    configureGemini();
    $student = importLearners();
    Http::fake([GEMINI_URL => Http::response(geminiReply('this is not json'))]);

    $this->postJson("/api/ai/students/{$student->id}/recommendations")
        ->assertStatus(502)
        ->assertJsonPath('code', 'ai_invalid_response')
        ->assertJsonPath('fallback_available', true)
        ->assertJsonPath('message', 'Gemini returned a response that failed validation, so it was not saved or displayed: the output was not valid JSON.');

    Http::assertSentCount(2);
    expect(AiRecommendation::count())->toBe(0);
});

it('returns 502 when the response is missing required fields', function () {
    configureGemini();
    $student = importLearners();
    Http::fake([GEMINI_URL => Http::response(geminiReply(['summary' => 'Only a summary.']))]);

    $response = $this->postJson("/api/ai/students/{$student->id}/recommendations")->assertStatus(502);

    expect($response->json('message'))->toContain('did not match the required structure');
});

it('rejects clinical or diagnostic language with 502', function () {
    configureGemini();
    $student = importLearners();
    Http::fake([GEMINI_URL => fn (Request $request) => Http::response(geminiReply(studentContent(promptData($request), [
        'teacher_summary' => 'The pattern suggests possible ADHD.',
    ])))]);

    $this->postJson("/api/ai/students/{$student->id}/recommendations")
        ->assertStatus(502)
        ->assertJsonPath('message', 'Gemini returned a response that failed validation, so it was not saved or displayed: it contained clinical or diagnostic language, which is not permitted.');
});

it('returns 429 when Gemini keeps rate-limiting the request', function () {
    configureGemini();
    $student = importLearners();
    Http::fake([GEMINI_URL => Http::response(['error' => ['code' => 429, 'status' => 'RESOURCE_EXHAUSTED', 'message' => 'Quota exceeded.']], 429)]);

    $this->postJson("/api/ai/students/{$student->id}/recommendations")
        ->assertTooManyRequests()
        ->assertJsonPath('code', 'ai_rate_limited')
        ->assertJsonPath('retryable', true);

    Http::assertSentCount(3);
});

it('returns 502 with guidance when Gemini rejects the API key', function () {
    configureGemini();
    $student = importLearners();
    Http::fake([GEMINI_URL => Http::response(['error' => ['code' => 403, 'message' => 'API key not valid.']], 403)]);

    $this->postJson("/api/ai/students/{$student->id}/recommendations")
        ->assertStatus(502)
        ->assertJsonPath('code', 'ai_request_rejected')
        ->assertJsonPath('message', 'Gemini rejected the API key (HTTP 403). Check GEMINI_API_KEY in the backend .env file.');

    Http::assertSentCount(1);
});

it('returns 503 with setup guidance when no API key is configured', function () {
    configureGemini();
    config(['services.gemini.api_key' => null]);
    $student = importLearners();
    Http::fake();

    $this->postJson("/api/ai/students/{$student->id}/recommendations")
        ->assertServiceUnavailable()
        ->assertJsonPath('code', 'ai_not_configured')
        ->assertJsonPath('fallback_available', true);

    Http::assertNothingSent();
});

it('returns 503 when AI is switched off in settings', function () {
    configureGemini();
    $student = importLearners();
    ApplicationSetting::query()->create(['key' => 'ai_enabled', 'value' => false]);
    Http::fake();

    $this->postJson("/api/ai/students/{$student->id}/recommendations")
        ->assertServiceUnavailable()
        ->assertJsonPath('code', 'ai_disabled');

    Http::assertNothingSent();
});

it('generates a clearly labelled rule-based fallback without calling Gemini', function () {
    configureGemini();
    $student = importLearners();
    Http::fake();

    $response = $this->postJson("/api/ai/students/{$student->id}/recommendations/fallback")
        ->assertCreated()
        ->assertJsonPath('data.source', 'fallback')
        ->assertJsonPath('data.is_ai_generated', false)
        ->assertJsonPath('data.source_label', 'Rule-based fallback — not generated by Gemini')
        ->assertJsonPath('data.content.learning_gaps.0.topic', 'Algebra');

    expect($response->json('data.content.limitations.0'))->toBe('Generated by rule-based templates from database values. Gemini was not used.');
    Http::assertNothingSent();
});

it('maps anonymous learner references in class insights back to students', function () {
    configureGemini();
    importDataset([
        ...DatasetFactory::cohort(1, fn (int $student, string $subject, string $topic) => $topic === 'Algebra' ? 30 : 76, ['prefix' => 'S']),
        ...DatasetFactory::cohort(3, fn (int $student) => 60 + $student * 5, ['prefix' => 'T']),
    ]);
    $classId = $this->getJson('/api/lookups')->json('data.classes.0.id');
    Http::fake([GEMINI_URL => function (Request $request) {
        $data = promptData($request);

        return Http::response(geminiReply([
            'summary' => sprintf('The class averages %s%%.', $data['overview']['average_percentage']),
            'strengths' => [],
            'learning_gaps' => [],
            'subjects_needing_attention' => [],
            'trend_observations' => [],
            'recommendations' => [['priority' => 'High', 'subject' => '', 'topic' => '', 'action' => 'Run small-group reviews.', 'reason' => 'Some learners need support.', 'duration' => '2 weeks']],
            'students_for_review' => [['learner_ref' => $data['students_for_review'][0]['learner_ref'], 'reason' => 'Has a high-severity gap.'], ['learner_ref' => 'L99', 'reason' => 'Invented.']],
            'teacher_summary' => 'Review the flagged learners.',
            'limitations' => [],
        ]));
    }]);

    $response = $this->postJson("/api/ai/classes/{$classId}/insights")
        ->assertCreated()
        ->assertJsonPath('data.scope', 'class')
        ->assertJsonPath('data.content.students_for_review.0.learner_ref', 'L01')
        ->assertJsonPath('data.content.students_for_review.0.student_code', 'S001')
        ->assertJsonCount(1, 'data.content.students_for_review');

    expect($response->json('data.validation_notes'))->toBe(['Removed an unknown learner reference "L99".']);
    Http::assertSent(fn (Request $request) => ! str_contains($request->body(), 'S001') && ! str_contains($request->body(), 'Learner S'));
});

it('marks the latest recommendation as stale after new data is imported', function () {
    configureGemini();
    $student = importLearners();
    $this->postJson("/api/ai/students/{$student->id}/recommendations/fallback")->assertCreated();

    $this->getJson("/api/ai/students/{$student->id}/recommendations/latest")->assertOk()->assertJsonPath('meta.is_stale', false);

    importDataset([DatasetFactory::row(['student_id' => 'S001', 'student_name' => 'Learner S001', 'subject' => 'Mathematics', 'topic' => 'Algebra', 'assessment_name' => 'Unit Test 4', 'assessment_date' => '2026-10-20', 'score' => '90', 'max_score' => '100'])], 'more.csv');

    $this->getJson("/api/ai/students/{$student->id}/recommendations/latest")->assertOk()->assertJsonPath('meta.is_stale', true);
});

it('reports the provider status without the API key', function () {
    configureGemini();

    $response = $this->getJson('/api/ai/status')
        ->assertOk()
        ->assertJsonPath('data.provider', 'gemini')
        ->assertJsonPath('data.configured', true)
        ->assertJsonPath('data.ready', true);

    expect($response->getContent())->not->toContain('test-key');
});

it('lists the fallback models in the provider status without the primary model or duplicates', function () {
    configureGemini();
    config(['services.gemini.fallback_models' => ' gemini-fallback-model, gemini-test-model,models/gemini-lite-model,gemini-fallback-model,']);

    $this->getJson('/api/ai/status')
        ->assertOk()
        ->assertJsonPath('data.fallback_models', ['gemini-fallback-model', 'gemini-lite-model']);
});

it('asks Gemini for low reasoning effort to keep responses fast', function () {
    configureGemini();
    $student = importLearners();
    Http::fake([GEMINI_URL => fn (Request $request) => Http::response(geminiReply(studentContent(promptData($request))))]);

    $this->postJson("/api/ai/students/{$student->id}/recommendations")->assertCreated();

    Http::assertSent(fn (Request $request) => $request['generationConfig']['thinkingConfig'] === ['thinkingLevel' => 'low']);
});

it('retries without the thinking configuration when the model does not support it', function () {
    configureGemini();
    $student = importLearners();
    Http::fake([GEMINI_URL => function (Request $request) {
        if (isset($request['generationConfig']['thinkingConfig'])) {
            return Http::response(['error' => ['code' => 400, 'message' => 'Thinking level is not supported for this model.']], 400);
        }

        return Http::response(geminiReply(studentContent(promptData($request))));
    }]);

    $this->postJson("/api/ai/students/{$student->id}/recommendations")->assertCreated();

    Http::assertSentCount(2);
});

it('switches to the fallback model when the primary model is overloaded', function () {
    configureGemini();
    config(['services.gemini.fallback_models' => 'gemini-fallback-model']);
    $student = importLearners();
    Http::fake([
        GEMINI_URL => Http::response(['error' => ['code' => 503, 'status' => 'UNAVAILABLE', 'message' => 'This model is currently experiencing high demand.']], 503),
        geminiModelUrl('gemini-fallback-model') => fn (Request $request) => Http::response(geminiReply(studentContent(promptData($request)), 'gemini-fallback-model')),
    ]);

    $this->postJson("/api/ai/students/{$student->id}/recommendations")
        ->assertCreated()
        ->assertJsonPath('data.source', 'gemini')
        ->assertJsonPath('data.model', 'gemini-fallback-model');

    Http::assertSentCount(2);
});

it('falls back immediately when the primary model times out', function () {
    configureGemini();
    config(['services.gemini.fallback_models' => 'gemini-fallback-model']);
    $student = importLearners();
    Http::fake([
        GEMINI_URL => Http::failedConnection('cURL error 28: Operation timed out after 45001 milliseconds with 0 bytes received'),
        geminiModelUrl('gemini-fallback-model') => fn (Request $request) => Http::response(geminiReply(studentContent(promptData($request)), 'gemini-fallback-model')),
    ]);

    $this->postJson("/api/ai/students/{$student->id}/recommendations")
        ->assertCreated()
        ->assertJsonPath('data.model', 'gemini-fallback-model');

    Http::assertSentCount(2);
});

it('returns 503 naming every model it tried when none can answer', function () {
    configureGemini();
    config(['services.gemini.fallback_models' => 'gemini-fallback-model']);
    $student = importLearners();
    Http::fake([
        'generativelanguage.googleapis.com/v1beta/models/*' => Http::response(['error' => ['code' => 503, 'message' => 'High demand.']], 503),
    ]);

    $this->postJson("/api/ai/students/{$student->id}/recommendations")
        ->assertServiceUnavailable()
        ->assertJsonPath('code', 'ai_unavailable')
        ->assertJsonPath('message', 'None of the configured Gemini models could answer right now (gemini-test-model: overloaded, HTTP 503; gemini-fallback-model: overloaded, HTTP 503). Please retry shortly.');

    Http::assertSentCount(4);
    expect(AiRecommendation::count())->toBe(0);
});

it('returns 429 or 502 when every model is rate-limited or retired', function (int $providerStatus, int $expectedStatus, string $code, string $detail) {
    configureGemini();
    config(['services.gemini.fallback_models' => 'gemini-fallback-model']);
    $student = importLearners();
    Http::fake([
        'generativelanguage.googleapis.com/v1beta/models/*' => Http::response(['error' => ['code' => $providerStatus, 'message' => 'Unavailable.']], $providerStatus),
    ]);

    $this->postJson("/api/ai/students/{$student->id}/recommendations")
        ->assertStatus($expectedStatus)
        ->assertJsonPath('code', $code)
        ->assertJsonPath('message', fn (string $message): bool => str_contains($message, "(gemini-test-model: {$detail}; gemini-fallback-model: {$detail})"));
})->with([
    'rate limit' => [429, 429, 'ai_rate_limited', 'rate limit reached, HTTP 429'],
    'retired models' => [404, 502, 'ai_request_rejected', 'not available to this API key, HTTP 404'],
]);

it('moves on to the next model when a model is retired or overloaded', function () {
    configureGemini();
    config(['services.gemini.fallback_models' => 'gemini-fallback-model,gemini-lite-model']);
    $student = importLearners();
    Http::fake([
        GEMINI_URL => Http::response(['error' => ['code' => 404, 'message' => 'This model is no longer available to new users.']], 404),
        geminiModelUrl('gemini-fallback-model') => Http::response(['error' => ['code' => 503, 'message' => 'High demand.']], 503),
        geminiModelUrl('gemini-lite-model') => fn (Request $request) => Http::response(geminiReply(studentContent(promptData($request)), 'gemini-lite-model')),
    ]);

    $this->postJson("/api/ai/students/{$student->id}/recommendations")
        ->assertCreated()
        ->assertJsonPath('data.source', 'gemini')
        ->assertJsonPath('data.model', 'gemini-lite-model');

    Http::assertSentCount(3);
});

it('tries a model that just failed last until its cooldown ends', function () {
    configureGemini();
    config(['services.gemini.fallback_models' => 'gemini-fallback-model', 'services.gemini.model_cooldown' => 300]);
    $student = importLearners();
    $this->freezeTime();
    $calledModels = [];
    Http::fake([
        GEMINI_URL => function () use (&$calledModels) {
            $calledModels[] = 'gemini-test-model';

            return Http::response(['error' => ['code' => 503, 'message' => 'High demand.']], 503);
        },
        geminiModelUrl('gemini-fallback-model') => function (Request $request) use (&$calledModels) {
            $calledModels[] = 'gemini-fallback-model';

            return Http::response(geminiReply(studentContent(promptData($request)), 'gemini-fallback-model'));
        },
    ]);
    $generate = fn () => $this->postJson("/api/ai/students/{$student->id}/recommendations")->assertCreated();

    $generate();
    $generate();
    $this->travel(301)->seconds();
    $generate();

    expect($calledModels)->toBe(['gemini-test-model', 'gemini-fallback-model', 'gemini-fallback-model', 'gemini-test-model', 'gemini-fallback-model']);
});

it('gives a slow primary model half of the time budget so the fallback model can still answer', function () {
    configureGemini();
    config(['services.gemini.fallback_models' => 'gemini-fallback-model', 'services.gemini.timeout' => 45, 'analyzer.ai.request_time_budget' => 50]);
    $student = importLearners();
    $this->freezeTime();
    $timeouts = [];
    Http::fake([
        GEMINI_URL => function (Request $request, array $options) use (&$timeouts) {
            $timeouts[] = $options['timeout'];
            $this->travel($options['timeout'])->seconds();

            return Http::failedConnection('cURL error 28: Operation timed out')($request);
        },
        geminiModelUrl('gemini-fallback-model') => function (Request $request, array $options) use (&$timeouts) {
            $timeouts[] = $options['timeout'];

            return Http::response(geminiReply(studentContent(promptData($request)), 'gemini-fallback-model'));
        },
    ]);

    $this->postJson("/api/ai/students/{$student->id}/recommendations")
        ->assertCreated()
        ->assertJsonPath('data.model', 'gemini-fallback-model');

    expect($timeouts)->toBe([25, 25]);
});

it('tries the fallback models in order and gives each a share of the remaining time', function () {
    configureGemini();
    config(['services.gemini.fallback_models' => 'gemini-fallback-model,gemini-lite-model', 'services.gemini.timeout' => 45, 'analyzer.ai.request_time_budget' => 50]);
    $student = importLearners();
    $this->freezeTime();
    $calls = [];
    Http::fake([
        GEMINI_URL => fakeGeminiModel('gemini-test-model', $calls, timesOut: true),
        geminiModelUrl('gemini-fallback-model') => fakeGeminiModel('gemini-fallback-model', $calls, timesOut: true),
        geminiModelUrl('gemini-lite-model') => fakeGeminiModel('gemini-lite-model', $calls),
    ]);

    $this->postJson("/api/ai/students/{$student->id}/recommendations")
        ->assertCreated()
        ->assertJsonPath('data.model', 'gemini-lite-model');

    expect($calls)->toBe([['gemini-test-model', 25], ['gemini-fallback-model', 12], ['gemini-lite-model', 13]]);
});

it('skips a fallback model when too little time is left for it and gives that time to the last model', function () {
    configureGemini();
    config(['services.gemini.fallback_models' => 'gemini-fallback-model,gemini-lite-model', 'services.gemini.timeout' => 45, 'analyzer.ai.request_time_budget' => 10]);
    $student = importLearners();
    $this->freezeTime();
    $calls = [];
    Http::fake([
        GEMINI_URL => fakeGeminiModel('gemini-test-model', $calls, timesOut: true),
        geminiModelUrl('gemini-fallback-model') => fakeGeminiModel('gemini-fallback-model', $calls),
        geminiModelUrl('gemini-lite-model') => fakeGeminiModel('gemini-lite-model', $calls),
    ]);

    $this->postJson("/api/ai/students/{$student->id}/recommendations")
        ->assertCreated()
        ->assertJsonPath('data.model', 'gemini-lite-model');

    expect($calls)->toBe([['gemini-test-model', 5], ['gemini-lite-model', 5]]);
});

it('stops retrying when another try would overrun the time budget', function () {
    configureGemini();
    config(['analyzer.ai.request_time_budget' => 50]);
    $student = importLearners();
    $this->freezeTime();
    Http::fake([GEMINI_URL => function () {
        $this->travel(24)->seconds();

        return Http::response(['error' => ['code' => 503, 'message' => 'High demand.']], 503);
    }]);

    $this->postJson("/api/ai/students/{$student->id}/recommendations")
        ->assertServiceUnavailable()
        ->assertJsonPath('code', 'ai_unavailable');

    Http::assertSentCount(2);
});

it('extends a finite PHP execution time limit to cover the AI time budget', function () {
    configureGemini();
    config(['analyzer.ai.request_time_budget' => 50]);
    $student = importLearners();
    Http::fake([GEMINI_URL => fn (Request $request) => Http::response(geminiReply(studentContent(promptData($request))))]);
    set_time_limit(30);

    try {
        $this->postJson("/api/ai/students/{$student->id}/recommendations")->assertCreated();

        expect(ini_get('max_execution_time'))->toBe('70');
    } finally {
        set_time_limit(0);
    }
});

it('redacts unverifiable figures in the summary when the retry still cites them', function () {
    configureGemini();
    $student = importLearners();
    Http::fake([GEMINI_URL => fn (Request $request) => Http::response(geminiReply(studentContent(promptData($request), [
        'summary' => 'The learner improved by 99.9% this term.',
    ])))]);

    $response = $this->postJson("/api/ai/students/{$student->id}/recommendations")
        ->assertCreated()
        ->assertJsonPath('data.content.summary', 'The learner improved by [figure removed] this term.');

    expect($response->json('data.validation_notes'))->toContain('Removed unverifiable figure(s) 99.9% from the summary.');
    Http::assertSentCount(2);
});

it('redacts the first answer instead of retrying when the first attempt used most of the time budget', function () {
    configureGemini();
    config(['analyzer.ai.request_time_budget' => 50]);
    $student = importLearners();
    $this->freezeTime();
    Http::fake([GEMINI_URL => function (Request $request) {
        $this->travel(30)->seconds();

        return Http::response(geminiReply(studentContent(promptData($request), ['summary' => 'The learner improved by 99.9% this term.'])));
    }]);

    $this->postJson("/api/ai/students/{$student->id}/recommendations")
        ->assertCreated()
        ->assertJsonPath('data.content.summary', 'The learner improved by [figure removed] this term.');

    Http::assertSentCount(1);
});

it('keeps the redacted first answer when the retry fails because Gemini is unavailable', function () {
    configureGemini();
    $student = importLearners();
    $calls = 0;
    Http::fake([GEMINI_URL => function (Request $request) use (&$calls) {
        return ++$calls === 1
            ? Http::response(geminiReply(studentContent(promptData($request), ['summary' => 'The learner improved by 99.9% this term.'])))
            : Http::response(['error' => ['code' => 503, 'message' => 'High demand.']], 503);
    }]);

    $this->postJson("/api/ai/students/{$student->id}/recommendations")
        ->assertCreated()
        ->assertJsonPath('data.source', 'gemini')
        ->assertJsonPath('data.content.summary', 'The learner improved by [figure removed] this term.');

    Http::assertSentCount(4);
});

it('generates class insights that cite the precomputed share of students below the benchmark', function () {
    configureGemini();
    importLearners();
    $classId = $this->getJson('/api/lookups')->json('data.classes.0.id');
    Http::fake([GEMINI_URL => function (Request $request) {
        $data = promptData($request);

        return Http::response(geminiReply([
            'summary' => sprintf('%s%% of students are below the benchmark.', $data['overview']['percent_students_below_benchmark']),
            'strengths' => [],
            'learning_gaps' => [],
            'subjects_needing_attention' => [],
            'trend_observations' => [],
            'recommendations' => [['priority' => 'Medium', 'subject' => '', 'topic' => '', 'action' => 'Review weak topics.', 'reason' => 'Some students are below the benchmark.', 'duration' => '2 weeks']],
            'students_for_review' => [],
            'teacher_summary' => 'Monitor progress.',
            'limitations' => [],
        ]));
    }]);

    $this->postJson("/api/ai/classes/{$classId}/insights")
        ->assertCreated()
        ->assertJsonPath('data.content.summary', '50% of students are below the benchmark.')
        ->assertJsonPath('data.validation_notes', []);
});
