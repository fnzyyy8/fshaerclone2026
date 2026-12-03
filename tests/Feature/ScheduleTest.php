<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

class ScheduleTest extends TestCase
{
    /**
     * Laravel 11+ ignores app/Console/Kernel.php, so these schedules silently stopped
     * running once the app moved to bootstrap/app.php. Guard that they stay registered.
     */
    public function test_all_maintenance_tasks_are_scheduled(): void
    {
        $events = collect($this->app->make(Schedule::class)->events())
            ->mapWithKeys(fn ($event) => [($event->command ?? $event->description) => $event->expression]);

        $expected = [
            'sanctum:prune-expired --hours=24' => '0 0 * * *',
            'cleanup-audit-logs'               => '0 3 * * *',
            'cleanup-notifications'            => '30 3 * * *',
            'google-drive:keep-alive'          => '0 */6 * * *',
            'google-drive:refresh-token'       => '0 1 * * *',
            'sheets:auto-sync'                 => '* * * * *',
            'broadcasts:prune'                 => '0 * * * *',
            // Monitoring (spatie/laravel-health, spatie/laravel-schedule-monitor)
            'health:check'                     => '* * * * *',
            'health:schedule-check-heartbeat'  => '* * * * *',
            'model:prune'                      => '30 2 * * *',
        ];

        foreach ($expected as $task => $expression) {
            $match = $events->first(fn ($expr, $key) => str_contains($key, $task));

            $this->assertNotNull($match, "Task [{$task}] is not scheduled.");
            $this->assertSame($expression, $match, "Task [{$task}] has the wrong frequency.");
        }

        $this->assertCount(count($expected), $events, 'Unexpected or duplicate scheduled tasks.');
    }
}
