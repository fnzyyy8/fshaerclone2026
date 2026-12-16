<?php

namespace App\Jobs;

use App\Models\DriveConnection;
use App\Services\DriveSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Sends the files of one customer module to one stakeholder Drive (DriveSyncService), then
 * refreshes its spreadsheet. A failed file makes the job retry; files already sent in this
 * run are skipped, so a retry only sends what is missing.
 */
class SendCustomerToDrive implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 200;   // below the queue retry_after (240); a retry skips files already sent

    /** @var list<int> */
    public array $backoff = [60, 300];

    /** @param  int|null  $since  resend the files sent before this time (null: send only the missing ones) */
    public function __construct(
        public readonly int $connectionId,
        public readonly string $reffId,
        public readonly string $module,
        public readonly ?int $since = null,
    ) {}

    public function handle(DriveSyncService $sync): void
    {
        $connection = DriveConnection::find($this->connectionId);
        if (! $connection?->isActive()) {
            return; // deleted or disconnected: "Sinkron Ulang" sends it after reconnecting
        }

        $result = $sync->sendCustomer($connection, $this->reffId, $this->module, $this->since);
        if ($result['sent'] > 0) {
            $sync->queueSheet($connection);
        }
        if ($result['failed'] > 0) {
            throw new \RuntimeException("{$result['failed']} file {$this->module} {$this->reffId} gagal dikirim ke Drive {$connection->name}.");
        }
    }
}
