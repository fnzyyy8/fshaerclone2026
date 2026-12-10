<?php

namespace App\Jobs;

use App\Models\Broadcast;
use App\Repositories\BroadcastRepository;
use App\Repositories\PushTokenRepository;
use App\Services\ExpoPushService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;

/**
 * Push notification for a new broadcast to the phones of the users it is addressed to,
 * so field users see it even when the app is closed. Tapping it opens the app,
 * which loads the popup from GET /api/v1/broadcasts.
 */
class SendBroadcastPush implements ShouldQueue
{
    use Queueable;

    /** Android notification channel created by the mobile app (src/lib/push-notifications.ts). */
    public const CHANNEL_ID = 'broadcasts';

    /** Not retried: a retry could notify the phones of an already-sent batch twice. ExpoPushService retries each request. */
    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public readonly int $broadcastId) {}

    public function handle(BroadcastRepository $broadcasts, PushTokenRepository $tokens, ExpoPushService $expo): void
    {
        $broadcast = Broadcast::query()->active()->find($this->broadcastId);

        if (! $broadcast) {
            return; // deleted or expired before the queue got to it
        }

        $targets = $tokens->tokensFor($broadcasts->targetUsers($broadcast));

        if ($targets->isEmpty()) {
            return;
        }

        $invalid = $expo->send($targets, $this->message($broadcast));
        $tokens->deleteTokens($invalid);
    }

    /** @return array<string, mixed> */
    private function message(Broadcast $broadcast): array
    {
        return [
            'title' => $broadcast->title ?: 'Pengumuman baru',
            'body' => $broadcast->message
                ? Str::limit(Str::squish($broadcast->message), 180)
                : 'Ketuk untuk melihat pengumuman.',
            'data' => ['type' => 'broadcast', 'broadcast_id' => $broadcast->id],
            'sound' => 'default',
            'priority' => 'high',
            'channelId' => self::CHANNEL_ID,
            // Stop delivering once the broadcast has ended (phone offline until then).
            'expiration' => $broadcast->expires_at->getTimestamp(),
        ];
    }
}
