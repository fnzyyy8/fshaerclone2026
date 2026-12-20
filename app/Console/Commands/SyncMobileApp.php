<?php

namespace App\Console\Commands;

use App\Services\MobileAppVersionService;
use Illuminate\Console\Command;

class SyncMobileApp extends Command
{
    protected $signature = 'mobile-app:sync';

    protected $description = 'Download the newest mobile APK from Github Releases';

    public function handle(MobileAppVersionService $version): int
    {
        if (! config('services.mobile_app.repo')) {
            $this->info('MOBILE_APP_REPO kosong, sinkronisasi dilewati.');

            return self::SUCCESS;
        }

        $latest = $version->sync();
        $this->info($latest ? "Versi terbaru: {$latest['version']}" : 'Belum ada APK di Github Releases');

        return self::SUCCESS;
    }
}
