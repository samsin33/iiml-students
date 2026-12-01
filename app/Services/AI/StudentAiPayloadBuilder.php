<?php

namespace App\Services\AI;

use App\Models\Student;
use App\Services\Analytics\StudentProfileService;
use App\Services\Settings\SettingsService;
use App\Support\Pseudonymizer;
use App\Support\UntrustedText;
use RuntimeException;

/**
 * Builds the anonymised performance summary sent to the AI provider for one student.
 *
 * The student's name and real ID are never included: the learner is identified by a keyed,
 * non-reversible pseudonym. Spreadsheet-derived strings are sanitised and length-capped.
 */
class StudentAiPayloadBuilder
{
    public function __construct(
        private readonly StudentProfileService $profiles,
        private readonly SettingsService $settings,
        private readonly Pseudonymizer $pseudonymizer,
    ) {}

    public function build(Student $student): GroundingContext
    {
        $summary = $this->profiles->summary($student);
        $performance = $this->profiles->performance($student);
        $snapshot = $summary['snapshot'] ?? throw new RuntimeException('The student has no analytics snapshot yet.');
        $settings = $this->settings->current();
        $classifier = $settings->gapClassifier();

        $subjects = [];
        $topics = [];
        $subjectPayload = [];
        $topicPayload = [];

        foreach ($performance['subjects'] as $subject) {
            $name = UntrustedText::forPrompt($subject['subject']);
            $subjects[UntrustedText::key($name)] = ['name' => $name, 'average' => $subject['average']];
            $subjectPayload[] = [
                'subject' => $name,
                'average_percentage' => $subject['average'],
                'class_average_percentage' => $subject['class_average'],
                'gap_to_benchmark_pp' => $subject['gap'],
                'severity' => $this->severityLabel($subject['severity']),
                'trend' => $subject['trend_label'],
                'total_change_pp' => $subject['total_change'],
            ];
        }

        foreach ($performance['topics'] as $topic) {
            $subjectName = UntrustedText::forPrompt($topic['subject']);
            $topicName = UntrustedText::forPrompt($topic['topic']);
            $topics[UntrustedText::key($subjectName).'|'.UntrustedText::key($topicName)] = [
                'subject' => $subjectName,
                'topic' => $topicName,
                'average' => $topic['average'],
                'class_average' => $topic['class_average'],
            ];
            $topicPayload[] = [
                'subject' => $subjectName,
                'topic' => $topicName,
                'average_percentage' => $topic['average'],
                'class_average_percentage' => $topic['class_average'],
                'gap_to_benchmark_pp' => $topic['gap'],
                'severity' => $this->severityLabel($topic['severity']),
                'assessments_count' => $topic['assessments'],
            ];
        }

        $history = array_map(fn (array $point): array => [
            'assessment' => UntrustedText::forPrompt($point['label']),
            'date' => $point['date'],
            'average_percentage' => $point['average'],
            'class_average_percentage' => $point['class_average'],
        ], $performance['overall_series']);

        $payload = [
            'learner_ref' => $this->pseudonymizer->studentReference($student->id),
            'benchmarks' => [
                'academic_benchmark' => $settings->academicBenchmark,
                'attendance_threshold' => $settings->attendanceThreshold,
                'assignment_threshold' => $settings->assignmentThreshold,
                'gap_bands' => ['low_min' => $settings->gapLowMinimum, 'moderate_min' => $settings->gapModerateMinimum],
            ],
            'overall' => [
                'average_percentage' => $snapshot['overall_average'],
                'class_average_percentage' => $summary['class_average'],
                'difference_from_class_pp' => $summary['difference_from_class'],
                'academic_status' => $snapshot['academic_status_label'],
                'assessments_count' => $snapshot['assessments_count'],
            ],
            'subjects' => $subjectPayload,
            'topics' => $topicPayload,
            'assessment_history' => $history,
            'trend' => [
                'classification' => $performance['trend']['label'],
                'total_change_pp' => $performance['trend']['total_change'],
                'assessments_count' => count($history),
            ],
            'attendance' => $this->metric($snapshot['attendance_percentage'], $settings->attendanceThreshold),
            'assignment_completion' => $this->metric($snapshot['assignment_completion_percentage'], $settings->assignmentThreshold),
            'risk' => [
                'score' => $snapshot['risk_score'],
                'category' => $snapshot['risk_category_label'],
                'incomplete' => $snapshot['is_incomplete'],
                'method' => 'Rule-based weighted index of academic, attendance and assignment shortfalls (not a predictive model).',
            ],
            'data_limitations' => $this->limitations($snapshot, $performance, $history),
        ];

        return new GroundingContext($payload, $subjects, $topics, $classifier);
    }

    /**
     * @return array{available: bool, average_percentage?: float, below_threshold?: bool}
     */
    private function metric(?float $value, float $threshold): array
    {
        return $value === null
            ? ['available' => false]
            : ['available' => true, 'average_percentage' => $value, 'below_threshold' => $value < $threshold];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  array<string, mixed>  $performance
     * @param  list<array<string, mixed>>  $history
     * @return list<string>
     */
    private function limitations(array $snapshot, array $performance, array $history): array
    {
        $limitations = [];

        if ($history !== []) {
            $limitations[] = sprintf('Analysis covers %d assessment(s) from %s to %s.', count($history), $history[0]['date'], $history[count($history) - 1]['date']);
        }

        if ($performance['trend']['trend'] === 'insufficient_data') {
            $limitations[] = sprintf('Fewer than %d assessments are available, so no trend is assigned.', config('analyzer.trend.min_assessments'));
        }

        if ($snapshot['attendance_percentage'] === null) {
            $limitations[] = 'Attendance data is not available for this learner.';
        }

        if ($snapshot['assignment_completion_percentage'] === null) {
            $limitations[] = 'Assignment completion data is not available for this learner.';
        }

        foreach ($performance['metrics'] as $metric) {
            if ($metric['attendance_conflict'] || $metric['assignment_conflict']) {
                $limitations[] = 'Some attendance or assignment values were inconsistent in the source data and are treated as unavailable.';
                break;
            }
        }

        $limitations[] = 'Scores show performance on assessments only; they do not explain the reasons for it.';

        return $limitations;
    }

    private function severityLabel(?string $severity): ?string
    {
        return $severity === null ? null : ucfirst($severity);
    }
}
