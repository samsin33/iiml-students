<?php

use App\Models\ImportBatch;
use App\Models\Student;
use App\Models\StudentAssessmentMetric;
use App\Models\StudentAssessmentResult;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Schema;

it('creates the application tables with their key columns', function (string $table, array $columns) {
    expect(Schema::hasColumns($table, $columns))->toBeTrue();
})->with([
    ['classes', ['id', 'name']],
    ['students', ['id', 'student_code', 'name', 'school_class_id']],
    ['subjects', ['id', 'name']],
    ['topics', ['id', 'subject_id', 'name']],
    ['assessments', ['id', 'name', 'assessment_date']],
    ['student_assessment_results', ['import_batch_id', 'student_id', 'school_class_id', 'subject_id', 'topic_id', 'assessment_id', 'score', 'max_score', 'score_percentage', 'source_row_number']],
    ['student_assessment_metrics', ['import_batch_id', 'student_id', 'assessment_id', 'attendance_percentage', 'assignment_completion_percentage', 'attendance_conflict', 'assignment_conflict']],
    ['import_batches', ['original_filename', 'stored_path', 'file_hash', 'status', 'total_rows', 'imported_rows', 'rejected_rows', 'duplicate_rows']],
    ['import_errors', ['import_batch_id', 'source_row_number', 'severity', 'type', 'column_name', 'raw_value', 'message']],
    ['student_risk_scores', ['student_id', 'overall_average', 'risk_score', 'risk_category', 'is_incomplete', 'factors', 'academic_status', 'trend', 'requires_attention']],
    ['ai_recommendations', ['scope', 'student_id', 'school_class_id', 'source', 'content', 'input_payload', 'input_hash', 'validation_notes']],
    ['application_settings', ['key', 'value']],
]);

it('rejects a second result for the same student, assessment, subject and topic', function () {
    $result = StudentAssessmentResult::factory()->create();

    expect(fn () => StudentAssessmentResult::factory()->create([
        'student_id' => $result->student_id,
        'assessment_id' => $result->assessment_id,
        'topic_id' => $result->topic_id,
    ]))->toThrow(UniqueConstraintViolationException::class);
});

it('removes results and metrics when their import batch is deleted', function () {
    $batch = ImportBatch::factory()->create();
    $student = Student::factory()->create();
    StudentAssessmentResult::factory()->for($batch)->for($student)->create();
    StudentAssessmentMetric::factory()->for($batch)->for($student)->create();

    $batch->delete();

    expect(StudentAssessmentResult::count())->toBe(0)
        ->and(StudentAssessmentMetric::count())->toBe(0)
        ->and(Student::count())->toBe(1);
});
