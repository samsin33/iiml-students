<?php

namespace App\Services\Import;

use App\Exceptions\DatasetFileException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * Reads CSV and XLSX dataset files into header-mapped rows.
 *
 * Row numbers match what a user sees in a spreadsheet (the header is normally row 1).
 * Cell contents are returned as untrusted strings; validation happens in DatasetRowValidator.
 */
class DatasetReader
{
    /**
     * @return array{rows: list<array{row_number: int, values: array<string, string|null>}>, columns: list<string>, unknown_columns: list<string>, blank_rows: int, delimiter: string|null, encoding: string}
     *
     * @throws DatasetFileException
     */
    public function read(string $path, string $extension, int $maximumRows): array
    {
        $extension = strtolower($extension);

        [$records, $delimiter, $encoding] = $extension === 'xlsx'
            ? [$this->readSpreadsheet($path), null, 'XLSX']
            : $this->readCsv($path);

        return $this->mapRecords($records, $maximumRows) + ['delimiter' => $delimiter, 'encoding' => $encoding];
    }

    /**
     * @return array{0: list<array{0: int, 1: list<mixed>}>, 1: string, 2: string}
     */
    private function readCsv(string $path): array
    {
        $content = @file_get_contents($path);

        if ($content === false) {
            throw DatasetFileException::unreadable('The CSV file could not be read.');
        }

        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }

        $encoding = 'UTF-8';

        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
            $encoding = 'Windows-1252';
        }

        $delimiter = $this->detectDelimiter($content);
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $content);
        rewind($stream);

        $records = [];
        $rowNumber = 0;

        while (($cells = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            $rowNumber++;
            $records[] = [$rowNumber, $cells === [null] ? [] : $cells];
        }

        fclose($stream);

        return [$records, $delimiter, $encoding];
    }

    /**
     * @return list<array{0: int, 1: list<mixed>}>
     */
    private function readSpreadsheet(string $path): array
    {
        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            $reader->setReadEmptyCells(false);
            $sheet = $reader->load($path)->getSheet(0);
            $cells = $sheet->toArray(null, calculateFormulas: false, formatData: false);
        } catch (Throwable) {
            throw DatasetFileException::unreadable('The XLSX file could not be read. Make sure it is a valid Excel workbook.');
        }

        $records = [];

        foreach (array_values($cells) as $index => $row) {
            $records[] = [$index + 1, array_values($row)];
        }

        return $records;
    }

    /**
     * @param  list<array{0: int, 1: list<mixed>}>  $records
     * @return array{rows: list<array{row_number: int, values: array<string, string|null>}>, columns: list<string>, unknown_columns: list<string>, blank_rows: int}
     */
    private function mapRecords(array $records, int $maximumRows): array
    {
        $headerIndex = null;

        foreach ($records as $index => [, $cells]) {
            if ($this->hasContent($cells)) {
                $headerIndex = $index;
                break;
            }
        }

        if ($headerIndex === null) {
            throw DatasetFileException::unreadable('The file is empty.');
        }

        [$columnMap, $unknownColumns] = $this->mapHeader($records[$headerIndex][1]);

        $rows = [];
        $blankRows = 0;

        foreach (array_slice($records, $headerIndex + 1) as [$rowNumber, $cells]) {
            if (! $this->hasContent($cells)) {
                $blankRows++;

                continue;
            }

            $values = [];

            foreach ($columnMap as $column => $cellIndex) {
                $values[$column] = $this->stringValue($cells[$cellIndex] ?? null, $column);
            }

            $rows[] = ['row_number' => $rowNumber, 'values' => $values];
        }

        if ($rows === []) {
            throw DatasetFileException::noData();
        }

        if (count($rows) > $maximumRows) {
            throw DatasetFileException::rowLimitExceeded(count($rows), $maximumRows);
        }

        return [
            'rows' => $rows,
            'columns' => array_keys($columnMap),
            'unknown_columns' => $unknownColumns,
            'blank_rows' => $blankRows,
        ];
    }

    /**
     * @param  list<mixed>  $headerCells
     * @return array{0: array<string, int>, 1: list<string>}
     */
    private function mapHeader(array $headerCells): array
    {
        $known = DatasetColumns::all();
        $columnMap = [];
        $duplicates = [];
        $unknown = [];

        foreach ($headerCells as $index => $cell) {
            $name = DatasetColumns::normalizeHeader($cell);

            if ($name === '') {
                continue;
            }

            if (! in_array($name, $known, true)) {
                $unknown[] = mb_substr(trim((string) $cell), 0, 60);

                continue;
            }

            if (isset($columnMap[$name])) {
                $duplicates[] = $name;

                continue;
            }

            $columnMap[$name] = $index;
        }

        if ($duplicates !== []) {
            throw DatasetFileException::duplicateColumns(array_values(array_unique($duplicates)));
        }

        $missing = array_values(array_diff(DatasetColumns::REQUIRED, array_keys($columnMap)));

        if ($missing !== []) {
            throw DatasetFileException::missingColumns($missing);
        }

        return [$columnMap, $unknown];
    }

    /**
     * Convert a raw cell to a trimmed string, preserving the exact numeric value.
     * Numeric assessment dates from XLSX files are Excel serial dates and become YYYY-MM-DD.
     */
    private function stringValue(mixed $value, string $column): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($column === 'assessment_date' && (is_int($value) || is_float($value))) {
            try {
                return ExcelDate::excelToDateTimeObject($value)->format('Y-m-d');
            } catch (Throwable) {
                return (string) $value;
            }
        }

        if (is_bool($value)) {
            return $value ? 'TRUE' : 'FALSE';
        }

        if (is_float($value)) {
            $formatted = rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');

            return $formatted === '-0' ? '0' : $formatted;
        }

        $string = trim((string) $value);

        return $string === '' ? null : $string;
    }

    /**
     * @param  list<mixed>  $cells
     */
    private function hasContent(array $cells): bool
    {
        foreach ($cells as $cell) {
            if ($cell !== null && trim((string) $cell) !== '') {
                return true;
            }
        }

        return false;
    }

    private function detectDelimiter(string $content): string
    {
        foreach (preg_split('/\R/', $content) ?: [] as $line) {
            if (trim($line) === '') {
                continue;
            }

            $counts = [
                ',' => substr_count($line, ','),
                ';' => substr_count($line, ';'),
                "\t" => substr_count($line, "\t"),
            ];
            arsort($counts);
            $delimiter = array_key_first($counts);

            return $counts[$delimiter] > 0 ? $delimiter : ',';
        }

        return ',';
    }
}
