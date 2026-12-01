<?php

namespace App\Services\AI;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\Date;

/**
 * The moment by which one AI request must be finished.
 *
 * Provider calls take their timeouts from the time that remains, so a slow or overloaded provider ends
 * in a clean, retryable error instead of the web server or PHP cutting the request off.
 */
final class Deadline
{
    private function __construct(
        private readonly CarbonImmutable $startedAt,
        private readonly CarbonImmutable $expiresAt,
    ) {}

    public static function in(float $seconds): self
    {
        $now = Date::now()->toImmutable();

        return new self($now, $now->addMilliseconds((int) round(max(0.0, $seconds) * 1000)));
    }

    public function remainingSeconds(): float
    {
        return max(0.0, $this->secondsBetween(Date::now(), $this->expiresAt));
    }

    public function elapsedSeconds(): float
    {
        return max(0.0, $this->secondsBetween($this->startedAt, Date::now()));
    }

    /**
     * A deadline that expires after the given share of the remaining time, e.g. 0.5 for half of it.
     */
    public function portion(float $share): self
    {
        return self::in($this->remainingSeconds() * $share);
    }

    private function secondsBetween(DateTimeInterface $from, DateTimeInterface $to): float
    {
        return CarbonImmutable::instance($from)->diffInMilliseconds($to) / 1000;
    }
}
