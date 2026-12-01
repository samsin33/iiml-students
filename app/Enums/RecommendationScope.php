<?php

namespace App\Enums;

enum RecommendationScope: string
{
    case Student = 'student';
    case SchoolClass = 'class';
    case Institution = 'institution';

    public function label(): string
    {
        return match ($this) {
            self::Student => 'Student recommendations',
            self::SchoolClass => 'Class insights',
            self::Institution => 'Institution management summary',
        };
    }
}
