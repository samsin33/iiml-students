<?php

namespace App\Http\Controllers\Api;

use App\Enums\ImportStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreImportRequest;
use App\Http\Resources\ImportBatchResource;
use App\Models\ImportBatch;
use App\Services\Import\DatasetImporter;
use App\Services\Import\ImportBatchDeleter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ImportController extends Controller
{
    /**
     * Import history, newest first.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = min(100, max(5, $request->integer('per_page', 15)));

        return ImportBatchResource::collection(ImportBatch::query()->latest('id')->paginate($perPage));
    }

    /**
     * Upload and import a CSV/XLSX dataset.
     */
    public function store(StoreImportRequest $request, DatasetImporter $importer): JsonResponse
    {
        return self::batchResponse($importer->importUploadedFile($request->file('file')));
    }

    public function show(ImportBatch $import): ImportBatchResource
    {
        return new ImportBatchResource($import->load(['importErrors' => fn ($query) => $query->orderBy('id')->limit(50)]));
    }

    /**
     * Delete an import batch with its results, metrics and issues (and any records left orphaned).
     */
    public function destroy(ImportBatch $import, ImportBatchDeleter $deleter): JsonResponse
    {
        $id = $import->id;
        $deleter->delete($import);

        return response()->json(['message' => sprintf('Import #%d and the records it created were deleted. Analytics were recalculated.', $id)]);
    }

    /**
     * 201 for a processed import (even with rejected rows); 422 when the file as a whole failed.
     */
    public static function batchResponse(ImportBatch $batch): JsonResponse
    {
        $batch->load(['importErrors' => fn ($query) => $query->orderBy('id')->limit(50)]);
        $failed = $batch->status === ImportStatus::Failed;

        return (new ImportBatchResource($batch))
            ->additional(['message' => $failed
                ? 'The file could not be imported: '.$batch->failure_reason
                : sprintf('Import #%d processed: %d row(s) imported, %d rejected, %d warning(s).', $batch->id, $batch->imported_rows, $batch->rejected_rows, $batch->warning_count)])
            ->response()
            ->setStatusCode($failed ? 422 : 201);
    }
}
