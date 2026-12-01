<?php

namespace App\Enums;

/**
 * Errors reject a row (or the whole file); warnings are informational and never reject data.
 */
enum ImportIssueSeverity: string
{
    case Error = 'error';
    case Warning = 'warning';

    public function label(): string
    {
        return match ($this) {
            self::Error => 'Error',
            self::Warning => 'Warning',
        };
    }
}
