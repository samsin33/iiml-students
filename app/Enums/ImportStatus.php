<?php

namespace App\Enums;

enum ImportStatus: string
{
    case Processing = 'processing';
    case Completed = 'completed';
    case CompletedWithErrors = 'completed_with_errors';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Processing => 'Processing',
            self::Completed => 'Completed',
            self::CompletedWithErrors => 'Completed with issues',
            self::Failed => 'Failed',
        };
    }

    public function isSuccessful(): bool
    {
        return $this === self::Completed || $this === self::CompletedWithErrors;
    }
}
