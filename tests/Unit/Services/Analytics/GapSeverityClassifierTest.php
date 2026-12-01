<?php

use App\Enums\AcademicStatus;
use App\Enums\GapSeverity;
use App\Services\Analytics\GapSeverityClassifier;

it('assigns the configured severity band', function (float $percentage, ?GapSeverity $expected) {
    expect((new GapSeverityClassifier(70, 60, 40))->classify($percentage))->toBe($expected);
})->with([
    'meets the benchmark' => [70.0, null],
    'top of the low band' => [69.99, GapSeverity::Low],
    'bottom of the low band' => [60.0, GapSeverity::Low],
    'moderate band' => [59.99, GapSeverity::Moderate],
    'bottom of the moderate band' => [40.0, GapSeverity::Moderate],
    'high band' => [39.99, GapSeverity::High],
]);

it('measures the gap in percentage points below the benchmark', function () {
    $classifier = new GapSeverityClassifier(70, 60, 40);

    expect($classifier->gap(48.5))->toBe(21.5)
        ->and($classifier->gap(82.0))->toBe(0.0);
});

it('follows a changed benchmark', function () {
    expect((new GapSeverityClassifier(75, 60, 40))->classify(72.0))->toBe(GapSeverity::Low);
});

it('derives the academic status from the same bands', function () {
    $classifier = new GapSeverityClassifier(70, 60, 40, 85);

    expect($classifier->status(90))->toBe(AcademicStatus::Excelling)
        ->and($classifier->status(70))->toBe(AcademicStatus::OnTrack)
        ->and($classifier->status(65))->toBe(AcademicStatus::ApproachingBenchmark)
        ->and($classifier->status(45))->toBe(AcademicStatus::BelowBenchmark)
        ->and($classifier->status(20))->toBe(AcademicStatus::WellBelowBenchmark);
});
