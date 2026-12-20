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
        'broadcasts:prune' => '0 * * * *',
        'projects:measure-storage' => '30 1 * * *',
        'mobile-app:sync' => '*/10 * * * *',
        // Monitoring (spatie/laravel-health, spatie/laravel-schedule-monitor)
        'health:check' => '* * * * *',
        'health:schedule-check-heartbeat' => '* * * * *',
        'model:prune' => '30 2 * * *',
    ];

    /**
     * Laravel 11+ ignores app/Console/Kernel.php, so these schedules silently stopped
     * running once the app moved to bootstrap/app.php. Guard that they stay registered.
     */
    public function test_all_maintenance_tasks_are_scheduled(): void
    {
        $this->assertScheduleIs($this->freshSchedule(), self::ALWAYS);
    }

    /** Build the schedule from routes/console.php again. */
    private function freshSchedule(): Schedule
    {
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
