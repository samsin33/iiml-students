<?php

use App\Enums\RiskCategory;
use App\Services\RiskScoring\RiskScoreCalculator;

function riskCalculator(array $components = []): RiskScoreCalculator
{
    return new RiskScoreCalculator(70, 75, 70, array_replace_recursive([
        'academic' => ['enabled' => true, 'weight' => 50],
        'attendance' => ['enabled' => true, 'weight' => 30],
        'assignment' => ['enabled' => true, 'weight' => 20],
    ], $components), 30, 60);
}

it('normalises each shortfall below its threshold to 0–100', function () {
    expect(RiskScoreCalculator::componentRisk(35.0, 70))->toBe(50.0)
        ->and(RiskScoreCalculator::componentRisk(80.0, 70))->toBe(0.0)
        ->and(RiskScoreCalculator::componentRisk(0.0, 70))->toBe(100.0)
        ->and(RiskScoreCalculator::componentRisk(null, 70))->toBeNull();
});

it('combines the components with the configured weights', function () {
    $result = riskCalculator()->calculate(35.0, 60.0, 40.0);

    // academic 50 × 0.5 + attendance 20 × 0.3 + assignment 42.857 × 0.2
    expect($result->score)->toBe(39.57)
        ->and($result->category)->toBe(RiskCategory::Moderate)
        ->and($result->isIncomplete)->toBeFalse()
        ->and($result->academicRisk)->toBe(50.0)
        ->and($result->attendanceRisk)->toBe(20.0)
        ->and($result->assignmentRisk)->toBe(42.86);
});

it('scores zero when every metric meets its threshold', function () {
    $result = riskCalculator()->calculate(90.0, 95.0, 90.0);

    expect($result->score)->toBe(0.0)
        ->and($result->category)->toBe(RiskCategory::Low);
});

it('excludes missing attendance instead of treating it as zero and re-normalises the weights', function () {
    $result = riskCalculator()->calculate(52.0, null, 70.0);
    $attendance = collect($result->factors)->firstWhere('key', 'attendance');
    $academic = collect($result->factors)->firstWhere('key', 'academic');

    // academic (70 − 52) / 70 × 100 = 25.714; weights 50 / 70 and 20 / 70; assignment risk 0
    expect($result->score)->toBe(18.37)
        ->and($result->isIncomplete)->toBeTrue()
        ->and($attendance['status'])->toBe('unavailable')
        ->and($attendance['contribution'])->toBeNull()
        ->and($academic['effective_weight'])->toBe(71.43);
});

it('ignores a disabled component without marking the score incomplete', function () {
    $result = riskCalculator(['assignment' => ['enabled' => false, 'weight' => 0], 'academic' => ['weight' => 70]])->calculate(35.0, 75.0, null);

    // academic 50 × 0.7 + attendance 0 × 0.3
    expect($result->isIncomplete)->toBeFalse()
        ->and($result->score)->toBe(35.0)
        ->and(collect($result->factors)->firstWhere('key', 'assignment')['status'])->toBe('disabled');
});

it('places category boundaries at the configured cut-offs', function (float $score, RiskCategory $category) {
    expect(riskCalculator()->categorize($score))->toBe($category);
})->with([
    [29.99, RiskCategory::Low],
    [30.0, RiskCategory::Moderate],
    [59.99, RiskCategory::Moderate],
    [60.0, RiskCategory::High],
    [100.0, RiskCategory::High],
]);

it('explains every factor in plain language', function () {
    $academic = collect(riskCalculator()->calculate(52.0, 80.0, 75.0)->factors)->firstWhere('key', 'academic');

    expect($academic['explanation'])->toBe('Academic performance of 52.0% is 18.0 pp below the 70% threshold: risk = (70 − 52.0) / 70 × 100 = 25.71. Weighted at 50.0%, it contributes 12.86 points.');
});
