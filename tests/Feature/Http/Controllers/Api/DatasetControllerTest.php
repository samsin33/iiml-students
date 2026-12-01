<?php

use App\Models\ImportBatch;
use Illuminate\Support\Facades\Storage;

it('downloads the dataset template as CSV', function () {
    $response = $this->get('/api/imports/template')->assertOk()->assertDownload('dataset_template.csv');

    expect(file_get_contents($response->baseResponse->getFile()->getPathname()))
        ->toStartWith('student_id,student_name,class_name,subject,topic,assessment_name,assessment_date,score,max_score,attendance_percentage,assignment_completion_percentage');
});

it('converts a bundled dataset to an XLSX workbook', function () {
    $this->get('/api/datasets/sample?format=xlsx')
        ->assertOk()
        ->assertDownload('sample_students.xlsx');
});

it('returns 404 for a dataset that is not bundled', function () {
    $this->getJson('/api/datasets/secrets')->assertNotFound();
});

it('imports the bundled sample dataset through the import pipeline', function () {
    Storage::fake('local');

    $this->postJson('/api/datasets/sample/import')
        ->assertCreated()
        ->assertJsonPath('data.source', 'sample')
        ->assertJsonPath('data.summary.imported_rows', 1728)
        ->assertJsonPath('data.summary.warning_count', 7);

    expect(ImportBatch::count())->toBe(1);
});
