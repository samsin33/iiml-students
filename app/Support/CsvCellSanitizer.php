<?php

namespace App\Support;

/**
 * Neutralises spreadsheet formula injection (CSV injection) in exported cells.
 *
 * Text that begins with =, +, -, @, a tab or a carriage return is prefixed with a single
 * quote so spreadsheet software treats it as text. Genuine numbers (for example "-5.5")
 * are left unchanged.
 */
final class CsvCellSanitizer
{
    public static function sanitize(mixed $value): mixed
    {
        if (! is_string($value) || $value === '' || is_numeric($value)) {
            return $value;
        }

        if (preg_match('/^[=+\-@\t\r]/', $value) === 1) {
            return "'".$value;
        }

        return $value;
    }

    /**
     * @param  array<int|string, mixed>  $row
     * @return array<int|string, mixed>
     */
    public static function sanitizeRow(array $row): array
    {
        return array_map(self::sanitize(...), $row);
    }
}
