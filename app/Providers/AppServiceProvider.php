<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Gate;
use Opcodes\LogViewer\Facades\LogViewer;
use Spatie\Health\Facades\Health;
use Spatie\Health\Checks\Checks;
use App\Health\ScheduledTasksCheck;
use App\Models\User;
use App\Services\TelegramService;
use App\Services\OpenAIService;
use App\Services\GoogleDriveService;
use App\Services\GoogleSheetsService;
use App\Services\PhotoApprovalService;
use App\Services\NotificationService;
use App\Services\FileUploadService;
use App\Services\FolderOrganizationService;
use App\Models\GasInData;
use App\Models\JalurLoweringData;
use App\Observers\JalurLoweringDataObserver;


class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Register AERGAS services as singletons
        $this->app->singleton(TelegramService::class, function ($app) {
            return new TelegramService();
        });

        $this->app->singleton(OpenAIService::class, function ($app) {
            return new OpenAIService();
        });

        $this->app->singleton(GoogleDriveService::class, function ($app) {
            return new GoogleDriveService();
        });

        $this->app->singleton(GoogleSheetsService::class, function ($app) {
            return new GoogleSheetsService();
        });

        $this->app->singleton(NotificationService::class, function ($app) {
            return new NotificationService();
        });

        $this->app->singleton(FileUploadService::class, function ($app) {
            // Berikan GoogleDriveService yang sudah terdaftar ke dalam FileUploadService
            return new FileUploadService(
                $app->make(GoogleDriveService::class)
            );
        });

        $this->app->singleton(PhotoApprovalService::class, function ($app) {
            return new PhotoApprovalService(
                $app->make(TelegramService::class),
                $app->make(OpenAIService::class),
                $app->make(NotificationService::class)
            );
        });

        $this->app->singleton(FolderOrganizationService::class, function ($app) {
            return new FolderOrganizationService(
                $app->make(GoogleDriveService::class)
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Monitoring dashboards (/pulse, /log-viewer, /health) are for super admins only
        Gate::define('viewMonitoring', fn (User $user) => $user->isSuperAdmin());
        Gate::define('viewPulse', fn (User $user) => $user->isSuperAdmin());
        LogViewer::auth(fn ($request) => (bool) $request->user()?->isSuperAdmin());

        $this->registerHealthChecks();

        // Register Model Observers
        JalurLoweringData::observe(JalurLoweringDataObserver::class);
        \App\Models\JalurJointData::observe(\App\Observers\JalurJointDataObserver::class);
        \App\Models\JalurLineNumber::observe(\App\Observers\JalurLineNumberObserver::class);
        \App\Models\PhotoApproval::observe(\App\Observers\PhotoApprovalObserver::class);

        // Route model binding for Gas In Data
        Route::model('gasIn', GasInData::class);

        // Custom validation rules for AERGAS
        Validator::extend('reff_id_format', function ($attribute, $value, $parameters, $validator) {
            return preg_match('/^[A-Z]{3}[0-9]{3,}$/', $value);
        });

        Validator::extend('indonesian_phone', function ($attribute, $value, $parameters, $validator) {
            return preg_match('/^(\+62|62|0)[0-9]{8,13}$/', $value);
        });

        Validator::extend('safe_filename', function ($attribute, $value, $parameters, $validator) {
            return !preg_match('/[<>:"/\\|?*]/', $value);
        });

        // Custom validation messages
        Validator::replacer('reff_id_format', function ($message, $attribute, $rule, $parameters) {
            return 'The ' . $attribute . ' must be in format: AER001, CLP001, etc.';
        });

        Validator::replacer('indonesian_phone', function ($message, $attribute, $rule, $parameters) {
            return 'The ' . $attribute . ' must be a valid Indonesian phone number.';
        });

        Validator::replacer('safe_filename', function ($message, $attribute, $rule, $parameters) {
            return 'The ' . $attribute . ' contains invalid characters.';
        });
    }

    /**
     * Checks shown on /health and run every minute by the scheduler
     * (health:check in routes/console.php).
     */
    private function registerHealthChecks(): void
    {
        $checks = [
            Checks\DatabaseCheck::new(),
            Checks\CacheCheck::new(),
            Checks\UsedDiskSpaceCheck::new()
                ->warnWhenUsedSpaceIsAbovePercentage(80)
                ->failWhenUsedSpaceIsAbovePercentage(90),
            // Heartbeat lives in the database cache so every container (app,
            // scheduler) sees the same value; the file cache is per-container.
            Checks\ScheduleCheck::new()
                ->useCacheStore('database')
                ->heartbeatMaxAgeInMinutes(2),
            ScheduledTasksCheck::new()->name('ScheduledTasks')->label('Scheduled tasks'),
        ];

        if ($this->app->environment('production')) {
            $checks[] = Checks\DebugModeCheck::new();
            $checks[] = Checks\EnvironmentCheck::new();
            $checks[] = Checks\OptimizedAppCheck::new();
        }

        Health::checks($checks);
    }
}
