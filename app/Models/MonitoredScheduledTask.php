<?php

namespace App\Models;

use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskSkipped;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Facades\Log;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask as BaseMonitoredScheduledTask;
use Throwable;

/**
 * spatie/laravel-schedule-monitor's task model, made best effort.
 *
 * The package looks the task up in MySQL from a ScheduledTaskStarting
 * listener, which Laravel dispatches outside its per-task try/catch. With
 * MySQL down that query threw and stopped the whole `schedule:run`, so
 * `health:check` (the thing that would have reported the outage) never ran.
 * Monitoring the schedule must never stop the schedule: lookups and log
 * writes that fail are logged and skipped.
 */
class MonitoredScheduledTask extends BaseMonitoredScheduledTask
{
    protected $table = 'monitored_scheduled_tasks';

    public static function findForTask(Event $event): ?BaseMonitoredScheduledTask
    {
        try {
            return parent::findForTask($event);
        } catch (Throwable $e) {
            Log::warning('Schedule monitor unavailable, task runs unmonitored', [
                'task' => $event->getSummaryForDisplay(),
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    public function markAsStarting(ScheduledTaskStarting $event): self
    {
        return $this->bestEffort(fn () => parent::markAsStarting($event));
    }

    public function markAsFinished(ScheduledTaskFinished $event): self
    {
        return $this->bestEffort(fn () => parent::markAsFinished($event));
    }

    /** @param ScheduledTaskFailed $event */
    public function markAsFailed($event): self
    {
        return $this->bestEffort(fn () => parent::markAsFailed($event));
    }

    public function markAsSkipped(ScheduledTaskSkipped $event): self
    {
        return $this->bestEffort(fn () => parent::markAsSkipped($event));
    }

    private function bestEffort(callable $callback): self
    {
        try {
            $callback();
        } catch (Throwable $e) {
            Log::warning('Schedule monitor could not log a task event', [
                'task' => $this->name,
                'error' => $e->getMessage(),
            ]);
        }

        return $this;
    }
}
