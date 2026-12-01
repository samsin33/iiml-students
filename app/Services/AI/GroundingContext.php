<?php

namespace App\Services\AI;

use App\Services\Analytics\GapSeverityClassifier;
use App\Support\UntrustedText;

/**
 * The database facts an AI response is checked against: known subjects/topics with their averages,
 * learner references, and every figure that appeared in the payload sent to the provider.
 */
final class GroundingContext
{
    /** @var list<float> */
    public readonly array $allowedNumbers;

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, array{name: string, average: float}>  $subjects  keyed by UntrustedText::key(subject)
     * @param  array<string, array{subject: string, topic: string, average: float, class_average: float|null}>  $topics  keyed by "subjectKey|topicKey"
     * @param  array<string, array{student_id: int, student_code: string, student_name: string}>  $learners  keyed by learner_ref
     */
    public function __construct(
        public readonly array $payload,
        public readonly array $subjects,
        public readonly array $topics,
        public readonly GapSeverityClassifier $classifier,
        public readonly array $learners = [],
    ) {
        $numbers = [0.0, 100.0];
        array_walk_recursive($payload, function (mixed $value) use (&$numbers): void {
            if (is_int($value) || is_float($value)) {
                $numbers[] = abs((float) $value);
            } elseif (is_string($value) && preg_match_all('/\d+(?:\.\d+)?/', $value, $matches) > 0) {
                foreach ($matches[0] as $match) {
                    $numbers[] = (float) $match;
                }
            }
        });

        $this->allowedNumbers = array_values(array_unique($numbers, SORT_REGULAR));
    }

    /**
     * @return array{name: string, average: float}|null
     */
    public function subject(string $name): ?array
    {
        return $this->subjects[UntrustedText::key($name)] ?? null;
    }

    /**
     * Find a topic by subject and topic name, falling back to a unique match on the topic name alone.
     *
     * @return array{subject: string, topic: string, average: float, class_average: float|null}|null
     */
    public function topic(string $subject, string $topic): ?array
    {
        $exact = $this->topics[UntrustedText::key($subject).'|'.UntrustedText::key($topic)] ?? null;

        if ($exact !== null) {
            return $exact;
        }

        $matches = array_values(array_filter(
            $this->topics,
            fn (array $candidate): bool => UntrustedText::key($candidate['topic']) === UntrustedText::key($topic),
        ));

        return count($matches) === 1 ? $matches[0] : null;
    }

    /**
     * Figures followed by %, "percent", "pp" or "percentage points" that do not match any supplied value
     * at the precision cited (e.g. "49%" is accepted for 48.6 but "52%" is not).
     *
     * @return list<string>
     */
    public function ungroundedFigures(string $text): array
    {
        preg_match_all('/(?<![\d.])(\d{1,3}(?:\.\d+)?)\s?(?:%|percent\b|pp\b|percentage points?\b)/iu', $text, $matches);
        $ungrounded = [];

        foreach ($matches[1] as $raw) {
            $decimals = str_contains($raw, '.') ? strlen(substr($raw, strpos($raw, '.') + 1)) : 0;
            $tolerance = 0.5 * (10 ** -$decimals) + 1e-9;
            $value = (float) $raw;
            $grounded = false;

            foreach ($this->allowedNumbers as $allowed) {
                if (abs($allowed - $value) <= $tolerance) {
                    $grounded = true;
                    break;
                }
            }

            if (! $grounded) {
                $ungrounded[] = $raw;
            }
        }

        return array_values(array_unique($ungrounded));
    }
}
