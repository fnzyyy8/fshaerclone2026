<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Realtime broadcasts (Laravel Reverb) are a bonus: a list reloading by itself.
 * If Reverb is down or unreachable, the save/validate/delete that triggered the broadcast
 * has already happened, so the request must still succeed. The error is only logged.
 */
class Realtime
{
    /**
     * Run $broadcast after the current database transaction commits (right away when there is none),
     * reporting instead of throwing when it fails.
     */
    public static function send(callable $broadcast): void
    {
        DB::afterCommit(fn () => rescue($broadcast, report: true));
    }
}
