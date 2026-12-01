<?php

use App\Enums\ImportIssueType;
use App\Enums\ImportStatus;
use App\Models\Assessment;
use App\Models\ImportBatch;
use App\Models\ImportError;
use App\Models\Student;
use App\Models\StudentAssessmentMetric;
use App\Models\StudentAssessmentResult;
use App\Models\StudentRiskScore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\DatasetFactory;

function upload(UploadedFile $file)
{
    Storage::fake('local');

    return test()->postJson('/api/imports', ['file' => $file]);
}

describe('store', function () {
    it('imports a valid CSV and records the batch summary', function () {
        $response = upload(DatasetFactory::csvUpload([
            DatasetFactory::row(),
            DatasetFactory::row(['topic' => 'Geometry', 'score' => '12.5']),
            DatasetFactory::row(['student_id' => 'S002', 'student_name' => 'Vikram Shah', 'score' => '18']),
        ]));

        $response->assertCreated()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.summary.total_rows', 3)
            ->assertJsonPath('data.summary.imported_rows', 3)
            ->assertJsonPath('data.summary.rejected_rows', 0);

        $result = StudentAssessmentResult::query()->where('score', 12.5)->sole();

        expect(Student::count())->toBe(2)
            ->and($result->max_score)->toBe(20.0)
            ->and($result->score_percentage)->toBe(62.5)
            ->and($result->source_row_number)->toBe(3)
            ->and(StudentRiskScore::count())->toBe(2);

        Storage::disk('local')->assertExists(ImportBatch::sole()->stored_path);
    });

    it('stores attendance once per student and assessment even when repeated on every row', function () {
        upload(DatasetFactory::csvUpload([
            DatasetFactory::row(),
            DatasetFactory::row(['topic' => 'Geometry']),
            DatasetFactory::row(['subject' => 'Science', 'topic' => 'Electricity']),
        ]))->assertCreated();

        $metric = StudentAssessmentMetric::sole();

        expect($metric->attendance_percentage)->toBe(90.0)
            ->and($metric->assignment_completion_percentage)->toBe(85.0)
            ->and(StudentRiskScore::sole()->attendance_percentage)->toBe(90.0);
    });

    it('imports an XLSX workbook with Excel serial dates', function () {
        upload(DatasetFactory::xlsxUpload([
            DatasetFactory::row(),
            DatasetFactory::row(['student_id' => 'S002', 'student_name' => 'Vikram Shah', 'assessment_date' => '2026-08-18', 'assessment_name' => 'Unit Test 2']),
        ]))
            ->assertCreated()
            ->assertJsonPath('data.file_type', 'xlsx')
            ->assertJsonPath('data.summary.imported_rows', 2);

        expect(Assessment::query()->orderBy('assessment_date')->get()->map(fn (Assessment $assessment) => $assessment->assessment_date->format('Y-m-d'))->all())
            ->toBe(['2026-07-14', '2026-08-18']);
    });

    it('rejects files that are not CSV or XLSX with 422', function () {
        upload(UploadedFile::fake()->create('results.pdf', 10, 'application/pdf'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file' => 'Only CSV and XLSX files are supported.']);

        expect(ImportBatch::count())->toBe(0);
    });

    it('rejects files larger than the configured limit with 422', function () {
        config(['analyzer.import.max_file_size_kb' => 1]);

        upload(UploadedFile::fake()->createWithContent('large.csv', str_repeat('a,b,c'.PHP_EOL, 400)))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file' => 'The file may not be larger than 1 KB.']);
    });

    it('fails the import with 422 when required columns are missing', function () {
        $headers = array_values(array_diff(array_keys(DatasetFactory::row()), ['score', 'max_score']));

        upload(DatasetFactory::csvUpload([DatasetFactory::row()], headers: $headers))
            ->assertUnprocessable()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.failure_reason', 'The file is missing required column(s): score, max_score.');

        expect(ImportBatch::sole()->status)->toBe(ImportStatus::Failed)
            ->and(ImportError::query()->where('type', ImportIssueType::MissingColumn)->pluck('column_name')->all())->toBe(['score', 'max_score'])
            ->and(StudentAssessmentResult::count())->toBe(0);
    });

    it('rejects invalid scores without modifying them and imports the valid rows', function () {
        $response = upload(DatasetFactory::csvUpload([
            DatasetFactory::row(),
            DatasetFactory::row(['student_id' => 'S002', 'student_name' => 'B', 'score' => '25']),
            DatasetFactory::row(['student_id' => 'S003', 'student_name' => 'C', 'score' => '-3']),
            DatasetFactory::row(['student_id' => 'S004', 'student_name' => 'D', 'max_score' => '0', 'score' => '0']),
            DatasetFactory::row(['student_id' => 'S005', 'student_name' => 'E', 'score' => 'abc']),
        ]));

        $response->assertCreated()
            ->assertJsonPath('data.status', 'completed_with_errors')
            ->assertJsonPath('data.summary.imported_rows', 1)
            ->assertJsonPath('data.summary.rejected_rows', 4)
            ->assertJsonPath('data.summary.invalid_rows', 4);

        expect(ImportError::query()->orderBy('source_row_number')->pluck('type')->map->value->all())
            ->toBe(['score_exceeds_max', 'invalid_score', 'zero_max_score', 'invalid_type'])
            ->and(ImportError::query()->where('type', ImportIssueType::ScoreExceedsMax)->value('message'))
            ->toBe('Score 25 exceeds the maximum score 20. Invalid scores are not modified; correct the source data.')
            ->and(StudentAssessmentResult::sole()->score)->toBe(15.0);
    });

    it('rejects duplicates within a file and duplicates of records already imported', function () {
        upload(DatasetFactory::csvUpload([DatasetFactory::row()]))->assertCreated();

        $second = upload(DatasetFactory::csvUpload([
            DatasetFactory::row(['score' => '11']),
            DatasetFactory::row(['topic' => 'Geometry']),
            DatasetFactory::row(['topic' => 'geometry ', 'score' => '19']),
        ]));

        $second->assertCreated()
            ->assertJsonPath('data.summary.imported_rows', 1)
            ->assertJsonPath('data.summary.duplicate_rows', 2);

        expect(ImportError::query()->where('import_batch_id', $second->json('data.id'))->pluck('type')->map->value->sort()->values()->all())
            ->toBe(['duplicate_existing', 'duplicate_in_file'])
            ->and(StudentAssessmentResult::query()->where('score', 15)->count())->toBe(2)
            ->and(StudentAssessmentResult::query()->whereIn('score', [11, 19])->count())->toBe(0);
    });

    it('refuses to import the same file twice with 409', function () {
        $content = DatasetFactory::csv([DatasetFactory::row()]);

        $first = upload(UploadedFile::fake()->createWithContent('results.csv', $content))->assertCreated();

        upload(UploadedFile::fake()->createWithContent('copy.csv', $content))
            ->assertConflict()
            ->assertJsonPath('code', 'duplicate_file')
            ->assertJsonPath('existing_import_id', $first->json('data.id'));

        expect(ImportBatch::count())->toBe(1);
    });

    it('flags inconsistent repeated attendance instead of choosing one of the values', function () {
        upload(DatasetFactory::csvUpload([
            DatasetFactory::row(['attendance_percentage' => '80']),
            DatasetFactory::row(['topic' => 'Geometry', 'attendance_percentage' => '70']),
        ]))
            ->assertCreated()
            ->assertJsonPath('data.summary.imported_rows', 2)
            ->assertJsonPath('data.details.metric_conflicts', 1);

        $metric = StudentAssessmentMetric::sole();

        expect($metric->attendance_percentage)->toBeNull()
            ->and($metric->attendance_conflict)->toBeTrue()
            ->and($metric->assignment_completion_percentage)->toBe(85.0)
            ->and(ImportError::query()->where('type', ImportIssueType::MetricConflict)->value('message'))->toContain('80 (row 2); 70 (row 3)')
            ->and(StudentRiskScore::sole()->is_incomplete)->toBeTrue();
    });

    it('accepts missing optional metrics and scores risk without them', function () {
        upload(DatasetFactory::csvUpload([
            DatasetFactory::row(['attendance_percentage' => '', 'score' => '7']),
            DatasetFactory::row(['topic' => 'Geometry', 'attendance_percentage' => '', 'score' => '7']),
        ]))
            ->assertCreated()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.summary.missing_value_warnings', 1);

        $snapshot = StudentRiskScore::sole();
        $attendance = collect($snapshot->factors)->firstWhere('key', 'attendance');

        expect($snapshot->attendance_percentage)->toBeNull()
            ->and($snapshot->is_incomplete)->toBeTrue()
            ->and($attendance['status'])->toBe('unavailable');
    });

    it('rejects assessment dates in the future', function () {
        $this->travelTo('2026-08-01');

        upload(DatasetFactory::csvUpload([DatasetFactory::row(['assessment_date' => '2026-09-01'])]))
            ->assertCreated()
            ->assertJsonPath('data.summary.rejected_rows', 1);

        expect(ImportError::sole()->message)->toBe('Assessment date 2026-09-01 is in the future; results cannot exist yet.');
    });

    it('rejects every row of a new student whose name or class conflicts within the file', function () {
        upload(DatasetFactory::csvUpload([
            DatasetFactory::row(),
            DatasetFactory::row(['topic' => 'Geometry', 'class_name' => 'Grade 9-B']),
            DatasetFactory::row(['student_id' => 'S002', 'student_name' => 'Vikram Shah']),
        ]))
            ->assertCreated()
            ->assertJsonPath('data.summary.imported_rows', 1)
            ->assertJsonPath('data.summary.rejected_rows', 2);

        expect(Student::query()->pluck('student_code')->all())->toBe(['S002'])
            ->and(ImportError::query()->where('type', ImportIssueType::StudentConflict)->count())->toBe(2);
    });

    it('rejects rows that conflict with an existing student record', function () {
        upload(DatasetFactory::csvUpload([DatasetFactory::row()]))->assertCreated();

        upload(DatasetFactory::csvUpload([DatasetFactory::row(['topic' => 'Geometry', 'student_name' => 'Someone Else'])]))
            ->assertCreated()
            ->assertJsonPath('data.summary.rejected_rows', 1);

        expect(ImportError::query()->where('type', ImportIssueType::StudentConflict)->value('message'))
            ->toBe('Student S001: name "Someone Else" differs from the existing name "Asha Rao".');
    });
});

describe('index and show', function () {
    it('lists imports newest first', function () {
        $older = ImportBatch::factory()->create();
        $newer = ImportBatch::factory()->create();

        $this->getJson('/api/imports')
            ->assertOk()
            ->assertJsonPath('data.0.id', $newer->id)
            ->assertJsonPath('data.1.id', $older->id);
    });

    it('returns 404 for an unknown import', function () {
        $this->getJson('/api/imports/999')
            ->assertNotFound()
            ->assertJsonPath('message', 'The requested record was not found.');
    });
});

describe('errors', function () {
    it('lists rejection reasons with spreadsheet row numbers', function () {
        $batchId = upload(DatasetFactory::csvUpload([
            DatasetFactory::row(),
            DatasetFactory::row(['student_id' => 'S002', 'student_name' => '']),
        ]))->json('data.id');

        $this->getJson("/api/imports/{$batchId}/errors?severity=error")
            ->assertOk()
            ->assertJsonPath('data.0.row_number', 3)
            ->assertJsonPath('data.0.type', 'missing_value')
            ->assertJsonPath('data.0.message', 'Required value "student_name" is missing.')
            ->assertJsonPath('meta.counts.errors', 1);
    });

    it('exports the error report as CSV with formula injection neutralised', function () {
        $batchId = upload(DatasetFactory::csvUpload([
            DatasetFactory::row(),
            DatasetFactory::row(['student_id' => '=cmd|calc', 'student_name' => 'X']),
        ]))->json('data.id');

        $response = $this->get("/api/imports/{$batchId}/errors/export");

        $response->assertOk()->assertDownload("import-{$batchId}-error-report.csv");

        expect($response->streamedContent())
            ->toContain('"Row number",Severity,Type,Column,Value,Reason')
            ->toContain("3,Error,\"Invalid value\",student_id,'=cmd|calc,");
    });
});

describe('destroy', function () {
    it('deletes an import with its records and the students it created', function () {
        $batchId = upload(DatasetFactory::csvUpload([DatasetFactory::row(), DatasetFactory::row(['topic' => 'Geometry'])]))->json('data.id');
        $storedPath = ImportBatch::findOrFail($batchId)->stored_path;

        $this->deleteJson("/api/imports/{$batchId}")
            ->assertOk()
            ->assertJsonPath('message', "Import #{$batchId} and the records it created were deleted. Analytics were recalculated.");

        expect(ImportBatch::count())->toBe(0)
            ->and(StudentAssessmentResult::count())->toBe(0)
            ->and(StudentAssessmentMetric::count())->toBe(0)
            ->and(Student::count())->toBe(0)
            ->and(StudentRiskScore::count())->toBe(0);

        Storage::disk('local')->assertMissing($storedPath);
    });

    it('keeps students that still have results from another import', function () {
        upload(DatasetFactory::csvUpload([DatasetFactory::row()]))->assertCreated();
        $secondId = upload(DatasetFactory::csvUpload([DatasetFactory::row(['topic' => 'Geometry'])]))->json('data.id');

        $this->deleteJson("/api/imports/{$secondId}")->assertOk();

        expect(Student::count())->toBe(1)
            ->and(StudentAssessmentResult::count())->toBe(1)
            ->and(StudentRiskScore::count())->toBe(1);
    });
});
