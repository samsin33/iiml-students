<?php

namespace Database\Seeders;

use App\Services\Import\DatasetImporter;
use App\Services\Import\DatasetLibrary;
use Illuminate\Database\Seeder;

/**
 * Loads datasets/sample_students.csv through the real import pipeline (validation, consolidation,
 * risk scoring). Running it again is safe: an already-imported file is skipped.
 */
class SampleDatasetSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(DatasetImporter $importer, DatasetLibrary $library): void
    {
        $path = $library->path('sample');
        $existing = $importer->findCompletedBatchForFile($path);

        if ($existing !== null) {
            $this->command?->info(sprintf('Sample dataset already imported (import #%d); skipping.', $existing->id));

            return;
        }

        $batch = $importer->importFromPath($path, 'seeder');

        $this->command?->info(sprintf(
            'Imported sample dataset as import #%d: %d rows imported, %d rejected, %d warning(s).',
            $batch->id,
            $batch->imported_rows,
            $batch->rejected_rows,
            $batch->warning_count,
        ));
    }
}
