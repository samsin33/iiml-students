<?php

use App\Enums\PerformanceTrend;
use App\Services\Analytics\TrendClassifier;

it('classifies chronological averages', function (array $averages, PerformanceTrend $expected) {
    expect((new TrendClassifier(3, 5, 2))->classify($averages)['trend'])->toBe($expected);
})->with([
    'steady rise' => [[50, 60, 70, 80], PerformanceTrend::Improving],
    'rise with a small dip' => [[50, 60, 59, 68], PerformanceTrend::Improving],
    'steady fall' => [[82, 73, 64, 54], PerformanceTrend::Declining],
    'small movements' => [[70, 72, 69, 71], PerformanceTrend::Consistent],
    'large swings both ways' => [[84, 52, 82, 49], PerformanceTrend::Fluctuating],
    'two assessments only' => [[40, 90], PerformanceTrend::InsufficientData],
]);

it('reports the total change and slope as evidence', function () {
    $result = (new TrendClassifier)->classify([50, 60, 70]);

    expect($result['total_change'])->toBe(20.0)
        ->and($result['slope'])->toBe(10.0)
        ->and($result['changes'])->toBe([10.0, 10.0])
        ->and($result['explanation'])->toContain('+20.0 pp');
});

it('explains why no trend is assigned with too few assessments', function () {
    $result = (new TrendClassifier(3))->classify([70]);

    expect($result['trend'])->toBe(PerformanceTrend::InsufficientData)
        ->and($result['explanation'])->toBe('1 assessment(s) available; at least 3 are required before a trend is assigned.');
});
