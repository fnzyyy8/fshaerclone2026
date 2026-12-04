<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Schedule as ScheduleFacade;
use Tests\TestCase;

class ScheduleTest extends TestCase
{
    private const ALWAYS = [
        'sanctum:prune-expired --hours=24' => '0 0 * * *',
        'cleanup-audit-logs' => '0 3 * * *',
        'cleanup-notifications' => '30 3 * * *',
        'sheets:auto-sync' => '* * * * *',
        'broadcasts:prune' => '0 * * * *',
        // Monitoring (spatie/laravel-health, spatie/laravel-schedule-monitor)
        'health:check' => '* * * * *',
        'health:schedule-check-heartbeat' => '* * * * *',
        'model:prune' => '30 2 * * *',
    ];

    private const GOOGLE_DRIVE = [
        'google-drive:keep-alive' => '0 */6 * * *',
        'google-drive:refresh-token' => '0 1 * * *',
    ];

    /**
     * Laravel 11+ ignores app/Console/Kernel.php, so these schedules silently stopped
     * running once the app moved to bootstrap/app.php. Guard that they stay registered.
     */
    public function test_all_maintenance_tasks_are_scheduled(): void
    {
        $this->assertScheduleIs(
            $this->scheduleWith(['services.google_drive.folder_id' => 'test-folder-id']),
            self::ALWAYS + self::GOOGLE_DRIVE,
        );
    }

    /** Without a Drive folder both Drive commands fail on every run. */
    public function test_google_drive_tasks_are_not_scheduled_without_a_folder(): void
    {
        $this->assertScheduleIs(
            $this->scheduleWith(['services.google_drive.folder_id' => null]),
            self::ALWAYS,
        );
    }

    public function test_google_drive_tasks_are_not_scheduled_when_disabled(): void
    {
        $this->assertScheduleIs(
            $this->scheduleWith([
                'services.google_drive.enabled' => false,
                'services.google_drive.folder_id' => 'test-folder-id',
            ]),
            self::ALWAYS,
        );
    }

    /** Build the schedule from routes/console.php again under the given config. */
    private function scheduleWith(array $config): Schedule
    {
        config($config);

        $schedule = new Schedule;
        $this->app->instance(Schedule::class, $schedule);
        ScheduleFacade::clearResolvedInstance(Schedule::class);
        require base_path('routes/console.php');

        return $schedule;
    }

    private function assertScheduleIs(Schedule $schedule, array $expected): void
    {
        $events = collect($schedule->events())
            ->mapWithKeys(fn ($event) => [($event->command ?? $event->description) => $event->expression]);

        foreach ($expected as $task => $expression) {
            $match = $events->first(fn ($expr, $key) => str_contains($key, $task));

            $this->assertNotNull($match, "Task [{$task}] is not scheduled.");
            $this->assertSame($expression, $match, "Task [{$task}] has the wrong frequency.");
        }

        $this->assertCount(count($expected), $events, 'Unexpected or duplicate scheduled tasks.');
    }
}
