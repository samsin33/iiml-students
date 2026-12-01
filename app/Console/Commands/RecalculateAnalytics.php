<?php

namespace App\Console\Commands;

use App\Services\RiskScoring\StudentSnapshotService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('analyzer:recalculate')]
#[Description('Recalculate every student analytics snapshot and rule-based risk score')]
class RecalculateAnalytics extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(StudentSnapshotService $snapshots): int
    {
        $count = $snapshots->recalculateAll();

        $this->components->info(sprintf('Recalculated analytics snapshots for %d student(s).', $count));

        return self::SUCCESS;
    }
}
