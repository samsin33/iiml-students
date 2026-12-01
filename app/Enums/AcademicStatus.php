<?php

namespace App\Enums;

/**
 * Performance band of a student's overall average relative to configured thresholds.
 */
enum AcademicStatus: string
{
    case Excelling = 'excelling';
    case OnTrack = 'on_track';
    case ApproachingBenchmark = 'approaching_benchmark';
    case BelowBenchmark = 'below_benchmark';
    case WellBelowBenchmark = 'well_below_benchmark';

    public function label(): string
    {
        return match ($this) {
            self::Excelling => 'Excelling',
            self::OnTrack => 'On Track',
            self::ApproachingBenchmark => 'Approaching Benchmark',
            self::BelowBenchmark => 'Below Benchmark',
            self::WellBelowBenchmark => 'Well Below Benchmark',
        };
    }
}
