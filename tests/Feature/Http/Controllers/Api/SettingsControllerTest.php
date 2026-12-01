<?php

use App\Models\ApplicationSetting;
use App\Models\StudentRiskScore;
use Tests\Support\DatasetFactory;

function validSettings(array $overrides = []): array
{
    return array_replace_recursive([
        'institution_name' => 'Greenfield School',
        'academic_benchmark' => 70,
        'attendance_threshold' => 75,
        'assignment_threshold' => 70,
        'excellence_threshold' => 85,
        'risk_components' => [
            'academic' => ['enabled' => true, 'weight' => 50],
            'attendance' => ['enabled' => true, 'weight' => 30],
            'assignment' => ['enabled' => true, 'weight' => 20],
        ],
        'risk_categories' => ['moderate_min' => 30, 'high_min' => 60],
        'gap_severity' => ['low_min' => 60, 'moderate_min' => 40],
        'ai_enabled' => true,
    ], $overrides);
}

it('returns the current settings and AI status without exposing the API key', function () {
    config(['services.gemini.api_key' => 'super-secret-key-123']);

    $response = $this->getJson('/api/settings')
        ->assertOk()
        ->assertJsonPath('data.settings.academic_benchmark', 70)
        ->assertJsonPath('data.settings.risk_components.attendance.weight', 30)
        ->assertJsonPath('data.ai.configured', true)
        ->assertJsonPath('data.advanced.anomaly.min_peer_sample', 8);

    expect($response->getContent())->not->toContain('super-secret-key-123');
});

it('rejects enabled risk weights that do not total 100 with 422', function () {
    $this->putJson('/api/settings', validSettings(['risk_components' => ['assignment' => ['weight' => 30]]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['risk_components' => 'The weights of the enabled risk components must total 100% (currently 110%).']);
});

it('accepts weights that total 100 among the enabled components only', function () {
    $this->putJson('/api/settings', validSettings(['risk_components' => [
        'academic' => ['weight' => 70],
        'assignment' => ['enabled' => false, 'weight' => 20],
    ]]))->assertOk();
});

it('rejects disabling the academic component with 422', function () {
    $this->putJson('/api/settings', validSettings(['risk_components' => ['academic' => ['enabled' => false]]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['risk_components.academic.enabled' => 'Academic performance must remain enabled: it is the core of the risk score.']);
});

it('rejects a low-severity band above the benchmark with 422', function () {
    $this->putJson('/api/settings', validSettings(['gap_severity' => ['low_min' => 80]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['gap_severity.low_min']);
});

it('rejects risk categories in the wrong order with 422', function () {
    $this->putJson('/api/settings', validSettings(['risk_categories' => ['moderate_min' => 60, 'high_min' => 40]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['risk_categories.high_min']);
});

it('saves settings and recalculates every risk score', function () {
    importDataset(DatasetFactory::cohort(1, fn () => 35, ['attendance' => fn () => '60', 'assignment' => fn () => '40']));
    expect(StudentRiskScore::sole()->risk_score)->toBe(39.57);

    $this->putJson('/api/settings', validSettings([
        'institution_name' => 'Greenfield School',
        'risk_components' => ['academic' => ['weight' => 100], 'attendance' => ['enabled' => false, 'weight' => 0], 'assignment' => ['enabled' => false, 'weight' => 0]],
    ]))
        ->assertOk()
        ->assertJsonPath('data.settings.institution_name', 'Greenfield School')
        ->assertJsonPath('message', 'Settings saved. Risk scores and analytics were recalculated.');

    expect(StudentRiskScore::sole()->risk_score)->toBe(50.0)
        ->and(ApplicationSetting::query()->where('key', 'institution_name')->value('value'))->toBe('Greenfield School');
});

it('resets the settings to the configured defaults', function () {
    $this->putJson('/api/settings', validSettings(['academic_benchmark' => 80, 'gap_severity' => ['low_min' => 70]]))->assertOk();

    $this->postJson('/api/settings/reset')
        ->assertOk()
        ->assertJsonPath('data.settings.academic_benchmark', 70)
        ->assertJsonPath('data.settings.institution_name', config('analyzer.defaults.institution_name'));

    expect(ApplicationSetting::count())->toBe(0);
});
