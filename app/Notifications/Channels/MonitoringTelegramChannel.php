<?php

namespace App\Notifications\Channels;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Spatie\Health\Checks\Result;
use Spatie\Health\Enums\Status;
use Spatie\Health\Notifications\CheckFailedNotification;

/**
 * Sends spatie/laravel-health failure notifications to the developer
 * Telegram chat (config/services.php "monitoring_telegram").
 */
class MonitoringTelegramChannel
{
    public function send(mixed $notifiable, Notification $notification): void
    {
        if (! $notification instanceof CheckFailedNotification) {
            return;
        }

        $token = config('services.monitoring_telegram.bot_token');
        $chatId = config('services.monitoring_telegram.chat_id');

        if (! $token || ! $chatId) {
            Log::warning('Health alert not sent: MONITORING_TELEGRAM_CHAT_ID / bot token not configured.');

            return;
        }

        $response = Http::timeout((int) config('services.monitoring_telegram.timeout', 10))
            ->asForm()
            ->post(rtrim((string) config('services.monitoring_telegram.api_url'), '/').$token.'/sendMessage', [
                'chat_id' => $chatId,
                'text' => self::message($notification->results),
                'parse_mode' => 'HTML',
                'disable_web_page_preview' => true,
            ]);

        if (! $response->ok()) {
            // Body may echo the request; never log the token-bearing URL.
            Log::warning('Health alert Telegram request failed', ['status' => $response->status()]);
        }
    }

    /** @param array<int, Result> $results */
    public static function message(array $results): string
    {
        $icons = [
            Status::warning()->value => '🟡',
            Status::failed()->value => '🔴',
            Status::crashed()->value => '💥',
        ];

        $lines = collect($results)
            ->reject(fn (Result $result) => in_array($result->status->value, [Status::ok()->value, Status::skipped()->value], true))
            ->map(fn (Result $result) => sprintf(
                '%s <b>%s</b>: %s',
                $icons[$result->status->value] ?? '⚠️',
                e($result->check->getLabel()),
                e($result->getNotificationMessage() ?: $result->shortSummary),
            ));

        return implode("\n", [
            '🚨 <b>'.e(config('app.name')).'</b> — health check bermasalah',
            e(config('app.url')).' · '.now()->timezone('Asia/Jakarta')->format('d M Y H:i').' WIB',
            '',
            ...$lines,
            '',
            'Detail: '.e(rtrim((string) config('app.url'), '/').'/health'),
        ]);
    }
}
