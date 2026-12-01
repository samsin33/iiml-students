<?php

use Tests\Support\DatasetFactory;

it('reports that no data exists before any import', function () {
    $this->getJson('/api/dashboard')
        ->assertOk()
        ->assertJsonPath('data.has_data', false)
        ->assertJsonMissingPath('data.kpis');
});

it('calculates the KPIs from the imported results', function () {
    $levels = [1 => 90, 2 => 60, 3 => 30];
    importDataset(DatasetFactory::cohort(3, fn (int $student) => $levels[$student], ['subjects' => ['Mathematics' => ['Algebra']]]));

    $this->getJson('/api/dashboard')
        ->assertOk()
        ->assertJsonPath('data.has_data', true)
        ->assertJsonPath('data.kpis.total_students', 3)
        ->assertJsonPath('data.kpis.total_classes', 1)
        ->assertJsonPath('data.kpis.total_subjects', 1)
        ->assertJsonPath('data.kpis.total_assessments', 3)
        ->assertJsonPath('data.kpis.average_performance', 60)
        ->assertJsonPath('data.kpis.students_requiring_attention', 1)
        ->assertJsonPath('data.kpis.high_risk_students', 0)
        ->assertJsonPath('data.kpis.average_attendance', 90)
        ->assertJsonPath('data.charts.subject_averages.0.average', 60)
        ->assertJsonPath('data.charts.subject_gaps.0.high', 1)
        ->assertJsonPath('data.charts.subject_gaps.0.low', 1);
});

it('restricts every figure to the selected class', function () {
    importDataset([
        ...DatasetFactory::cohort(2, fn () => 80, ['class' => 'Grade 9-A', 'prefix' => 'A']),
        ...DatasetFactory::cohort(3, fn () => 50, ['class' => 'Grade 9-B', 'prefix' => 'B']),
    ]);

    $classId = $this->getJson('/api/lookups')->json('data.classes.1.id');

    $this->getJson("/api/dashboard?class_id={$classId}")
        ->assertOk()
        ->assertJsonPath('data.kpis.total_students', 3)
        ->assertJsonPath('data.kpis.average_performance', 50);
});

it('returns an empty-filter state when nothing matches the filters', function () {
    importDataset(DatasetFactory::cohort(2, fn () => 80));

    $this->getJson('/api/dashboard?date_from=2020-01-01&date_to=2020-12-31')
        ->assertOk()
        ->assertJsonPath('data.has_data', true)
        ->assertJsonPath('data.filtered_empty', true);
});

it('returns 422 for an unknown risk category filter', function () {
    $this->getJson('/api/dashboard?risk_category=extreme')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['risk_category' => 'The selected risk category is invalid.']);
});
