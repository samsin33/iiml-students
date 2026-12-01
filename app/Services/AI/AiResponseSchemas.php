<?php

namespace App\Services\AI;

/**
 * JSON Schemas sent to the provider for structured output. Server-side validation is stricter.
 */
final class AiResponseSchemas
{
    /**
     * @return array<string, mixed>
     */
    public static function student(): array
    {
        return self::object([
            'summary' => self::string('Overall academic summary based only on DATA.'),
            'strengths' => self::listOf(self::object([
                'subject' => self::string(),
                'evidence' => self::string('Observed fact from DATA, e.g. "Subject average 85.2%".'),
            ])),
            'learning_gaps' => self::listOf(self::gap()),
            'priority_subjects' => self::listOf(self::object([
                'subject' => self::string(),
                'reason' => self::string(),
            ])),
            'recommendations' => self::listOf(self::recommendation()),
            'practice_activities' => self::listOf(self::object([
                'topic' => self::string(),
                'activity' => self::string(),
            ])),
            'study_plan' => self::listOf(self::object([
                'day' => ['type' => 'integer'],
                'focus' => self::string('Subject or topic for the day.'),
                'activity' => self::string(),
                'duration_minutes' => ['type' => 'integer'],
            ])),
            'follow_up_assessments' => self::listOf(self::object([
                'topic' => self::string(),
                'suggestion' => self::string(),
                'timing' => self::string(),
            ])),
            'teacher_summary' => self::string('Academic support summary for the teacher.'),
            'limitations' => self::listOf(self::string()),
        ]);
    }

    /**
     * Schema for class-level and institution-level insights.
     *
     * @return array<string, mixed>
     */
    public static function group(): array
    {
        return self::object([
            'summary' => self::string('Overall performance summary based only on DATA.'),
            'strengths' => self::listOf(self::object([
                'subject' => self::string(),
                'evidence' => self::string(),
            ])),
            'learning_gaps' => self::listOf(self::gap()),
            'subjects_needing_attention' => self::listOf(self::object([
                'subject' => self::string(),
                'observed_performance' => ['type' => 'number'],
                'reason' => self::string(),
            ])),
            'trend_observations' => self::listOf(self::object([
                'area' => self::string('Subject or class/subject area.'),
                'direction' => ['type' => 'string', 'enum' => ['improving', 'declining', 'stable', 'mixed']],
                'evidence' => self::string(),
            ])),
            'recommendations' => self::listOf(self::recommendation()),
            'students_for_review' => self::listOf(self::object([
                'learner_ref' => self::string('A learner_ref exactly as given in DATA.'),
                'reason' => self::string(),
            ])),
            'teacher_summary' => self::string(),
            'limitations' => self::listOf(self::string()),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function connectionTest(): array
    {
        return self::object(['status' => ['type' => 'string', 'enum' => ['ok']]]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function gap(): array
    {
        return self::object([
            'subject' => self::string(),
            'topic' => self::string('Topic from DATA, or an empty string for a subject-level gap.'),
            'observed_performance' => ['type' => 'number', 'description' => 'Percentage copied from DATA.'],
            'severity' => ['type' => 'string', 'enum' => ['Low', 'Moderate', 'High']],
            'evidence' => self::string(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function recommendation(): array
    {
        return self::object([
            'priority' => ['type' => 'string', 'enum' => ['High', 'Medium', 'Low']],
            'subject' => self::string(),
            'topic' => self::string(),
            'action' => self::string('A suggested action for teacher review.'),
            'reason' => self::string('Evidence from DATA that motivates the action.'),
            'duration' => self::string('e.g. "5 days" or "2 weeks".'),
        ]);
    }

    /**
     * @param  array<string, array<string, mixed>>  $properties
     * @return array<string, mixed>
     */
    private static function object(array $properties): array
    {
        return ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties)];
    }

    /**
     * @param  array<string, mixed>  $items
     * @return array<string, mixed>
     */
    private static function listOf(array $items): array
    {
        return ['type' => 'array', 'items' => $items];
    }

    /**
     * @return array<string, mixed>
     */
    private static function string(?string $description = null): array
    {
        return $description === null ? ['type' => 'string'] : ['type' => 'string', 'description' => $description];
    }
}
