<?php

namespace App\Enums;

enum ImportIssueType: string
{
    case FileError = 'file_error';
    case MissingColumn = 'missing_column';
    case UnknownColumn = 'unknown_column';
    case RowLimitExceeded = 'row_limit_exceeded';
    case EncodingConverted = 'encoding_converted';
    case MissingValue = 'missing_value';
    case InvalidValue = 'invalid_value';
    case InvalidType = 'invalid_type';
    case InvalidDate = 'invalid_date';
    case InvalidScore = 'invalid_score';
    case ZeroMaxScore = 'zero_max_score';
    case ScoreExceedsMax = 'score_exceeds_max';
    case PercentageOutOfRange = 'percentage_out_of_range';
    case DuplicateInFile = 'duplicate_in_file';
    case DuplicateExisting = 'duplicate_existing';
    case StudentConflict = 'student_conflict';
    case MetricConflict = 'metric_conflict';
    case MissingMetric = 'missing_metric';

    public function label(): string
    {
        return match ($this) {
            self::FileError => 'File error',
            self::MissingColumn => 'Missing column',
            self::UnknownColumn => 'Unrecognised column',
            self::RowLimitExceeded => 'Row limit exceeded',
            self::EncodingConverted => 'Encoding converted',
            self::MissingValue => 'Missing value',
            self::InvalidValue => 'Invalid value',
            self::InvalidType => 'Invalid data type',
            self::InvalidDate => 'Invalid date',
            self::InvalidScore => 'Invalid score',
            self::ZeroMaxScore => 'Zero maximum score',
            self::ScoreExceedsMax => 'Score exceeds maximum',
            self::PercentageOutOfRange => 'Percentage out of range',
            self::DuplicateInFile => 'Duplicate row in file',
            self::DuplicateExisting => 'Duplicate of existing record',
            self::StudentConflict => 'Conflicting student identity',
            self::MetricConflict => 'Inconsistent repeated metric',
            self::MissingMetric => 'Missing optional metric',
        };
    }

    public function isDuplicate(): bool
    {
        return $this === self::DuplicateInFile || $this === self::DuplicateExisting;
    }
}
