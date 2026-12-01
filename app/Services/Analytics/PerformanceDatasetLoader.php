<?php

namespace App\Services\Analytics;

use App\Models\StudentAssessmentResult;

/**
 * Loads filtered topic-level results as lightweight arrays for in-memory analysis.
 *
 * Only portable SQL (joins, simple predicates, DATE()) is used so the same code runs on MySQL and SQLite.
 */
class PerformanceDatasetLoader
{
    public function load(AnalyticsFilters $filters = new AnalyticsFilters): PerformanceDataset
    {
        $query = StudentAssessmentResult::query()
            ->toBase()
            ->from('student_assessment_results as r')
            ->join('students as s', 's.id', '=', 'r.student_id')
            ->join('classes as c', 'c.id', '=', 'r.school_class_id')
            ->join('subjects as sub', 'sub.id', '=', 'r.subject_id')
            ->join('topics as t', 't.id', '=', 'r.topic_id')
            ->join('assessments as a', 'a.id', '=', 'r.assessment_id')
            ->select([
                'r.student_id', 's.student_code', 's.name as student_name',
                'r.school_class_id as class_id', 'c.name as class_name',
                'r.subject_id', 'sub.name as subject_name',
                'r.topic_id', 't.name as topic_name',
                'r.assessment_id', 'a.name as assessment_name', 'a.assessment_date',
                'r.score', 'r.max_score', 'r.score_percentage',
            ])
            ->when($filters->classId, fn ($query, int $classId) => $query->where('r.school_class_id', $classId))
            ->when($filters->subjectId, fn ($query, int $subjectId) => $query->where('r.subject_id', $subjectId))
            ->when($filters->assessmentId, fn ($query, int $assessmentId) => $query->where('r.assessment_id', $assessmentId))
            ->when($filters->dateFrom, fn ($query, string $date) => $query->whereDate('a.assessment_date', '>=', $date))
            ->when($filters->dateTo, fn ($query, string $date) => $query->whereDate('a.assessment_date', '<=', $date))
            ->when($filters->riskCategory, fn ($query) => $query
                ->join('student_risk_scores as rs', 'rs.student_id', '=', 'r.student_id')
                ->where('rs.risk_category', $filters->riskCategory->value))
            ->orderBy('a.assessment_date')
            ->orderBy('a.id')
            ->orderBy('r.id');

        $rows = [];

        foreach ($query->cursor() as $record) {
            $rows[] = [
                'student_id' => (int) $record->student_id,
                'student_code' => (string) $record->student_code,
                'student_name' => (string) $record->student_name,
                'class_id' => (int) $record->class_id,
                'class_name' => (string) $record->class_name,
                'subject_id' => (int) $record->subject_id,
                'subject_name' => (string) $record->subject_name,
                'topic_id' => (int) $record->topic_id,
                'topic_name' => (string) $record->topic_name,
                'assessment_id' => (int) $record->assessment_id,
                'assessment_name' => (string) $record->assessment_name,
                'assessment_date' => substr((string) $record->assessment_date, 0, 10),
                'score' => (float) $record->score,
                'max_score' => (float) $record->max_score,
                'percentage' => (float) $record->score_percentage,
            ];
        }

        return new PerformanceDataset($rows);
    }
}
