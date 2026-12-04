<?php

namespace App\Notifications;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Spatie\Health\Checks\Result;
use Spatie\Health\Enums\Status;
use Spatie\Health\Notifications\CheckFailedNotification;
use Spatie\Health\Notifications\Notifiable;
use Throwable;

/**
 * spatie/laravel-health's failure notification with a throttle that does not
 * need MySQL.
 *
 * The package keeps its "last sent" timestamp in the default cache store
 * only: when MySQL is down the throttle lookup throws and the alert about
 * MySQL being down is never sent. This version tries the stores in
 * health.notifications.throttle_cache_stores in order (database, then file):
 * the database survives container recreates on deploy, so the window is not
 * reset each time, and the file store takes over while MySQL is down. If no
 * store works, the alert is sent anyway: a duplicate beats silence.
 *
 * The throttle key includes the set of failing checks, so a new problem (for
 * example the database going down an hour after a disk-space warning) alerts
 * straight away instead of waiting for the previous alert's window to expire.
 */
class HealthCheckFailedNotification extends CheckFailedNotification
{
    public function shouldSend(Notifiable $notifiable, string $channel): bool
    {
        if (! config('health.notifications.enabled')) {
            return false;
        }

        $throttleMinutes = (int) config('health.notifications.throttle_notifications_for_minutes');

        if ($throttleMinutes === 0) {
            return true;
        }

        $cacheKey = config('health.notifications.throttle_notifications_key', 'health:latestNotificationSentAt:')
            .$channel.':'.$this->fingerprint();

        foreach ((array) config('health.notifications.throttle_cache_stores', ['file']) as $store) {
            try {
                $cache = Cache::store($store);

                if ($cache->has($cacheKey)) {
                    return false;
                }

                $cache->put($cacheKey, now()->timestamp, now()->addMinutes($throttleMinutes));

                return true;
            } catch (Throwable $e) {
                Log::warning('Health alert throttle store unavailable, trying the next one', [
                    'store' => $store,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        Log::warning('No health alert throttle store available, sending anyway');

        return true;
    }

    /** Identifies which checks are failing, and how, so a new problem is not throttled. */
    public function fingerprint(): string
    {
        return md5(collect($this->results)
            ->reject(fn (Result $result) => in_array($result->status->value, [Status::ok()->value, Status::skipped()->value], true))
            ->map(fn (Result $result) => $result->check->getName().'='.$result->status->value)
            ->sort()
            ->implode('|'));
    }
}
