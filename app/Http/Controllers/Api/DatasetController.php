<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\DatasetDownloadRequest;
use App\Services\Import\DatasetImporter;
use App\Services\Import\DatasetLibrary;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DatasetController extends Controller
{
    /**
     * Download a bundled dataset (template, sample or invalid test data) as CSV or XLSX.
     */
    public function download(DatasetDownloadRequest $request, string $dataset, DatasetLibrary $library): BinaryFileResponse
    {
        if ($request->exportFormat() === 'xlsx') {
            return response()->download($library->toXlsx($dataset), $library->filename($dataset, 'xlsx'))->deleteFileAfterSend();
        }

        return response()->download($library->path($dataset), $library->filename($dataset, 'csv'), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function template(DatasetDownloadRequest $request, DatasetLibrary $library): BinaryFileResponse
    {
        return $this->download($request, 'template', $library);
    }

    /**
     * Import the bundled synthetic sample dataset through the regular import pipeline.
     */
    public function importSample(DatasetImporter $importer, DatasetLibrary $library): JsonResponse
    {
        return ImportController::batchResponse($importer->importFromPath($library->path('sample'), 'sample'));
    }
}
