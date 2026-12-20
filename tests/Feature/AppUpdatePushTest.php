<?php

namespace Tests\Feature;

use App\Jobs\SendAppUpdatePush;
use App\Jobs\SendBroadcastPush;
use App\Models\PushToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** A newer APK sends an Expo push notification to the phones of every active user. */
class AppUpdatePushTest extends TestCase
{
    use RefreshDatabase;

    private const EXPO_URL = 'https://exp.host/--/api/v2/push/send';

    private function phone(string $token, bool $active = true): void
    {
        $user = User::factory()->create(['is_active' => $active]);
        PushToken::create(['user_id' => $user->id, 'token' => $token, 'platform' => 'android']);
    }

    public function test_push_goes_to_active_users_only(): void
    {
        $this->freezeSecond();
        Http::preventStrayRequests();
        Http::fake([self::EXPO_URL => Http::response(['data' => [['status' => 'ok', 'id' => 'a']]])]);
        $this->phone('ExponentPushToken[on]');
        $this->phone('ExponentPushToken[off]', active: false);

        SendAppUpdatePush::dispatchSync('1.5.0');

        Http::assertSentCount(1);
        $messages = Http::recorded()->first()[0]->data();
        $this->assertSame(['ExponentPushToken[on]'], collect($messages)->pluck('to')->flatten()->all());
        $this->assertStringContainsString('1.5.0', $messages[0]['body']);
        $this->assertSame(SendBroadcastPush::CHANNEL_ID, $messages[0]['channelId']);
        $this->assertSame(now()->addDay()->getTimestamp(), $messages[0]['expiration']);
        $this->assertSame(['type' => 'app_update', 'version' => '1.5.0'], $messages[0]['data']);
    }

    public function test_no_request_is_made_when_nobody_has_a_token(): void
    {
        Http::fake();

        SendAppUpdatePush::dispatchSync('1.5.0');

        Http::assertNothingSent();
    }
}
