<?php

namespace App\Console\Commands;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Spatie\Health\Commands\PauseHealthChecksCommand;
use Spatie\Health\Commands\RunHealthChecksCommand as BaseRunHealthChecksCommand;
use Spatie\Health\Health;
use Spatie\Health\ResultStores\ResultStore;
use Throwable;

/**
 * `health:check` that still alerts when MySQL is unreachable.
 *
 * The package version reads the "paused" flag from the default cache store
 * (the database in production) before running any check, and saves results
 * to the database after notifying, so a MySQL outage crashed the command
 * before the Telegram alert could go out. Here both are best effort: an
 * unreadable pause flag means "not paused", and a result store that fails
 * is logged and skipped.
 *
 * Bound over the package command in AppServiceProvider, so the scheduler,
 * `php artisan health:check` and /health?fresh all use this class.
 */
class RunHealthChecksCommand extends BaseRunHealthChecksCommand
{
    public function handle(): int
    {
        if ($this->checksArePaused()) {
            $this->info('Checks paused');

            return self::SUCCESS;
        }

        $this->info('Running checks...');

        $results = $this->runChecks();

        if (! $this->option('no-notification') && config('health.notifications.enabled', false)) {
            $this->sendNotification($results);
        }

        if (! $this->option('do-not-store-results')) {
            $this->storeResults($results);
        }

        $this->line('');
        $this->info('All done!');

        return $this->determineCommandResult($results);
    }

    protected function checksArePaused(): bool
    {
        try {
            return (bool) Cache::get(PauseHealthChecksCommand::CACHE_KEY);
        } catch (Throwable $e) {
            Log::warning('health:check could not read the pause flag, running checks', ['error' => $e->getMessage()]);

            return false;
        }
    }

    protected function storeResults(Collection $results): self
    {
        app(Health::class)
            ->resultStores()
            ->each(function (ResultStore $store) use ($results) {
                try {
                    $store->save($results);
                } catch (Throwable $e) {
                    Log::warning('health:check could not store results', [
                        'store' => $store::class,
                        'error' => $e->getMessage(),
                    ]);
                }
            });

        return $this;
    }
}
