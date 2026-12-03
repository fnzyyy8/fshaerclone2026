<?php

namespace App\Console\Commands;

use App\Services\BroadcastService;
use Illuminate\Console\Command;

class PruneBroadcasts extends Command
{
    protected $signature = 'broadcasts:prune';

    protected $description = 'Delete finished broadcasts (expired, or seen by every recipient) with their views, recipients and image files';

    public function handle(BroadcastService $broadcasts): int
    {
        ['broadcasts' => $deleted, 'files' => $files] = $broadcasts->prune();

        $this->info("Deleted {$deleted} broadcast(s) and {$files} orphaned image file(s).");

        return self::SUCCESS;
    }
}
