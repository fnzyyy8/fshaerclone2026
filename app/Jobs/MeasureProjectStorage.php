<?php

namespace App\Jobs;

use App\Services\ProjectStorageService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Re-measures every project's storage (the "Hitung ulang" button of the Projects page). */
class MeasureProjectStorage implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    // Below the database queue retry_after (240 s), so the job is never started twice.
    public int $timeout = 200;

    /** One run at a time: pressing the button twice does not queue a second one. */
    public int $uniqueFor = 600;

    public function handle(ProjectStorageService $storage): void
    {
        $storage->measureAll();
    }
}
