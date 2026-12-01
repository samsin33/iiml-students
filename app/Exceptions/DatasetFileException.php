<?php

namespace App\Exceptions;

use App\Enums\ImportIssueType;
use RuntimeException;

/**
 * The uploaded file as a whole cannot be imported (unreadable, missing columns, too many rows, no data).
 */
class DatasetFileException extends RuntimeException
{
    /**
     * @param  list<array{type: ImportIssueType, column: string|null, message: string}>  $issues
     */
    public function __construct(string $message, public readonly array $issues = [])
    {
        parent::__construct($message);
    }

    public static function unreadable(string $reason): self
    {
        return new self($reason, [['type' => ImportIssueType::FileError, 'column' => null, 'message' => $reason]]);
    }

    /**
     * @param  list<string>  $missingColumns
     */
    public static function missingColumns(array $missingColumns): self
    {
        $message = sprintf('The file is missing required column(s): %s.', implode(', ', $missingColumns));

        return new self($message, array_map(fn (string $column): array => [
            'type' => ImportIssueType::MissingColumn,
            'column' => $column,
            'message' => sprintf('Required column "%s" was not found in the header row.', $column),
        ], $missingColumns));
    }

    /**
     * @param  list<string>  $duplicateColumns
     */
    public static function duplicateColumns(array $duplicateColumns): self
    {
        $message = sprintf('The header row contains duplicate column(s): %s.', implode(', ', $duplicateColumns));

        return new self($message, [['type' => ImportIssueType::FileError, 'column' => null, 'message' => $message]]);
    }

    public static function rowLimitExceeded(int $rows, int $limit): self
    {
        $message = sprintf('The file contains %d data rows; the maximum per import is %d.', $rows, $limit);

        return new self($message, [['type' => ImportIssueType::RowLimitExceeded, 'column' => null, 'message' => $message]]);
    }

    public static function noData(): self
    {
        return self::unreadable('The file does not contain any data rows below the header row.');
    }
}
