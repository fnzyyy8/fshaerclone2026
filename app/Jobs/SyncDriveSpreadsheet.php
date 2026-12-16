<?php

namespace App\Jobs;

use App\Models\DriveConnection;
use App\Services\DriveSyncService;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Rewrites the "04. Excel Calon Pelanggan" spreadsheet of a stakeholder Drive. Unique per
 * connection until it starts, so many approvals in a row write it once.
 */
class SyncDriveSpreadsheet implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 180;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public int $uniqueFor = 600;

    public function __construct(public readonly int $connectionId)
    {
        $this->delay(now()->addSeconds(30));
    }

    public function uniqueId(): string
    {
        return (string) $this->connectionId;
    }

    public function handle(DriveSyncService $sync): void
    {
        $connection = DriveConnection::find($this->connectionId);
        if ($connection && $sync->sendSheet($connection) === false) {
            throw new \RuntimeException("Spreadsheet Drive {$connection->name} gagal dikirim.");
        }
    }
}
