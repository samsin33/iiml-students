<?php

namespace App\Enums;

/**
 * Descriptive classification of chronological assessment averages (no forecasting).
 */
enum PerformanceTrend: string
{
    case Improving = 'improving';
    case Declining = 'declining';
    case Consistent = 'consistent';
    case Fluctuating = 'fluctuating';
    case InsufficientData = 'insufficient_data';

    public function label(): string
    {
        return match ($this) {
            self::Improving => 'Improving',
            self::Declining => 'Declining',
            self::Consistent => 'Consistent',
            self::Fluctuating => 'Fluctuating',
            self::InsufficientData => 'Insufficient historical data',
        };
    }
}
