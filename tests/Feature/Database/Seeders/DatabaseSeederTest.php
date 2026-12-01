<?php

use App\Enums\ImportStatus;
use App\Enums\RiskCategory;
use App\Models\ImportBatch;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentAssessmentResult;
use App\Models\StudentRiskScore;
use App\Models\Subject;
use App\Models\Topic;
use App\Support\SampleData\SampleDatasetGenerator;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Storage;

it('imports the synthetic sample dataset through the import pipeline', function () {
    Storage::fake('local');

    $this->seed(DatabaseSeeder::class);

    $batch = ImportBatch::sole();

    expect($batch->status)->toBe(ImportStatus::Completed)
        ->and($batch->source)->toBe('seeder')
        ->and($batch->imported_rows)->toBe(1728)
        ->and($batch->rejected_rows)->toBe(0)
        ->and(Student::count())->toBeGreaterThanOrEqual(30)
        ->and(SchoolClass::count())->toBeGreaterThanOrEqual(3)
        ->and(Subject::count())->toBeGreaterThanOrEqual(5)
        ->and(Topic::count())->toBeGreaterThanOrEqual(10)
        ->and(StudentRiskScore::min('assessments_count'))->toBeGreaterThanOrEqual(3)
        ->and(StudentRiskScore::count())->toBe(Student::count())
        ->and(StudentRiskScore::query()->distinct()->pluck('risk_category')->map->value->sort()->values()->all())
        ->toBe([RiskCategory::High->value, RiskCategory::Low->value, RiskCategory::Moderate->value]);
});

it('skips the sample dataset when it has already been imported', function () {
    Storage::fake('local');

    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(ImportBatch::count())->toBe(1)
        ->and(StudentAssessmentResult::count())->toBe(1728);
});

it('ships a sample dataset identical to the deterministic generator output', function () {
    $path = tempnam(sys_get_temp_dir(), 'sample');

    (new SampleDatasetGenerator)->writeCsv($path);

    expect(file_get_contents($path))->toBe(file_get_contents(base_path('datasets/sample_students.csv')));

    unlink($path);
});
