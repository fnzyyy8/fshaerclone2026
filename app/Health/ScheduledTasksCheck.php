<?php

namespace App\Health;

use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;
use Spatie\ScheduleMonitor\Support\ScheduledTasks\ScheduledTasks;
use Spatie\ScheduleMonitor\Support\ScheduledTasks\Tasks\Task;

/**
 * Surfaces spatie/laravel-schedule-monitor data on the /health dashboard:
 * fails when a monitored scheduled task's last run failed or when it has
 * not finished within its expected window (+ grace time).
 */
class ScheduledTasksCheck extends Check
{
    public function run(): Result
    {
        $tasks = ScheduledTasks::createForSchedule()->monitoredTasks();

        $failed = $tasks->filter(fn (Task $task) => $task->lastRunFailed())
            ->map(fn (Task $task) => $task->name())->values();

        $late = $tasks->filter(fn (Task $task) => ! $task->lastRunFailed() && $task->lastRunFinishedTooLate())
            ->map(fn (Task $task) => $task->name())->values();

        $result = Result::make()->meta([
            'monitored' => $tasks->count(),
            'failed' => $failed->all(),
            'late' => $late->all(),
        ]);

        if ($tasks->isEmpty()) {
            return $result->warning('Belum ada jadwal yang dipantau. Jalankan `php artisan schedule-monitor:sync`.');
        }

        $problems = array_filter([
            $failed->isNotEmpty() ? 'Gagal: '.$failed->implode(', ') : null,
            $late->isNotEmpty() ? 'Terlambat/tidak jalan: '.$late->implode(', ') : null,
        ]);

        if ($problems) {
            return $result
                ->shortSummary(($failed->count() + $late->count()).' bermasalah')
                ->failed(implode('. ', $problems));
        }

        return $result->shortSummary($tasks->count().' jadwal OK')->ok();
    }
}
