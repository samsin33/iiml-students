<?php

namespace App\Services\AI;

use App\Services\AI\Exceptions\AiInvalidResponseException;
use App\Support\UntrustedText;
use Illuminate\Support\Facades\Validator;

/**
 * Validates AI output before it is stored or displayed.
 *
 * 1. Structure: required keys, types, enums and lengths (Laravel validator).
 * 2. Grounding: subjects, topics and learner references must exist in the data sent; numeric facts are
 *    checked against database values and corrected when they disagree; every cited percentage must match
 *    a supplied figure. Unverifiable evidence is replaced with database-derived text, and unverifiable
 *    figures in the summaries cause the whole response to be rejected.
 * 3. Safety: clinical or diagnostic language is rejected.
 *
 * Every correction is recorded as a validation note and shown with the output.
 */
class AiResponseValidator
{
    private const CLINICAL_TERMS = '/\b(adhd|attention[- ]deficit|dyslexi\w*|dyscalculi\w*|dyspraxi\w*|autis\w*|asperger\w*|depression|depressive|clinically (?:depressed|anxious)|bipolar|ocd|schizo\w*|anxiety disorder|learning (?:disabilit\w*|disorders?)|(?:behaviou?ral|emotional|mood|eating|conduct) disorders?|mental (?:illness|disorders?|health conditions?)|psychiatric)\b/i';

    private const PRIORITIES = ['High', 'Medium', 'Low'];

    /**
     * @param  array<string, mixed>  $data
     * @return array{content: array<string, mixed>, notes: list<string>}
     *
     * @throws AiInvalidResponseException
     */
    public function validateStudent(array $data, GroundingContext $context, bool $redactUngroundedSummaries = false): array
    {
        $data = $this->withDefaults($data, ['strengths', 'learning_gaps', 'priority_subjects', 'practice_activities', 'follow_up_assessments', 'limitations']);
        $this->assertStructure($data, $this->commonRules() + [
            'priority_subjects' => ['present', 'array', 'max:10'],
            'priority_subjects.*.subject' => ['required', 'string', 'max:150'],
            'priority_subjects.*.reason' => ['required', 'string', 'max:800'],
            'practice_activities' => ['present', 'array', 'max:20'],
            'practice_activities.*.topic' => ['required', 'string', 'max:150'],
            'practice_activities.*.activity' => ['required', 'string', 'max:800'],
            'study_plan' => ['required', 'array', 'min:1', 'max:30'],
            'study_plan.*.day' => ['required', 'integer', 'between:1,30'],
            'study_plan.*.focus' => ['nullable', 'string', 'max:150'],
            'study_plan.*.activity' => ['required', 'string', 'max:800'],
            'study_plan.*.duration_minutes' => ['required', 'integer', 'between:5,240'],
            'follow_up_assessments' => ['present', 'array', 'max:10'],
            'follow_up_assessments.*.topic' => ['required', 'string', 'max:150'],
            'follow_up_assessments.*.suggestion' => ['required', 'string', 'max:800'],
            'follow_up_assessments.*.timing' => ['required', 'string', 'max:80'],
        ]);

        $notes = [];
        $content = [
            'summary' => $this->text($data['summary']),
            'strengths' => $this->strengths($data['strengths'], $context, $notes),
            'learning_gaps' => $this->learningGaps($data['learning_gaps'], $context, $notes),
            'priority_subjects' => $this->prioritySubjects($data['priority_subjects'], $context, $notes),
            'recommendations' => $this->recommendations($data['recommendations'], $context, $notes),
            'practice_activities' => array_values(array_map(fn (array $item): array => [
                'topic' => $this->text($item['topic'], 150),
                'activity' => $this->text($item['activity'], 800),
            ], $data['practice_activities'])),
            'study_plan' => $this->studyPlan($data['study_plan']),
            'follow_up_assessments' => array_values(array_map(fn (array $item): array => [
                'topic' => $this->text($item['topic'], 150),
                'suggestion' => $this->text($item['suggestion'], 800),
                'timing' => $this->text($item['timing'], 80),
            ], $data['follow_up_assessments'])),
            'teacher_summary' => $this->text($data['teacher_summary']),
            'limitations' => $this->limitations($data['limitations']),
        ];

        $content = $this->groundSummaries($content, $context, $redactUngroundedSummaries, $notes);
        $this->assertNoClinicalLanguage($content);

        return ['content' => $content, 'notes' => $notes];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{content: array<string, mixed>, notes: list<string>}
     *
     * @throws AiInvalidResponseException
     */
    public function validateGroup(array $data, GroundingContext $context, bool $redactUngroundedSummaries = false): array
    {
        $data = $this->withDefaults($data, ['strengths', 'learning_gaps', 'subjects_needing_attention', 'trend_observations', 'students_for_review', 'limitations']);
        $this->assertStructure($data, $this->commonRules() + [
            'subjects_needing_attention' => ['present', 'array', 'max:15'],
            'subjects_needing_attention.*.subject' => ['required', 'string', 'max:150'],
            'subjects_needing_attention.*.observed_performance' => ['required', 'numeric', 'between:0,100'],
            'subjects_needing_attention.*.reason' => ['required', 'string', 'max:800'],
            'trend_observations' => ['present', 'array', 'max:20'],
            'trend_observations.*.area' => ['required', 'string', 'max:200'],
            'trend_observations.*.direction' => ['required', 'in:improving,declining,stable,mixed'],
            'trend_observations.*.evidence' => ['required', 'string', 'max:800'],
            'students_for_review' => ['present', 'array', 'max:20'],
            'students_for_review.*.learner_ref' => ['required', 'string', 'max:20'],
            'students_for_review.*.reason' => ['required', 'string', 'max:800'],
        ]);

        $notes = [];
        $content = [
            'summary' => $this->text($data['summary']),
            'strengths' => $this->strengths($data['strengths'], $context, $notes),
            'learning_gaps' => $this->learningGaps($data['learning_gaps'], $context, $notes),
            'subjects_needing_attention' => $this->subjectsNeedingAttention($data['subjects_needing_attention'], $context, $notes),
            'trend_observations' => $this->trendObservations($data['trend_observations'], $context, $notes),
            'recommendations' => $this->recommendations($data['recommendations'], $context, $notes),
            'students_for_review' => $this->studentsForReview($data['students_for_review'], $context, $notes),
            'teacher_summary' => $this->text($data['teacher_summary']),
            'limitations' => $this->limitations($data['limitations']),
        ];

        $content = $this->groundSummaries($content, $context, $redactUngroundedSummaries, $notes);
        $this->assertNoClinicalLanguage($content);

        return ['content' => $content, 'notes' => $notes];
    }

    /**
     * @return array<string, list<string>>
     */
    private function commonRules(): array
    {
        return [
            'summary' => ['required', 'string', 'max:4000'],
            'strengths' => ['present', 'array', 'max:15'],
            'strengths.*.subject' => ['required', 'string', 'max:150'],
            'strengths.*.evidence' => ['required', 'string', 'max:800'],
            'learning_gaps' => ['present', 'array', 'max:30'],
            'learning_gaps.*.subject' => ['required', 'string', 'max:150'],
            'learning_gaps.*.topic' => ['nullable', 'string', 'max:150'],
            'learning_gaps.*.observed_performance' => ['required', 'numeric', 'between:0,100'],
            'learning_gaps.*.severity' => ['required', 'in:Low,Moderate,High'],
            'learning_gaps.*.evidence' => ['required', 'string', 'max:800'],
            'recommendations' => ['required', 'array', 'min:1', 'max:20'],
            'recommendations.*.priority' => ['required', 'in:'.implode(',', self::PRIORITIES)],
            'recommendations.*.subject' => ['nullable', 'string', 'max:150'],
            'recommendations.*.topic' => ['nullable', 'string', 'max:150'],
            'recommendations.*.action' => ['required', 'string', 'max:800'],
            'recommendations.*.reason' => ['required', 'string', 'max:800'],
            'recommendations.*.duration' => ['required', 'string', 'max:80'],
            'teacher_summary' => ['required', 'string', 'max:4000'],
            'limitations' => ['present', 'array', 'max:20'],
            'limitations.*' => ['string', 'max:500'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $optionalLists
     * @return array<string, mixed>
     */
    private function withDefaults(array $data, array $optionalLists): array
    {
        foreach ($optionalLists as $key) {
            $data[$key] ??= [];
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, list<string>>  $rules
     */
    private function assertStructure(array $data, array $rules): void
    {
        $validator = Validator::make($data, $rules);

        if ($validator->fails()) {
            throw new AiInvalidResponseException(sprintf('the output did not match the required structure (%s)', $validator->errors()->first()));
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  list<string>  $notes
     * @return list<array{subject: string, evidence: string}>
     */
    private function strengths(array $items, GroundingContext $context, array &$notes): array
    {
        $strengths = [];

        foreach ($items as $item) {
            $subject = $context->subject((string) $item['subject']);

            if ($subject === null) {
                $notes[] = sprintf('Removed a strength for "%s": the subject is not in the student data.', $this->text($item['subject'], 80));

                continue;
            }

            $evidence = $this->text($item['evidence'], 800);

            if ($context->ungroundedFigures($evidence) !== []) {
                $notes[] = sprintf('Replaced unverifiable evidence for the %s strength with database values.', $subject['name']);
                $evidence = sprintf('Subject average %.1f%% (benchmark %s%%).', $subject['average'], $this->number($context->classifier->benchmark));
            }

            $strengths[] = ['subject' => $subject['name'], 'evidence' => $evidence];
        }

        return $strengths;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  list<string>  $notes
     * @return list<array{subject: string, topic: string|null, observed_performance: float, severity: string, evidence: string}>
     */
    private function learningGaps(array $items, GroundingContext $context, array &$notes): array
    {
        $gaps = [];

        foreach ($items as $item) {
            $topicName = trim((string) ($item['topic'] ?? ''));
            $label = $topicName === '' ? (string) $item['subject'] : $item['subject'].' / '.$topicName;

            if ($topicName !== '') {
                $topic = $context->topic((string) $item['subject'], $topicName);

                if ($topic === null) {
                    $notes[] = sprintf('Removed a learning gap for "%s": the topic is not in the data.', $this->text($label, 120));

                    continue;
                }

                [$subjectName, $topicLabel, $actual, $classAverage] = [$topic['subject'], $topic['topic'], $topic['average'], $topic['class_average']];
            } else {
                $subject = $context->subject((string) $item['subject']);

                if ($subject === null) {
                    $notes[] = sprintf('Removed a learning gap for "%s": the subject is not in the data.', $this->text($label, 120));

                    continue;
                }

                [$subjectName, $topicLabel, $actual, $classAverage] = [$subject['name'], null, $subject['average'], null];
            }

            $display = $topicLabel === null ? $subjectName : $subjectName.' / '.$topicLabel;
            $observed = (float) $item['observed_performance'];

            if (abs($observed - $actual) > 0.5) {
                $notes[] = sprintf('Corrected the observed performance for %s from %.1f%% to the database value %.1f%%.', $display, $observed, $actual);
            }

            $severity = $context->classifier->classify($actual);

            if ($severity === null) {
                $notes[] = sprintf('Removed a learning gap for %s: its database average (%.1f%%) meets the benchmark.', $display, $actual);

                continue;
            }

            if ($severity->label() !== $item['severity']) {
                $notes[] = sprintf('Corrected the severity for %s from %s to %s using the configured bands.', $display, $item['severity'], $severity->label());
            }

            $evidence = $this->text($item['evidence'], 800);

            if ($context->ungroundedFigures($evidence) !== []) {
                $notes[] = sprintf('Replaced unverifiable evidence for the %s gap with database values.', $display);
                $evidence = sprintf(
                    '%s average %.1f%% vs. the %s%% benchmark%s.',
                    $topicLabel === null ? 'Subject' : 'Topic',
                    $actual,
                    $this->number($context->classifier->benchmark),
                    $classAverage === null ? '' : sprintf(' (class average %.1f%%)', $classAverage),
                );
            }

            $gaps[] = [
                'subject' => $subjectName,
                'topic' => $topicLabel,
                'observed_performance' => round($actual, 2),
                'severity' => $severity->label(),
                'evidence' => $evidence,
            ];
        }

        return $gaps;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  list<string>  $notes
     * @return list<array{subject: string, reason: string}>
     */
    private function prioritySubjects(array $items, GroundingContext $context, array &$notes): array
    {
        $subjects = [];

        foreach ($items as $item) {
            $subject = $context->subject((string) $item['subject']);

            if ($subject === null) {
                $notes[] = sprintf('Removed priority subject "%s": it is not in the data.', $this->text($item['subject'], 80));

                continue;
            }

            $subjects[] = ['subject' => $subject['name'], 'reason' => $this->groundedText($item['reason'], $context, $notes, 'a priority-subject reason')];
        }

        return $subjects;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  list<string>  $notes
     * @return list<array<string, string|null>>
     */
    private function recommendations(array $items, GroundingContext $context, array &$notes): array
    {
        $recommendations = [];

        foreach ($items as $item) {
            $subjectName = trim((string) ($item['subject'] ?? ''));
            $topicName = trim((string) ($item['topic'] ?? ''));
            $subject = $subjectName === '' ? null : $context->subject($subjectName);
            $topic = $topicName === '' ? null : $context->topic($subjectName, $topicName);

            if ($subjectName !== '' && $subject === null && $topic === null) {
                $notes[] = sprintf('Removed the unknown subject "%s" from a recommendation.', $this->text($subjectName, 80));
            }

            if ($topicName !== '' && $topic === null) {
                $notes[] = sprintf('Removed the unknown topic "%s" from a recommendation.', $this->text($topicName, 80));
            }

            $recommendations[] = [
                'priority' => $item['priority'],
                'subject' => $topic['subject'] ?? $subject['name'] ?? null,
                'topic' => $topic['topic'] ?? null,
                'action' => $this->text($item['action'], 800),
                'reason' => $this->groundedText($item['reason'], $context, $notes, 'a recommendation reason'),
                'duration' => $this->text($item['duration'], 80),
            ];
        }

        usort($recommendations, fn (array $a, array $b): int => array_search($a['priority'], self::PRIORITIES, true) <=> array_search($b['priority'], self::PRIORITIES, true));

        return $recommendations;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  list<string>  $notes
     * @return list<array{subject: string, observed_performance: float, reason: string}>
     */
    private function subjectsNeedingAttention(array $items, GroundingContext $context, array &$notes): array
    {
        $subjects = [];

        foreach ($items as $item) {
            $subject = $context->subject((string) $item['subject']);

            if ($subject === null) {
                $notes[] = sprintf('Removed subject "%s" from subjects needing attention: it is not in the data.', $this->text($item['subject'], 80));

                continue;
            }

            if (abs((float) $item['observed_performance'] - $subject['average']) > 0.5) {
                $notes[] = sprintf('Corrected the observed performance for %s from %.1f%% to the database value %.1f%%.', $subject['name'], (float) $item['observed_performance'], $subject['average']);
            }

            $subjects[] = [
                'subject' => $subject['name'],
                'observed_performance' => $subject['average'],
                'reason' => $this->groundedText($item['reason'], $context, $notes, 'a subject-attention reason'),
            ];
        }

        return $subjects;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  list<string>  $notes
     * @return list<array{area: string, direction: string, evidence: string}>
     */
    private function trendObservations(array $items, GroundingContext $context, array &$notes): array
    {
        $observations = [];

        foreach ($items as $item) {
            $evidence = $this->text($item['evidence'], 800);

            if ($context->ungroundedFigures($evidence) !== []) {
                $notes[] = sprintf('Removed a trend observation for "%s": its figures could not be verified against the data.', $this->text($item['area'], 80));

                continue;
            }

            $observations[] = ['area' => $this->text($item['area'], 200), 'direction' => $item['direction'], 'evidence' => $evidence];
        }

        return $observations;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  list<string>  $notes
     * @return list<array<string, mixed>>
     */
    private function studentsForReview(array $items, GroundingContext $context, array &$notes): array
    {
        $students = [];

        foreach ($items as $item) {
            $reference = strtoupper(trim((string) $item['learner_ref']));
            $learner = $context->learners[$reference] ?? null;

            if ($learner === null) {
                $notes[] = sprintf('Removed an unknown learner reference "%s".', $this->text($item['learner_ref'], 20));

                continue;
            }

            $students[] = ['learner_ref' => $reference] + $learner + [
                'reason' => $this->groundedText($item['reason'], $context, $notes, 'a student-review reason'),
            ];
        }

        return $students;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array{day: int, focus: string|null, activity: string, duration_minutes: int}>
     */
    private function studyPlan(array $items): array
    {
        $plan = array_map(fn (array $item): array => [
            'day' => (int) $item['day'],
            'focus' => isset($item['focus']) ? $this->text($item['focus'], 150) : null,
            'activity' => $this->text($item['activity'], 800),
            'duration_minutes' => (int) $item['duration_minutes'],
        ], $items);

        usort($plan, fn (array $a, array $b): int => $a['day'] <=> $b['day']);

        return $plan;
    }

    /**
     * @param  list<mixed>  $items
     * @return list<string>
     */
    private function limitations(array $items): array
    {
        return array_values(array_filter(array_map(fn (mixed $item): string => $this->text((string) $item, 500), $items)));
    }

    /**
     * Replace unverifiable figures in free text with a visible marker.
     *
     * @param  list<string>  $notes
     */
    private function groundedText(mixed $value, GroundingContext $context, array &$notes, string $field): string
    {
        $text = $this->text((string) $value, 800);
        $ungrounded = $context->ungroundedFigures($text);

        if ($ungrounded === []) {
            return $text;
        }

        $notes[] = sprintf('Removed unverifiable figure(s) %s from %s.', $this->describeFigures($ungrounded), $field);

        return $this->redactFigures($text, $ungrounded);
    }

    /**
     * Figures in the summaries must come from the data. On the first attempt an unverifiable figure rejects
     * the response (so the model can correct it); on the final attempt the figure is redacted and noted.
     *
     * @param  array<string, mixed>  $content
     * @param  list<string>  $notes
     * @return array<string, mixed>
     */
    private function groundSummaries(array $content, GroundingContext $context, bool $redact, array &$notes): array
    {
        foreach (['summary', 'teacher_summary'] as $field) {
            $ungrounded = $context->ungroundedFigures($content[$field]);

            if ($ungrounded === []) {
                continue;
            }

            $label = str_replace('_', ' ', $field);

            if (! $redact) {
                throw new AiInvalidResponseException(sprintf('the %s cited figure(s) not present in the source data (%s).', $label, $this->describeFigures($ungrounded)));
            }

            $content[$field] = $this->redactFigures($content[$field], $ungrounded);
            $notes[] = sprintf('Removed unverifiable figure(s) %s from the %s.', $this->describeFigures($ungrounded), $label);
        }

        return $content;
    }

    /**
     * @param  list<string>  $figures
     */
    private function redactFigures(string $text, array $figures): string
    {
        foreach ($figures as $figure) {
            $text = preg_replace('/(?<![\d.])'.preg_quote($figure, '/').'\s?(%|percent\b|pp\b|percentage points?\b)/iu', '[figure removed]', $text) ?? $text;
        }

        return $text;
    }

    /**
     * @param  list<string>  $figures
     */
    private function describeFigures(array $figures): string
    {
        return implode(', ', array_map(fn (string $figure): string => $figure.'%', $figures));
    }

    /**
     * @param  array<string, mixed>  $content
     */
    private function assertNoClinicalLanguage(array $content): void
    {
        $found = false;

        array_walk_recursive($content, function (mixed $value) use (&$found): void {
            if (is_string($value) && preg_match(self::CLINICAL_TERMS, $value) === 1) {
                $found = true;
            }
        });

        if ($found) {
            throw new AiInvalidResponseException('it contained clinical or diagnostic language, which is not permitted.');
        }
    }

    private function text(mixed $value, int $maximumLength = 4000): string
    {
        return UntrustedText::cleanMultiline((string) $value, $maximumLength);
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
