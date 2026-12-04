<?php

namespace Tests\Feature;

use App\Notifications\HealthCheckFailedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Spatie\Health\Checks\Checks\OptimizedAppCheck;
use Spatie\Health\Checks\Result;
use Spatie\Health\Notifications\Notifiable;
use Tests\TestCase;

/**
 * The alert throttle used to live in the scheduler container's file cache, so
 * every container recreate (each deploy) reset it and the same alert went out
 * again. It now lives in the database first and falls back to the file store
 * while MySQL is down (see DatabaseOutageAlertTest).
 */
class HealthAlertThrottleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'health.notifications.enabled' => true,
            'health.notifications.throttle_notifications_for_minutes' => 60,
            // array stands in for the container's file store: it is lost on recreate.
            'health.notifications.throttle_cache_stores' => ['database', 'array'],
        ]);
    }

    private function alert(): HealthCheckFailedNotification
    {
        return new HealthCheckFailedNotification([
            Result::make()->failed('Configs are not cached.')->check(OptimizedAppCheck::new()),
        ]);
    }

    public function test_production_defaults_to_the_database_then_the_file_store(): void
    {
        $config = require config_path('health.php');

        $this->assertSame(['database', 'file'], $config['notifications']['throttle_cache_stores']);
    }

    public function test_the_throttle_survives_a_container_recreate(): void
    {
        $this->assertTrue($this->alert()->shouldSend(new Notifiable, 'telegram'));
        $this->assertTrue(Cache::store('database')->has(
            config('health.notifications.throttle_notifications_key').'telegram:'.$this->alert()->fingerprint()
        ), 'The throttle timestamp should be kept in the database.');

        // A recreated container starts with an empty local cache.
        Cache::store('array')->flush();

        $this->assertFalse($this->alert()->shouldSend(new Notifiable, 'telegram'));
    }
}
