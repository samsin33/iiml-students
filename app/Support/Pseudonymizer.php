<?php

namespace App\Support;

/**
 * Creates stable, non-reversible learner references so AI providers never receive names or real IDs.
 */
final class Pseudonymizer
{
    public function __construct(private readonly string $secret) {}

    public function studentReference(int $studentId): string
    {
        return 'STU-'.substr(hash_hmac('sha256', 'student:'.$studentId, $this->secret), 0, 8);
    }
}
