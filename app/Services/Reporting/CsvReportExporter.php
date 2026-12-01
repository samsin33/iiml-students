<?php

namespace App\Services\Reporting;

use App\Support\CsvCellSanitizer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams tabular data as UTF-8 CSV (with BOM for spreadsheet compatibility).
 *
 * Every cell passes through CsvCellSanitizer to neutralise spreadsheet formula injection.
 */
class CsvReportExporter
{
    /**
     * @param  list<string>  $headers
     * @param  iterable<array<int, mixed>>  $rows
     */
    public function download(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, CsvCellSanitizer::sanitizeRow($headers), ',', '"', '');

            foreach ($rows as $row) {
                fputcsv($handle, CsvCellSanitizer::sanitizeRow(array_map(
                    fn (mixed $value): mixed => is_bool($value) ? ($value ? 'Yes' : 'No') : $value,
                    $row,
                )), ',', '"', '');
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param  array<string, mixed>  $report
     */
    public function downloadReport(array $report): StreamedResponse
    {
        return $this->download(PdfReportRenderer::filename($report, 'csv'), $report['csv']['headers'], $report['csv']['rows']);
    }
}
