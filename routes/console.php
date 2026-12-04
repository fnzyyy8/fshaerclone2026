<?php

use App\Models\AuditLog;
use App\Models\Notification;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;
use Spatie\Health\Commands\RunHealthChecksCommand;
use Spatie\Health\Commands\ScheduleCheckHeartbeatCommand;
use Spatie\Health\Models\HealthCheckResultHistoryItem;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduled tasks
|--------------------------------------------------------------------------
| Laravel 11+ (bootstrap/app.php) no longer reads app/Console/Kernel.php,
| so every schedule must be registered here.
*/

// schedule:run reads its pause/interrupt flags and withoutOverlapping() locks
// from the default cache store, which is MySQL in production, and outside its
// per-task try/catch: with MySQL down every run crashed before health:check
// could report it. schedule:pause/interrupt are not used here, and only the
// scheduler container runs schedules, so its own file cache holds the locks.
Schedule::withoutInterruptionPolling();
Schedule::useCache('file');

// Essential cleanup tasks
Schedule::command('sanctum:prune-expired --hours=24')->daily();

// Cleanup old audit logs (keep 90 days)
Schedule::call(function () {
    AuditLog::where('created_at', '<', now()->subDays(90))->delete();
})->name('cleanup-audit-logs')->monitorName('cleanup-audit-logs')->daily()->at('03:00');

// Cleanup old notifications (keep 30 days)
Schedule::call(function () {
    Notification::where('created_at', '<', now()->subDays(30))->delete();
})->name('cleanup-notifications')->monitorName('cleanup-notifications')->daily()->at('03:30');

// Google Drive token upkeep, only where Drive is set up: without a folder id
// both commands fail on every run and keep the health check red.
if (config('services.google_drive.enabled') && filled(config('services.google_drive.folder_id'))) {
    // Refresh Google Drive token every 6 hours
    Schedule::command('google-drive:keep-alive')
        ->everySixHours()
        ->withoutOverlapping()
        ->onFailure(function () {
            Log::emergency('Google Drive token refresh failed in scheduler');
        });

    // Daily backup token refresh
    Schedule::command('google-drive:refresh-token')
        ->daily()
        ->at('01:00')
        ->withoutOverlapping();
}

// Delete finished broadcasts (expired or seen by everyone) and their image files
Schedule::command('broadcasts:prune')->hourly()->withoutOverlapping();

// Google Sheets auto sync
Schedule::command('sheets:auto-sync')->everyMinute()->withoutOverlapping();

/*
| Monitoring (spatie/laravel-health + spatie/laravel-schedule-monitor).
| The two health tasks run every minute and are not tracked by the schedule
| monitor themselves (ScheduleCheck already alerts when they stop).
*/
Schedule::command(RunHealthChecksCommand::class)->everyMinute()->doNotMonitor();
Schedule::command(ScheduleCheckHeartbeatCommand::class)->everyMinute()->doNotMonitor();

// Trim health history (7 days) and schedule-monitor logs (7 days)
Schedule::command('model:prune', [
    '--model' => [HealthCheckResultHistoryItem::class, MonitoredScheduledTaskLogItem::class],
])->daily()->at('02:30');
