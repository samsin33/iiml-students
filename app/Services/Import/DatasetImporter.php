<?php

namespace App\Services\Import;

use App\Enums\ImportIssueSeverity;
use App\Enums\ImportIssueType;
use App\Enums\ImportStatus;
use App\Exceptions\DatasetFileException;
use App\Exceptions\DuplicateDatasetException;
use App\Exceptions\ImportProcessingException;
use App\Models\Assessment;
use App\Models\ImportBatch;
use App\Models\ImportError;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentAssessmentMetric;
use App\Models\StudentAssessmentResult;
use App\Models\Subject;
use App\Models\Topic;
use App\Services\RiskScoring\StudentSnapshotService;
use App\Support\UntrustedText;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Imports a CSV/XLSX dataset into an import batch.
 *
 * Record identity: student_id + assessment (name and date) + subject + topic, compared case- and
 * whitespace-insensitively. The identity is globally unique: duplicates within a file or of an
 * existing record are rejected and reported, never overwritten. To replace data, delete the
 * earlier import and re-import.
 *
 * @phpstan-import-type NormalizedRow from DatasetRowValidator
 *
 * @phpstan-type Issue array{row_number: int|null, severity: ImportIssueSeverity, type: ImportIssueType, column: string|null, value: string|null, message: string}
 */
class DatasetImporter
{
    public const LOCK_NAME = 'analyzer:dataset-write';

    /** @var list<Issue> */
    private array $issues = [];

    public function __construct(
        private readonly DatasetReader $reader,
        private readonly DatasetRowValidator $validator,
        private readonly MetricConsolidator $consolidator,
        private readonly StudentSnapshotService $snapshots,
    ) {}

    /**
     * @throws DuplicateDatasetException
     * @throws ImportProcessingException
     */
    public function importUploadedFile(UploadedFile $file, string $source = 'upload'): ImportBatch
    {
        return $this->import(
            path: (string) $file->getRealPath(),
            originalName: $file->getClientOriginalName(),
            extension: strtolower($file->getClientOriginalExtension()),
            size: (int) $file->getSize(),
            source: $source,
            storeFile: fn (): string|false => $file->store($this->directory(), $this->disk()),
        );
    }

    /**
     * Import a file that already exists on disk (sample dataset, seeder).
     *
     * @throws DuplicateDatasetException
     * @throws ImportProcessingException
     */
    public function importFromPath(string $path, string $source, ?string $originalName = null): ImportBatch
    {
        return $this->import(
            path: $path,
            originalName: $originalName ?? basename($path),
            extension: strtolower(pathinfo($path, PATHINFO_EXTENSION)),
            size: (int) filesize($path),
            source: $source,
            storeFile: fn (): string|false => Storage::disk($this->disk())->putFile($this->directory(), new File($path)),
        );
    }

    public function findCompletedBatchForFile(string $path): ?ImportBatch
    {
        return ImportBatch::query()
            ->where('file_hash', hash_file('sha256', $path))
            ->whereIn('status', [ImportStatus::Completed, ImportStatus::CompletedWithErrors])
            ->oldest('id')
            ->first();
    }

    /**
     * @param  Closure(): (string|false)  $storeFile
     */
    private function import(string $path, string $originalName, string $extension, int $size, string $source, Closure $storeFile): ImportBatch
    {
        $existing = $this->findCompletedBatchForFile($path);

        if ($existing !== null) {
            throw new DuplicateDatasetException($existing);
        }

        $batch = ImportBatch::query()->create([
            'original_filename' => mb_substr(UntrustedText::clean($originalName), 0, 255) ?: 'dataset.'.$extension,
            'stored_path' => $storeFile() ?: null,
            'file_type' => $extension,
            'file_size' => $size,
            'file_hash' => hash_file('sha256', $path),
            'source' => $source,
            'status' => ImportStatus::Processing,
            'started_at' => now(),
        ]);

        try {
            Cache::lock(self::LOCK_NAME, (int) config('analyzer.import.lock_seconds'))
                ->block(30, fn () => $this->process($batch, $path, $extension));
        } catch (LockTimeoutException) {
            $this->markFailed($batch, 'Another import or deletion is in progress. Please try again in a moment.');
        }

        return $batch->refresh();
    }

    private function process(ImportBatch $batch, string $path, string $extension): void
    {
        $this->issues = [];

        try {
            $file = $this->reader->read($path, $extension, (int) config('analyzer.import.max_rows'));
        } catch (DatasetFileException $exception) {
            $this->failWithFileIssues($batch, $exception);

            return;
        }

        foreach ($file['unknown_columns'] as $column) {
            $this->addIssue(null, ImportIssueSeverity::Warning, ImportIssueType::UnknownColumn, $column, null, sprintf('Column "%s" is not part of the dataset format and was ignored.', $column));
        }

        if ($file['encoding'] === 'Windows-1252') {
            $this->addIssue(null, ImportIssueSeverity::Warning, ImportIssueType::EncodingConverted, null, null, 'The file was not UTF-8 encoded; it was read as Windows-1252 and converted to UTF-8.');
        }

        $today = now()->toDateString();
        $validRows = [];
        $invalidRows = [];
        $duplicateRows = [];

        foreach ($file['rows'] as $row) {
            $result = $this->validator->validate($row['values'], $today);

            if ($result['errors'] !== []) {
                foreach ($result['errors'] as $error) {
                    $this->addIssue($row['row_number'], ImportIssueSeverity::Error, $error['type'], $error['column'], $error['value'], $error['message']);
                }

                $invalidRows[$row['row_number']] = true;

                continue;
            }

            $validRows[$row['row_number']] = $result['data'];
        }

        $existingStudents = $this->existingStudents($validRows);
        $validRows = $this->rejectStudentConflicts($validRows, $existingStudents, $invalidRows);
        $validRows = $this->rejectDuplicates($validRows, $existingStudents, $duplicateRows);

        $consolidation = $this->consolidator->consolidate($validRows);

        foreach ($consolidation['issues'] as $issue) {
            $this->issues[] = $issue;
        }

        $this->warnAboutCrossBatchMetricConflicts($consolidation['metrics'], $existingStudents);

        try {
            $summary = DB::transaction(fn (): array => $this->persist($batch, $validRows, $consolidation['metrics'], $existingStudents));
        } catch (Throwable $exception) {
            report($exception);
            $this->markFailed($batch, 'The import could not be saved because of an unexpected error. No records were imported.');

            throw new ImportProcessingException($batch->id, $exception);
        }

        $rejected = count($file['rows']) - count($validRows);
        $warnings = count(array_filter($this->issues, fn (array $issue): bool => $issue['severity'] === ImportIssueSeverity::Warning));

        DB::transaction(function () use ($batch, $file, $validRows, $rejected, $duplicateRows, $consolidation, $warnings, $summary): void {
            $this->storeIssues($batch);

            $batch->update([
                'status' => $rejected > 0 ? ImportStatus::CompletedWithErrors : ImportStatus::Completed,
                'total_rows' => count($file['rows']),
                'imported_rows' => count($validRows),
                'rejected_rows' => $rejected,
                'duplicate_rows' => count($duplicateRows),
                'invalid_rows' => $rejected - count($duplicateRows),
                'blank_rows' => $file['blank_rows'],
                'missing_value_warnings' => $consolidation['missing_value_warnings'],
                'warning_count' => $warnings,
                'summary' => $summary + [
                    'metric_conflicts' => $consolidation['conflicts'],
                    'columns_detected' => $file['columns'],
                    'unknown_columns' => $file['unknown_columns'],
                    'delimiter' => match ($file['delimiter']) {
                        "\t" => 'tab',
                        null => null,
                        default => $file['delimiter'],
                    },
                    'encoding' => $file['encoding'],
                    'record_identity' => 'student_id + assessment_name + assessment_date + subject + topic',
                ],
                'completed_at' => now(),
            ]);
        });

        $this->snapshots->recalculateAll();
    }

    /**
     * @param  array<int, NormalizedRow>  $validRows
     * @return array<string, Student> keyed by lower-case student code
     */
    private function existingStudents(array $validRows): array
    {
        $codes = array_values(array_unique(array_map(fn (array $row): string => UntrustedText::key($row['student_code']), $validRows)));
        $students = [];

        foreach (array_chunk($codes, 500) as $chunk) {
            Student::query()
                ->with('schoolClass:id,name')
                ->whereIn(DB::raw('LOWER(student_code)'), $chunk)
                ->get()
                ->each(function (Student $student) use (&$students): void {
                    $students[UntrustedText::key($student->student_code)] = $student;
                });
        }

        return $students;
    }

    /**
     * An existing student is the reference identity. A new student whose rows disagree on name or
     * class is ambiguous, so all of that student's rows are rejected.
     *
     * @param  array<int, NormalizedRow>  $validRows
     * @param  array<string, Student>  $existingStudents
     * @param  array<int, true>  $invalidRows
     * @return array<int, NormalizedRow>
     */
    private function rejectStudentConflicts(array $validRows, array $existingStudents, array &$invalidRows): array
    {
        $variants = [];

        foreach ($validRows as $rowNumber => $row) {
            $codeKey = UntrustedText::key($row['student_code']);
            $student = $existingStudents[$codeKey] ?? null;

            if ($student !== null) {
                $differences = [];

                if (UntrustedText::key($student->name) !== UntrustedText::key($row['student_name'])) {
                    $differences[] = sprintf('name "%s" differs from the existing name "%s"', $row['student_name'], $student->name);
                }

                if (UntrustedText::key($student->schoolClass->name) !== UntrustedText::key($row['class_name'])) {
                    $differences[] = sprintf('class "%s" differs from the existing class "%s"', $row['class_name'], $student->schoolClass->name);
                }

                if ($differences !== []) {
                    $this->addIssue($rowNumber, ImportIssueSeverity::Error, ImportIssueType::StudentConflict, 'student_id', $row['student_code'], sprintf('Student %s: %s.', $row['student_code'], implode('; ', $differences)));
                    $invalidRows[$rowNumber] = true;
                    unset($validRows[$rowNumber]);
                }

                continue;
            }

            $variants[$codeKey][UntrustedText::key($row['student_name']).'|'.UntrustedText::key($row['class_name'])] = sprintf('%s / %s', $row['student_name'], $row['class_name']);
        }

        foreach ($variants as $codeKey => $identities) {
            if (count($identities) < 2) {
                continue;
            }

            foreach ($validRows as $rowNumber => $row) {
                if (UntrustedText::key($row['student_code']) === $codeKey) {
                    $this->addIssue($rowNumber, ImportIssueSeverity::Error, ImportIssueType::StudentConflict, 'student_id', $row['student_code'], sprintf(
                        'Student %s appears with conflicting name/class combinations (%s); all rows for this student were rejected because the identity is ambiguous.',
                        $row['student_code'],
                        implode(', ', $identities),
                    ));
                    $invalidRows[$rowNumber] = true;
                    unset($validRows[$rowNumber]);
                }
            }
        }

        return $validRows;
    }

    /**
     * @param  array<int, NormalizedRow>  $validRows
     * @param  array<string, Student>  $existingStudents
     * @param  array<int, true>  $duplicateRows
     * @return array<int, NormalizedRow>
     */
    private function rejectDuplicates(array $validRows, array $existingStudents, array &$duplicateRows): array
    {
        $existingRecords = $this->existingRecordIdentities(array_map(fn (Student $student): int => $student->id, $existingStudents));
        $seen = [];

        foreach ($validRows as $rowNumber => $row) {
            $identity = self::identityKey($row['student_code'], $row['assessment_name'], $row['assessment_date'], $row['subject'], $row['topic']);

            if (isset($seen[$identity])) {
                $this->addIssue($rowNumber, ImportIssueSeverity::Error, ImportIssueType::DuplicateInFile, null, null, sprintf(
                    'Duplicate of row %d: the same student, assessment, subject and topic appear more than once in this file.',
                    $seen[$identity],
                ));
                $duplicateRows[$rowNumber] = true;
                unset($validRows[$rowNumber]);

                continue;
            }

            if (isset($existingRecords[$identity])) {
                $this->addIssue($rowNumber, ImportIssueSeverity::Error, ImportIssueType::DuplicateExisting, null, null, sprintf(
                    'This result was already imported in import #%d; existing records are never overwritten.',
                    $existingRecords[$identity],
                ));
                $duplicateRows[$rowNumber] = true;
                unset($validRows[$rowNumber]);

                continue;
            }

            $seen[$identity] = $rowNumber;
        }

        return $validRows;
    }

    /**
     * @param  array<string, int>  $studentIds
     * @return array<string, int> identity key => import batch id
     */
    private function existingRecordIdentities(array $studentIds): array
    {
        $identities = [];

        foreach (array_chunk(array_values($studentIds), 500) as $chunk) {
            StudentAssessmentResult::query()
                ->toBase()
                ->from('student_assessment_results as r')
                ->join('students as s', 's.id', '=', 'r.student_id')
                ->join('assessments as a', 'a.id', '=', 'r.assessment_id')
                ->join('subjects as sub', 'sub.id', '=', 'r.subject_id')
                ->join('topics as t', 't.id', '=', 'r.topic_id')
                ->whereIn('r.student_id', $chunk)
                ->select(['s.student_code', 'a.name as assessment_name', 'a.assessment_date', 'sub.name as subject_name', 't.name as topic_name', 'r.import_batch_id'])
                ->get()
                ->each(function (object $record) use (&$identities): void {
                    $identities[self::identityKey(
                        $record->student_code,
                        $record->assessment_name,
                        substr((string) $record->assessment_date, 0, 10),
                        $record->subject_name,
                        $record->topic_name,
                    )] = (int) $record->import_batch_id;
                });
        }

        return $identities;
    }

    /**
     * @param  array<string, array{student_code: string, assessment_name: string, assessment_date: string, attendance: float|null, assignment: float|null, first_row: int}>  $metrics
     * @param  array<string, Student>  $existingStudents
     */
    private function warnAboutCrossBatchMetricConflicts(array $metrics, array $existingStudents): void
    {
        if ($existingStudents === [] || $metrics === []) {
            return;
        }

        $existing = [];

        StudentAssessmentMetric::query()
            ->toBase()
            ->from('student_assessment_metrics as m')
            ->join('students as s', 's.id', '=', 'm.student_id')
            ->join('assessments as a', 'a.id', '=', 'm.assessment_id')
            ->whereIn('m.student_id', array_map(fn (Student $student): int => $student->id, array_values($existingStudents)))
            ->select(['s.student_code', 'a.name as assessment_name', 'a.assessment_date', 'm.attendance_percentage', 'm.assignment_completion_percentage', 'm.import_batch_id'])
            ->get()
            ->each(function (object $record) use (&$existing): void {
                $key = MetricConsolidator::groupKey($record->student_code, $record->assessment_name, substr((string) $record->assessment_date, 0, 10));
                $existing[$key][] = $record;
            });

        foreach ($metrics as $key => $metric) {
            foreach ($existing[$key] ?? [] as $record) {
                foreach (['attendance' => 'attendance_percentage', 'assignment' => 'assignment_completion_percentage'] as $field => $column) {
                    $previous = $record->{$column};

                    if ($metric[$field] === null || $previous === null || abs((float) $previous - $metric[$field]) < 0.005) {
                        continue;
                    }

                    $this->addIssue($metric['first_row'], ImportIssueSeverity::Warning, ImportIssueType::MetricConflict, $column, (string) $metric[$field], sprintf(
                        '%s %s for student %s in "%s" differs from %s imported in import #%d. Analytics treat this metric as unavailable until one of the imports is removed.',
                        $column,
                        rtrim(rtrim(number_format($metric[$field], 2, '.', ''), '0'), '.'),
                        $metric['student_code'],
                        $metric['assessment_name'],
                        rtrim(rtrim(number_format((float) $previous, 2, '.', ''), '0'), '.'),
                        $record->import_batch_id,
                    ));
                }
            }
        }
    }

    /**
     * Persist dimensions, results and metrics. Runs inside a database transaction.
     *
     * @param  array<int, NormalizedRow>  $rows
     * @param  array<string, array{student_code: string, assessment_name: string, assessment_date: string, attendance: float|null, assignment: float|null, attendance_conflict: bool, assignment_conflict: bool}>  $metrics
     * @param  array<string, Student>  $existingStudents
     * @return array<string, int>
     */
    private function persist(ImportBatch $batch, array $rows, array $metrics, array $existingStudents): array
    {
        $created = ['classes_created' => 0, 'subjects_created' => 0, 'topics_created' => 0, 'assessments_created' => 0, 'students_created' => 0];

        $classIds = $this->resolveClasses($rows, $created);
        $subjectIds = $this->resolveSubjects($rows, $created);
        $topicIds = $this->resolveTopics($rows, $subjectIds, $created);
        $assessmentIds = $this->resolveAssessments($rows, $created);
        $studentIds = $this->resolveStudents($rows, $existingStudents, $classIds, $created);
        $now = now();

        $resultRecords = [];

        foreach ($rows as $rowNumber => $row) {
            $subjectId = $subjectIds[UntrustedText::key($row['subject'])];
            $resultRecords[] = [
                'import_batch_id' => $batch->id,
                'student_id' => $studentIds[UntrustedText::key($row['student_code'])],
                'school_class_id' => $classIds[UntrustedText::key($row['class_name'])],
                'subject_id' => $subjectId,
                'topic_id' => $topicIds[$subjectId.'|'.UntrustedText::key($row['topic'])],
                'assessment_id' => $assessmentIds[UntrustedText::key($row['assessment_name']).'|'.$row['assessment_date']],
                'score' => $row['score'],
                'max_score' => $row['max_score'],
                'score_percentage' => $row['score_percentage'],
                'source_row_number' => $rowNumber,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($resultRecords, 500) as $chunk) {
            StudentAssessmentResult::query()->insert($chunk);
        }

        $metricRecords = [];

        foreach ($metrics as $metric) {
            $metricRecords[] = [
                'import_batch_id' => $batch->id,
                'student_id' => $studentIds[UntrustedText::key($metric['student_code'])],
                'assessment_id' => $assessmentIds[UntrustedText::key($metric['assessment_name']).'|'.$metric['assessment_date']],
                'attendance_percentage' => $metric['attendance'],
                'assignment_completion_percentage' => $metric['assignment'],
                'attendance_conflict' => $metric['attendance_conflict'],
                'assignment_conflict' => $metric['assignment_conflict'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($metricRecords, 500) as $chunk) {
            StudentAssessmentMetric::query()->insert($chunk);
        }

        return $created + ['metrics_imported' => count($metricRecords)];
    }

    /**
     * @param  array<int, NormalizedRow>  $rows
     * @param  array<string, int>  $created
     * @return array<string, int>
     */
    private function resolveClasses(array $rows, array &$created): array
    {
        $ids = SchoolClass::query()->pluck('id', 'name')->mapWithKeys(fn (mixed $id, mixed $name): array => [UntrustedText::key((string) $name) => (int) $id])->all();

        foreach ($rows as $row) {
            $key = UntrustedText::key($row['class_name']);

            if (! isset($ids[$key])) {
                $ids[$key] = SchoolClass::query()->create(['name' => $row['class_name']])->id;
                $created['classes_created']++;
            }
        }

        return $ids;
    }

    /**
     * @param  array<int, NormalizedRow>  $rows
     * @param  array<string, int>  $created
     * @return array<string, int>
     */
    private function resolveSubjects(array $rows, array &$created): array
    {
        $ids = Subject::query()->pluck('id', 'name')->mapWithKeys(fn (mixed $id, mixed $name): array => [UntrustedText::key((string) $name) => (int) $id])->all();

        foreach ($rows as $row) {
            $key = UntrustedText::key($row['subject']);

            if (! isset($ids[$key])) {
                $ids[$key] = Subject::query()->create(['name' => $row['subject']])->id;
                $created['subjects_created']++;
            }
        }

        return $ids;
    }

    /**
     * @param  array<int, NormalizedRow>  $rows
     * @param  array<string, int>  $subjectIds
     * @param  array<string, int>  $created
     * @return array<string, int> "subjectId|topic" => id
     */
    private function resolveTopics(array $rows, array $subjectIds, array &$created): array
    {
        $ids = [];

        Topic::query()->get(['id', 'subject_id', 'name'])->each(function (Topic $topic) use (&$ids): void {
            $ids[$topic->subject_id.'|'.UntrustedText::key($topic->name)] = $topic->id;
        });

        foreach ($rows as $row) {
            $subjectId = $subjectIds[UntrustedText::key($row['subject'])];
            $key = $subjectId.'|'.UntrustedText::key($row['topic']);

            if (! isset($ids[$key])) {
                $ids[$key] = Topic::query()->create(['subject_id' => $subjectId, 'name' => $row['topic']])->id;
                $created['topics_created']++;
            }
        }

        return $ids;
    }

    /**
     * @param  array<int, NormalizedRow>  $rows
     * @param  array<string, int>  $created
     * @return array<string, int> "name|date" => id
     */
    private function resolveAssessments(array $rows, array &$created): array
    {
        $ids = [];

        Assessment::query()->get(['id', 'name', 'assessment_date'])->each(function (Assessment $assessment) use (&$ids): void {
            $ids[UntrustedText::key($assessment->name).'|'.$assessment->assessment_date->format('Y-m-d')] = $assessment->id;
        });

        foreach ($rows as $row) {
            $key = UntrustedText::key($row['assessment_name']).'|'.$row['assessment_date'];

            if (! isset($ids[$key])) {
                $ids[$key] = Assessment::query()->create(['name' => $row['assessment_name'], 'assessment_date' => $row['assessment_date']])->id;
                $created['assessments_created']++;
            }
        }

        return $ids;
    }

    /**
     * @param  array<int, NormalizedRow>  $rows
     * @param  array<string, Student>  $existingStudents
     * @param  array<string, int>  $classIds
     * @param  array<string, int>  $created
     * @return array<string, int> lower-case student code => id
     */
    private function resolveStudents(array $rows, array $existingStudents, array $classIds, array &$created): array
    {
        $ids = array_map(fn (Student $student): int => $student->id, $existingStudents);

        foreach ($rows as $row) {
            $key = UntrustedText::key($row['student_code']);

            if (! isset($ids[$key])) {
                $ids[$key] = Student::query()->create([
                    'student_code' => $row['student_code'],
                    'name' => $row['student_name'],
                    'school_class_id' => $classIds[UntrustedText::key($row['class_name'])],
                ])->id;
                $created['students_created']++;
            }
        }

        return $ids;
    }

    private function storeIssues(ImportBatch $batch): void
    {
        $now = now();
        $records = array_map(fn (array $issue): array => [
            'import_batch_id' => $batch->id,
            'source_row_number' => $issue['row_number'],
            'severity' => $issue['severity']->value,
            'type' => $issue['type']->value,
            'column_name' => $issue['column'] === null ? null : mb_substr($issue['column'], 0, 60),
            'raw_value' => $issue['value'] === null ? null : mb_substr($issue['value'], 0, 255),
            'message' => $issue['message'],
            'created_at' => $now,
            'updated_at' => $now,
        ], $this->issues);

        foreach (array_chunk($records, 500) as $chunk) {
            ImportError::query()->insert($chunk);
        }
    }

    private function failWithFileIssues(ImportBatch $batch, DatasetFileException $exception): void
    {
        foreach ($exception->issues as $issue) {
            $this->addIssue(null, ImportIssueSeverity::Error, $issue['type'], $issue['column'], null, $issue['message']);
        }

        DB::transaction(function () use ($batch, $exception): void {
            $this->storeIssues($batch);
            $this->markFailed($batch, $exception->getMessage());
        });
    }

    private function markFailed(ImportBatch $batch, string $reason): void
    {
        $batch->update([
            'status' => ImportStatus::Failed,
            'failure_reason' => $reason,
            'completed_at' => now(),
        ]);
    }

    private function addIssue(?int $rowNumber, ImportIssueSeverity $severity, ImportIssueType $type, ?string $column, ?string $value, string $message): void
    {
        $this->issues[] = [
            'row_number' => $rowNumber,
            'severity' => $severity,
            'type' => $type,
            'column' => $column,
            'value' => $value,
            'message' => $message,
        ];
    }

    public static function identityKey(string $studentCode, string $assessmentName, string $assessmentDate, string $subject, string $topic): string
    {
        return implode('|', [
            UntrustedText::key($studentCode),
            UntrustedText::key($assessmentName),
            $assessmentDate,
            UntrustedText::key($subject),
            UntrustedText::key($topic),
        ]);
    }

    private function disk(): string
    {
        return (string) config('analyzer.import.disk');
    }

    private function directory(): string
    {
        return (string) config('analyzer.import.directory');
    }
}
