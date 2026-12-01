<?php

namespace App\Http\Controllers\Api;

use App\Enums\ImportIssueSeverity;
use App\Http\Controllers\Controller;
use App\Http\Requests\ImportErrorIndexRequest;
use App\Http\Resources\ImportErrorResource;
use App\Models\ImportBatch;
use App\Models\ImportError;
use App\Services\Reporting\CsvReportExporter;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportErrorController extends Controller
{
    /**
     * Rejection reasons and warnings for an import (file-level issues first, then by row).
     */
    public function index(ImportErrorIndexRequest $request, ImportBatch $import): AnonymousResourceCollection
    {
        $issues = $import->importErrors()
            ->when($request->validated('severity'), fn ($query, string $severity) => $query->where('severity', $severity))
            ->when($request->validated('type'), fn ($query, string $type) => $query->where('type', $type))
            ->orderByRaw('CASE WHEN source_row_number IS NULL THEN 0 ELSE 1 END')
            ->orderBy('source_row_number')
            ->orderBy('id')
            ->paginate($request->validated('per_page') ?? 50);

        return ImportErrorResource::collection($issues)->additional(['meta' => ['counts' => [
            'errors' => $import->importErrors()->where('severity', ImportIssueSeverity::Error)->count(),
            'warnings' => $import->importErrors()->where('severity', ImportIssueSeverity::Warning)->count(),
        ]]]);
    }

    /**
     * Download the error report as CSV (row number and reason for every issue).
     */
    public function export(ImportBatch $import, CsvReportExporter $exporter): StreamedResponse
    {
        $rows = $import->importErrors()
            ->orderByRaw('CASE WHEN source_row_number IS NULL THEN 0 ELSE 1 END')
            ->orderBy('source_row_number')
            ->orderBy('id')
            ->lazy()
            ->map(fn (ImportError $issue): array => [
                $issue->source_row_number ?? 'file',
                $issue->severity->label(),
                $issue->type->label(),
                $issue->column_name,
                $issue->raw_value,
                $issue->message,
            ]);

        return $exporter->download(
            sprintf('import-%d-error-report.csv', $import->id),
            ['Row number', 'Severity', 'Type', 'Column', 'Value', 'Reason'],
            $rows,
        );
    }
}
