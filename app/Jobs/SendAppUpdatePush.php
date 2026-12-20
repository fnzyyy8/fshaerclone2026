<?php

namespace App\Jobs;

use App\Models\User;
use App\Repositories\PushTokenRepository;
use App\Services\ExpoPushService;
use App\Services\MobileAppVersionService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Push notification to every active user's phone when a newer APK is ready to download.
 * Tapping it opens the app, which shows the update dialog (GET /api/v1/app-version).
 */
class SendAppUpdatePush implements ShouldQueue
{
    use Queueable;

    /** Not retried: a retry could notify the same phones twice. ExpoPushService retries each request. */
    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public readonly string $version) {}

    public function handle(PushTokenRepository $tokens, ExpoPushService $expo): void
    {
        $targets = $tokens->tokensFor(User::query()->where('is_active', true));

        if ($targets->isEmpty()) {
            return;
        }

        $tokens->deleteTokens($expo->send($targets, $this->message()));
    }

    /** @return array<string, mixed> */
    private function message(): array
    {
        return [
            'title' => 'Versi baru JarsByJargas',
            'body' => "Versi {$this->version} tersedia. Buka aplikasi untuk mengunduh.",
            'data' => ['type' => 'app_update', 'version' => $this->version],
            'sound' => 'default',
            'priority' => 'high',
            // The only channel the installed apps have; an unknown channel shows nothing.
            'channelId' => SendBroadcastPush::CHANNEL_ID,
            // A phone that stays offline longer does not get it anymore.
            'expiration' => now()->addDays(MobileAppVersionService::REMINDER_DAYS)->getTimestamp(),
        ];
    }
}
