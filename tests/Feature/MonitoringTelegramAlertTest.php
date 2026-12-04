<?php

namespace Tests\Feature;

use App\Notifications\Channels\MonitoringTelegramChannel;
use App\Notifications\HealthCheckFailedNotification;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Spatie\Health\Checks\Checks\DatabaseCheck;
use Spatie\Health\Checks\Checks\UsedDiskSpaceCheck;
use Spatie\Health\Checks\Result;
use Spatie\Health\Enums\Status;
use Spatie\Health\Notifications\CheckFailedNotification;
use Spatie\Health\Notifications\Notifiable;
use Tests\TestCase;

class MonitoringTelegramAlertTest extends TestCase
{
    private function failedNotification(): CheckFailedNotification
    {
        $db = Result::make()->failed('Could not connect to the database');
        $db->check(DatabaseCheck::new());

        $disk = Result::make()->warning('The disk is almost full (85% used).');
        $disk->check(UsedDiskSpaceCheck::new());

        $ok = Result::make()->ok();
        $ok->check(DatabaseCheck::new()->name('Other'));

        return new CheckFailedNotification([$db, $disk, $ok]);
    }

    public function test_failed_checks_are_sent_to_the_monitoring_chat(): void
    {
        Http::fake();
        config([
            'services.monitoring_telegram.bot_token' => 'test-token',
            'services.monitoring_telegram.chat_id' => '-100123',
        ]);

        (new MonitoringTelegramChannel)->send(new Notifiable, $this->failedNotification());

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://api.telegram.org/bottest-token/sendMessage'
                && $request['chat_id'] === '-100123'
                && $request['parse_mode'] === 'HTML'
                && str_contains($request['text'], '🔴 <b>Database</b>: Could not connect to the database')
                && str_contains($request['text'], '🟡 <b>Used Disk Space</b>: The disk is almost full (85% used).')
                && ! str_contains($request['text'], 'Other');
        });
    }

    public function test_nothing_is_sent_without_a_chat_id(): void
    {
        Http::fake();
        config(['services.monitoring_telegram.chat_id' => null]);

        (new MonitoringTelegramChannel)->send(new Notifiable, $this->failedNotification());

        Http::assertNothingSent();
    }

    public function test_health_notifications_use_the_telegram_channel(): void
    {
        $this->assertSame(
            [MonitoringTelegramChannel::class],
            config('health.notifications.notifications.'.HealthCheckFailedNotification::class),
        );
        $this->assertTrue(is_subclass_of(HealthCheckFailedNotification::class, CheckFailedNotification::class));
        $this->assertSame(Status::failed()->value, Result::make()->failed()->status->value);
    }
}
