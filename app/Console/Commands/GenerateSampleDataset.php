<?php

namespace App\Console\Commands;

use App\Support\SampleData\SampleDatasetGenerator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('analyzer:generate-sample-dataset {--path= : Output path (defaults to datasets/sample_students.csv)}')]
#[Description('Regenerate the deterministic synthetic sample dataset (fixed random seed)')]
class GenerateSampleDataset extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(SampleDatasetGenerator $generator): int
    {
        $path = $this->option('path') ?: base_path('datasets/sample_students.csv');
        $rows = $generator->writeCsv($path);

        $this->components->info(sprintf('Wrote %d synthetic rows to %s (seed %d).', $rows, $path, SampleDatasetGenerator::SEED));

        return self::SUCCESS;
    }
}
