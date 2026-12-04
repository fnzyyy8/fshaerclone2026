<?php

namespace App\Health;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;

/**
 * Fails when queued jobs failed recently, or when jobs wait too long because
 * the queue worker (aergas-prod-queue) has stopped. Without this a failed job
 * only shows up in `php artisan queue:failed`, and nobody looks there.
 *
 * The failed-jobs window matches the alert throttle (60 minutes), so one
 * failure gives one alert and the check turns green again on its own.
 */
class QueueCheck extends Check
{
    private int $failedWithinMinutes = 60;

    private int $maxWaitMinutes = 10;

    public function failedWithinMinutes(int $minutes): self
    {
        $this->failedWithinMinutes = $minutes;

        return $this;
    }

    public function maxWaitMinutes(int $minutes): self
    {
        $this->maxWaitMinutes = $minutes;

        return $this;
    }

    public function run(): Result
    {
        $failed = DB::table(config('queue.failed.table', 'failed_jobs'))
            ->where('failed_at', '>=', Carbon::now()->subMinutes($this->failedWithinMinutes))
            ->pluck('payload')
            ->map(fn (string $payload) => json_decode($payload, true)['displayName'] ?? 'unknown job')
            ->countBy();

        $problems = [];
        $result = Result::make();

        if ($failed->isNotEmpty()) {
            $names = $failed->map(fn (int $count, string $name) => class_basename($name).($count > 1 ? " ×{$count}" : ''))
                ->implode(', ');
            $problems[] = "{$failed->sum()} job gagal dalam {$this->failedWithinMinutes} menit terakhir: {$names}. "
                .'Lihat `php artisan queue:failed`';
        }

        $waiting = null;
        if (config('queue.default') === 'database') {
            $table = config('queue.connections.database.table', 'jobs');
            $oldest = DB::table($table)->whereNull('reserved_at')->min('available_at');
            $waiting = $oldest ? (int) floor((Carbon::now()->getTimestamp() - $oldest) / 60) : 0;

            if ($waiting >= $this->maxWaitMinutes) {
                $pending = DB::table($table)->whereNull('reserved_at')->count();
                $problems[] = "{$pending} job menunggu, yang tertua {$waiting} menit: queue worker mungkin berhenti";
            }
        }

        $result->meta([
            'failed_recently' => $failed->sum(),
            'oldest_waiting_minutes' => $waiting,
        ]);

        if ($problems) {
            return $result->shortSummary('bermasalah')->failed(implode('. ', $problems));
        }

        return $result->shortSummary('OK')->ok();
    }
}
