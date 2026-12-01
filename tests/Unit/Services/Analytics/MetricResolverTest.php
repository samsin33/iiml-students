<?php

use App\Services\Analytics\MetricResolver;

function metricRow(int $student, int $assessment, ?float $attendance, ?float $assignment = 80.0, bool $attendanceConflict = false): array
{
    return [
        'student_id' => $student,
        'assessment_id' => $assessment,
        'attendance' => $attendance,
        'assignment' => $assignment,
        'attendance_conflict' => $attendanceConflict,
        'assignment_conflict' => false,
    ];
}

it('counts each assessment once when averaging attendance', function () {
    $metrics = MetricResolver::resolve([metricRow(1, 1, 90.0), metricRow(1, 2, 70.0)]);

    expect($metrics->attendanceAverage(1))->toBe(80.0);
});

it('treats different values from two imports as an unavailable conflict', function () {
    $metrics = MetricResolver::resolve([metricRow(1, 1, 90.0), metricRow(1, 1, 85.0), metricRow(1, 2, 70.0)]);

    expect($metrics->forStudent(1)[1]['attendance'])->toBeNull()
        ->and($metrics->forStudent(1)[1]['attendance_conflict'])->toBeTrue()
        ->and($metrics->attendanceAverage(1))->toBe(70.0);
});

it('keeps a value repeated identically across imports', function () {
    $metrics = MetricResolver::resolve([metricRow(1, 1, 90.0), metricRow(1, 1, 90.0)]);

    expect($metrics->forStudent(1)[1]['attendance'])->toBe(90.0)
        ->and($metrics->conflicts())->toBe([]);
});

it('keeps a conflict flagged at import time', function () {
    $metrics = MetricResolver::resolve([metricRow(1, 1, null, attendanceConflict: true)]);

    expect($metrics->attendanceAverage(1))->toBeNull()
        ->and($metrics->conflicts())->toBe([['student_id' => 1, 'assessment_id' => 1, 'metric' => 'attendance']]);
});

it('returns no average when a student has no metric values', function () {
    expect(MetricResolver::resolve([metricRow(1, 1, null, null)])->assignmentAverage(1))->toBeNull()
        ->and(MetricResolver::resolve([])->attendanceAverage(99))->toBeNull();
});
