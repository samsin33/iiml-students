<?php

use Tests\Support\DatasetFactory;

it('returns the mean and median of student averages', function () {
    $levels = [1 => 90, 2 => 60, 3 => 30, 4 => 50];
    importDataset(DatasetFactory::cohort(4, fn (int $student) => $levels[$student]));

    $this->getJson('/api/analytics/overview')
        ->assertOk()
        ->assertJsonPath('data.student_average_stats.count', 4)
        ->assertJsonPath('data.student_average_stats.mean', 57.5)
        ->assertJsonPath('data.student_average_stats.median', 55)
        ->assertJsonPath('data.student_average_stats.min', 30)
        ->assertJsonPath('data.student_average_stats.max', 90);
});

it('classifies student topic gaps against the benchmark with evidence', function () {
    importDataset(DatasetFactory::cohort(2, fn (int $student, string $subject, string $topic) => $student === 1 && $topic === 'Algebra' ? 48 : 80));

    $response = $this->getJson('/api/analytics/learning-gaps')->assertOk();

    $response->assertJsonPath('data.summary.total_gaps', 1)
        ->assertJsonPath('data.summary.by_severity.moderate', 1)
        ->assertJsonPath('data.student_gaps.data.0.topic', 'Algebra')
        ->assertJsonPath('data.student_gaps.data.0.score_percentage', 48)
        ->assertJsonPath('data.student_gaps.data.0.gap', 22)
        ->assertJsonPath('data.student_gaps.data.0.class_average', 64)
        ->assertJsonPath('data.student_gaps.data.0.severity', 'moderate');

    expect($response->json('data.student_gaps.data.0.evidence'))->toContain('benchmark 70%')
        ->and($response->json('data.caveat'))->toContain('Low marks alone do not identify the cause');
});

it('classifies improving, declining and consistent students', function () {
    $series = [1 => [50, 60, 70], 2 => [80, 70, 60], 3 => [70, 71, 70]];
    importDataset(DatasetFactory::cohort(3, fn (int $student, string $subject, string $topic, int $assessment) => $series[$student][$assessment]));

    $distribution = collect($this->getJson('/api/analytics/trends')->assertOk()->json('data.distribution'))->pluck('count', 'trend');

    expect($distribution->only(['improving', 'declining', 'consistent', 'fluctuating', 'insufficient_data'])->all())
        ->toBe(['improving' => 1, 'declining' => 1, 'consistent' => 1, 'fluctuating' => 0, 'insufficient_data' => 0]);
});

it('does not assign a trend with fewer than three assessments', function () {
    importDataset(DatasetFactory::cohort(1, fn () => 60, ['assessments' => [['Unit Test 1', '2026-07-14'], ['Unit Test 2', '2026-08-18']]]));

    $this->getJson('/api/students')->assertOk()->assertJsonPath('data.0.trend', 'insufficient_data');
});

it('skips outlier detection when the peer group is smaller than the minimum sample', function () {
    importDataset(DatasetFactory::cohort(5, fn (int $student) => $student === 5 ? 5 : 75, ['subjects' => ['Mathematics' => ['Algebra']]]));

    $this->getJson('/api/analytics/anomalies')
        ->assertOk()
        ->assertJsonPath('data.summary.statistical_outliers', 0)
        ->assertJsonPath('data.summary.peer_groups_skipped', 3)
        ->assertJsonPath('data.skipped_groups.0.n', 5);
});

it('flags an unusually low result relative to at least ten peers', function () {
    importDataset(DatasetFactory::cohort(10, fn (int $student, string $subject, string $topic, int $assessment) => $student === 10 && $assessment === 1 ? 10 : 70 + $student, ['subjects' => ['Mathematics' => ['Algebra']]]));

    $outliers = collect($this->getJson('/api/analytics/anomalies')->assertOk()->json('data.statistical_outliers'));
    $outlier = $outliers->firstWhere('student_code', 'S010');

    expect($outliers)->toHaveCount(1)
        ->and($outlier['direction'])->toBe('low')
        ->and($outlier['methods'])->toBe(['IQR', 'Z-score'])
        ->and($outlier['peer_n'])->toBe(10);
});

it('labels an unusually high result as a positive outlier', function () {
    importDataset(DatasetFactory::cohort(10, fn (int $student, string $subject, string $topic, int $assessment) => $student === 10 && $assessment === 0 ? 99 : 40 + $student, ['subjects' => ['Mathematics' => ['Algebra']]]));

    $outlier = collect($this->getJson('/api/analytics/anomalies')->json('data.statistical_outliers'))->firstWhere('student_code', 'S010');

    expect($outlier['direction'])->toBe('high')
        ->and($outlier['interpretation'])->toContain('A positive outlier, not a negative outcome.');
});

it('does not calculate a correlation for fewer than ten students', function () {
    importDataset(DatasetFactory::cohort(5, fn (int $student) => 50 + $student * 5));

    $this->getJson('/api/analytics/correlations')
        ->assertOk()
        ->assertJsonPath('data.attendance.sufficient', false)
        ->assertJsonPath('data.attendance.r', null)
        ->assertJsonPath('data.attendance.interpretation', 'Not calculated: 5 student(s) have attendance data in scope; at least 10 are required.');
});

it('calculates a Pearson correlation between attendance and performance', function () {
    importDataset(DatasetFactory::cohort(12, fn (int $student) => 40 + $student * 4, [
        'attendance' => fn (int $student) => (string) (60 + $student * 3),
    ]));

    $response = $this->getJson('/api/analytics/correlations')->assertOk();

    expect($response->json('data.attendance.r'))->toEqual(1.0)
        ->and($response->json('data.attendance.strength'))->toBe('strong')
        ->and($response->json('data.caveat'))->toContain('does not establish causation');
});
