# Database Design

MySQL (utf8mb4) at runtime; SQLite in-memory for tests. All tables are created by Laravel migrations in `database/migrations` (`2026_11_20_*`). Index names are explicit and short because MySQL limits identifiers to 64 characters.

## 1. Entity–relationship diagram

```mermaid
erDiagram
    classes ||--o{ students : "has"
    classes ||--o{ student_assessment_results : "context"
    subjects ||--o{ topics : "contains"
    subjects ||--o{ student_assessment_results : ""
    topics ||--o{ student_assessment_results : ""
    assessments ||--o{ student_assessment_results : ""
    assessments ||--o{ student_assessment_metrics : ""
    students ||--o{ student_assessment_results : "scores"
    students ||--o{ student_assessment_metrics : "attendance / assignments"
    students ||--o| student_risk_scores : "snapshot"
    students ||--o{ ai_recommendations : ""
    classes ||--o{ ai_recommendations : ""
    import_batches ||--o{ student_assessment_results : "created"
    import_batches ||--o{ student_assessment_metrics : "created"
    import_batches ||--o{ import_errors : "issues"
```

## 2. Tables

### Dimensions

| Table | Columns | Keys and indexes |
|---|---|---|
| `classes` | `id`, `name` (100) | unique `name` |
| `students` | `id`, `student_code` (50, dataset `student_id`), `name` (150), `school_class_id` | unique `student_code`; index `name`; FK → classes (restrict) |
| `subjects` | `id`, `name` (100) | unique `name` |
| `topics` | `id`, `subject_id`, `name` (150) | unique (`subject_id`, `name`); FK → subjects (cascade) |
| `assessments` | `id`, `name` (150), `assessment_date` (date) | unique (`name`, `assessment_date`); index `assessment_date` |

### Facts

**`student_assessment_results`** — one student's result for one topic in one assessment.

| Column | Type | Notes |
|---|---|---|
| `import_batch_id` | FK | cascade on delete |
| `student_id` | FK | cascade on delete |
| `school_class_id`, `subject_id`, `topic_id`, `assessment_id` | FK | restrict on delete |
| `score`, `max_score` | decimal(8,2) | **original uploaded values, never modified** |
| `score_percentage` | decimal(5,2) | **derived**: score ÷ max × 100 |
| `source_row_number` | int | row in the uploaded spreadsheet |

Indexes: unique `sar_identity_unique` (`student_id`, `assessment_id`, `subject_id`, `topic_id`); `sar_subject_assessment_index`.

**`student_assessment_metrics`** — attendance and assignment completion, stored **once per student and assessment per import**, never once per subject row.

| Column | Type | Notes |
|---|---|---|
| `import_batch_id`, `student_id`, `assessment_id` | FK | |
| `attendance_percentage`, `assignment_completion_percentage` | decimal(5,2), nullable | null = not provided or conflicting |
| `attendance_conflict`, `assignment_conflict` | boolean | repeated values disagreed within the file |

Indexes: unique `sam_batch_student_assessment_unique`; `sam_student_assessment_index`.

### Import audit

**`import_batches`**: `original_filename`, `stored_path` (private disk; the file is **not** stored in MySQL), `file_type`, `file_size`, `file_hash` (SHA-256, indexed), `source` (upload / sample / seeder), `status` (processing, completed, completed_with_errors, failed), counters (`total_rows`, `imported_rows`, `rejected_rows`, `duplicate_rows`, `invalid_rows`, `blank_rows`, `missing_value_warnings`, `warning_count`), `summary` (JSON: created counts, delimiter, encoding, columns), `failure_reason`, `started_at`, `completed_at`.

**`import_errors`**: `import_batch_id`, `source_row_number` (null for file-level issues), `severity` (error = rejected, warning = informational), `type` (e.g. `missing_value`, `score_exceeds_max`, `duplicate_in_file`, `metric_conflict`), `column_name`, `raw_value`, `message`. Index (`import_batch_id`, `severity`).

### Analytics and AI

**`student_risk_scores`** — one row per student, recomputed after each import, deletion or settings change: `overall_average`, `attendance_percentage`, `assignment_completion_percentage`, component risks, `risk_score` (indexed), `risk_category` (indexed), `is_incomplete`, `factors` (JSON explanation), `academic_status`, `trend`, `trend_change`, `requires_attention` (indexed), `attention_reasons` (JSON), counts, `calculated_at`.

**`ai_recommendations`**: `scope` (student / class / institution), `student_id`, `school_class_id`, `source` (gemini / fallback), `provider`, `model`, `content` (validated JSON), `input_payload` (anonymised JSON sent to the provider), `input_hash` (detects stale output), `validation_notes`, `generated_at`.

**`application_settings`**: `key` (unique), `value` (JSON). Overrides `config/analyzer.php` defaults.

## 3. Record identity and duplicate policy

* Identity: `student_id + assessment_name + assessment_date + subject + topic`, compared case- and whitespace-insensitively.
* A duplicate inside one file is rejected (the error references the first row).
* A duplicate of an already-imported record is rejected (the error names the import batch).
* Existing records are never overwritten. To correct data, delete the import and upload a corrected file; because rejected rows were never stored, "fix and re-upload" works.
* Re-uploading a byte-identical file is refused with HTTP 409.

## 4. Student identity

`student_id` identifies a student. If the student already exists, the stored name and class are the reference and conflicting rows are rejected. For a new student whose rows disagree on name or class, every row for that student is rejected because the identity is ambiguous.

## 5. Metric consolidation

1. Within a file, rows are grouped by student and assessment.
2. One distinct value → stored. No value → stored as null with one *missing metric* warning. Several distinct values → stored as null with the conflict flag and a warning listing the values and row numbers.
3. Across imports, `MetricResolver` uses a value only when exactly one distinct value exists for the student and assessment; otherwise the metric is treated as unavailable.

## 6. Deletion

Deleting an import batch cascades to its results, metrics and issues, then removes records left orphaned (students without data, unused topics, assessments, subjects and classes), deletes the stored file and recalculates all snapshots.
