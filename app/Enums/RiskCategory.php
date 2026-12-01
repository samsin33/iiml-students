<?php

namespace App\Enums;

/**
 * Rule-based academic risk category derived from the 0–100 risk score.
 */
enum RiskCategory: string
{
    case Low = 'low';
    case Moderate = 'moderate';
    case High = 'high';

    public function label(): string
    {
        return match ($this) {
            self::Low => 'Low Risk',
            self::Moderate => 'Moderate Risk',
            self::High => 'High Risk',
        };
    }
}
