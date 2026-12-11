<?php

namespace Tests\Feature;

use App\Console\Commands\RunHealthChecksCommand;
use App\Models\MonitoredScheduledTask;
use App\Notifications\HealthCheckFailedNotification;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Spatie\Health\Checks\Checks\DatabaseCheck;
use Spatie\Health\Checks\Checks\UsedDiskSpaceCheck;
use Spatie\Health\Checks\Result;
use Spatie\Health\Commands\RunHealthChecksCommand as SpatieRunHealthChecksCommand;
use Spatie\Health\Notifications\Notifiable;
use Tests\TestCase;

/**
 * Production on 2026-12-04: MySQL was unreachable for ~35 minutes and no
 * Telegram alert went out, because the monitoring itself needed MySQL (pause
 * flag, throttle cache, result store, schedule monitor). These tests cut the
 * database connection the same way (the socket file is gone) and check the
 * alert is still attempted.
 */
class DatabaseOutageAlertTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.monitoring_telegram.bot_token' => 'test-token',
            'services.monitoring_telegram.chat_id' => '-100123',
            'health.notifications.enabled' => true,
            'health.notifications.throttle_cache_stores' => ['array'],
        ]);

        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
    }

    /** Production setup: default cache in MySQL, and MySQL's socket missing. */
    private function cutTheDatabase(): void
    {
        // Windows has no unix sockets: PDO falls back to TCP localhost:3306 and
        // each refused connect waits ~4s, so these tests take minutes. CI (Linux) runs them.
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('Needs a missing MySQL unix socket to fail fast; runs on Linux (CI).');
        }

        config([
            'cache.default' => 'database',
            'database.connections.mysql.unix_socket' => '/nonexistent/mysqld/mysqld.sock',
        ]);
        DB::purge('mysql');
        Cache::forgetDriver('database');
    }

    private function scheduledEvent(string $command): Event
    {
        return collect($this->app->make(Schedule::class)->events())
            ->first(fn (Event $event) => str_contains((string) $event->command, $command));
    }

    public function test_health_check_sends_a_telegram_alert_when_the_database_is_unreachable(): void
    {
        $this->cutTheDatabase();

        $this->artisan('health:check')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.telegram.org/bottest-token/sendMessage'
            && $request['chat_id'] === '-100123'
            && str_contains($request['text'], '🔴 <b>Database</b>: Could not connect to the database'));
    }

    public function test_the_outage_alert_is_sent_once_per_throttle_window(): void
    {
        $this->cutTheDatabase();

        $this->artisan('health:check')->assertSuccessful();
        $this->artisan('health:check')->assertSuccessful();

        Http::assertSentCount(1);
    }

    public function test_a_new_failure_is_not_held_back_by_an_earlier_alert(): void
    {
        $disk = Result::make()->warning('The disk is almost full (85% used).')->check(UsedDiskSpaceCheck::new());
        $db = Result::make()->failed('Could not connect to the database')->check(DatabaseCheck::new());

        $diskOnly = new HealthCheckFailedNotification([$disk]);
        $diskAndDb = new HealthCheckFailedNotification([$disk, $db]);

        $this->assertTrue($diskOnly->shouldSend(new Notifiable, 'telegram'));
        $this->assertFalse($diskOnly->shouldSend(new Notifiable, 'telegram'));
        $this->assertTrue($diskAndDb->shouldSend(new Notifiable, 'telegram'));
    }

    public function test_the_fallback_store_throttles_while_the_database_is_down(): void
    {
        config(['health.notifications.throttle_cache_stores' => ['database', 'array']]);
        $this->cutTheDatabase();

        $outage = new HealthCheckFailedNotification([
            Result::make()->failed('Could not connect to the database')->check(DatabaseCheck::new()),
        ]);

        $this->assertTrue($outage->shouldSend(new Notifiable, 'telegram'));
        $this->assertFalse($outage->shouldSend(new Notifiable, 'telegram'));
    }

    public function test_the_alert_is_sent_even_if_the_throttle_store_fails(): void
    {
        config(['health.notifications.throttle_cache_stores' => ['database']]);
        $this->cutTheDatabase();

        $notification = new HealthCheckFailedNotification([
            Result::make()->failed('Could not connect to the database')->check(DatabaseCheck::new()),
        ]);

        $this->assertTrue($notification->shouldSend(new Notifiable, 'telegram'));
    }

    public function test_the_scheduler_keeps_running_tasks_when_the_schedule_monitor_cannot_reach_the_database(): void
    {
        $event = $this->scheduledEvent('broadcasts:prune');
        $this->cutTheDatabase();

        $this->assertNull(MonitoredScheduledTask::findForTask($event));

        // Laravel dispatches these outside its per-task try/catch; a throw here
        // used to stop the whole schedule:run before health:check ran.
        event(new ScheduledTaskStarting($event));
        event(new ScheduledTaskFailed($event, new RuntimeException('boom')));

        $this->assertSame(MonitoredScheduledTask::class, config('schedule-monitor.models.monitored_scheduled_task'));
    }

    public function test_the_scheduler_keeps_its_flags_and_locks_out_of_the_database(): void
    {
        $this->scheduledEvent('health:check');
        $schedule = $this->app->make(Schedule::class);

        $this->assertFalse(Schedule::$pausable);
        $this->assertFalse(Schedule::$interruptible);
        // withoutOverlapping() locks are checked outside the per-task try/catch.
        $this->assertSame('file', (fn () => $this->eventMutex->store)->call($schedule));
        $this->assertSame('file', (fn () => $this->schedulingMutex->store)->call($schedule));
    }

    public function test_health_check_resolves_to_the_outage_safe_command(): void
    {
        $this->assertInstanceOf(RunHealthChecksCommand::class, $this->app->make(SpatieRunHealthChecksCommand::class));
    }
}
