<?php

namespace App\Services\Import;

use App\Models\Assessment;
use App\Models\ImportBatch;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Topic;
use App\Services\RiskScoring\StudentSnapshotService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes an import batch with its results, metrics and issues, then removes records left orphaned.
 */
class ImportBatchDeleter
{
    public function __construct(private readonly StudentSnapshotService $snapshots) {}

    /**
     * @throws LockTimeoutException
     */
    public function delete(ImportBatch $batch): void
    {
        $storedPath = $batch->stored_path;

        Cache::lock(DatasetImporter::LOCK_NAME, (int) config('analyzer.import.lock_seconds'))->block(30, function () use ($batch): void {
            DB::transaction(function () use ($batch): void {
                $batch->delete();
                $this->removeOrphans();
            });
        });

        if ($storedPath !== null) {
            Storage::disk((string) config('analyzer.import.disk'))->delete($storedPath);
        }

        $this->snapshots->recalculateAll();
    }

    private function removeOrphans(): void
    {
        Student::query()->whereDoesntHave('results')->whereDoesntHave('metrics')->delete();
        Topic::query()->whereDoesntHave('results')->delete();
        Assessment::query()->whereDoesntHave('results')->whereDoesntHave('metrics')->delete();
        Subject::query()->whereDoesntHave('topics')->whereDoesntHave('results')->delete();
        SchoolClass::query()->whereDoesntHave('students')->whereDoesntHave('results')->delete();
    }
}
