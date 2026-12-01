<?php

namespace App\Enums;

/**
 * Severity of a learning gap relative to the configured academic benchmark.
 */
enum GapSeverity: string
{
    case Low = 'low';
    case Moderate = 'moderate';
    case High = 'high';

    public function label(): string
    {
        return match ($this) {
            self::Low => 'Low',
            self::Moderate => 'Moderate',
            self::High => 'High',
        };
    }

    public function rank(): int
    {
        return match ($this) {
            self::Low => 1,
            self::Moderate => 2,
            self::High => 3,
        };
    }

    public static function fromLabel(string $label): ?self
    {
        foreach (self::cases() as $case) {
            if (strcasecmp($case->label(), trim($label)) === 0) {
                return $case;
            }
        }

        return null;
    }
}
