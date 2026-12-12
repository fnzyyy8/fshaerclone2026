<?php

namespace Tests\Feature\Api;

use App\Jobs\SendBroadcastPush;
use App\Models\Broadcast;
use App\Models\Project;
use App\Models\PushToken;
use App\Models\User;
use App\Repositories\BroadcastRepository;
use App\Repositories\PushTokenRepository;
use App\Services\BroadcastService;
use App\Services\ExpoPushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** A new broadcast sends an Expo push notification to the phones of the users it is addressed to. */
class BroadcastPushTest extends TestCase
{
    use RefreshDatabase;

    private const EXPO_URL = 'https://exp.host/--/api/v2/push/send';

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(Broadcast::IMAGE_DISK);
        Http::preventStrayRequests();
        $this->superAdmin = $this->userWithToken('super_admin', 'admin', null);
    }

    private function userWithToken(string $role, string $username, ?string $token, bool $active = true): User
    {
        $user = User::factory()->create(['username' => $username, 'is_active' => $active]);
        $user->assignRole($role);

        if ($token) {
            PushToken::create(['user_id' => $user->id, 'token' => $token, 'platform' => 'android']);
        }

        return $user;
    }

    private function createBroadcast(array $data = []): Broadcast
    {
        return app(BroadcastService::class)->create(array_merge([
            'title' => 'Info lapangan',
            'message' => 'Besok apel jam 7 pagi',
            'display_mode' => Broadcast::MODE_ONCE,
            'audience' => Broadcast::AUDIENCE_ALL,
            'duration' => '1d',
            'send_push' => true,
        ], $data), null, $this->superAdmin);
    }

    /** @return array<int, string> tokens of every message sent to Expo */
    private function sentTokens(): array
    {
        return Http::recorded()
            ->flatMap(fn (array $pair) => collect($pair[0]->data())->pluck('to'))
            ->sort()->values()->all();
    }

    public function test_creating_a_broadcast_queues_the_push(): void
    {
        Queue::fake();

        $broadcast = $this->createBroadcast();

        Queue::assertPushed(SendBroadcastPush::class, fn (SendBroadcastPush $job) => $job->broadcastId === $broadcast->id);
    }

    public function test_a_broadcast_without_the_push_option_only_shows_as_a_popup(): void
    {
        Queue::fake();

        $this->createBroadcast(['send_push' => false]);
        $this->createBroadcast(['send_push' => null]);

        Queue::assertNotPushed(SendBroadcastPush::class);
        $this->assertSame(2, Broadcast::count());
    }

    public function test_push_goes_to_every_active_user_for_an_all_audience_broadcast(): void
    {
        Http::fake([self::EXPO_URL => Http::response(['data' => [['status' => 'ok', 'id' => 'a'], ['status' => 'ok', 'id' => 'b']]])]);
        $this->userWithToken('sk', 'sk_user', 'ExponentPushToken[sk]');
        $this->userWithToken('sr', 'sr_user', 'ExponentPushToken[sr]');
        $this->userWithToken('sr', 'sr_off', 'ExponentPushToken[off]', active: false);

        $broadcast = $this->createBroadcast();

        $this->assertSame(['ExponentPushToken[sk]', 'ExponentPushToken[sr]'], $this->sentTokens());
        Http::assertSent(function (Request $request) use ($broadcast) {
            $message = $request->data()[0];

            return $request->url() === self::EXPO_URL
                && $message['title'] === 'Info lapangan'
                && $message['body'] === 'Besok apel jam 7 pagi'
                && $message['channelId'] === SendBroadcastPush::CHANNEL_ID
                && $message['data'] === ['type' => 'broadcast', 'broadcast_id' => $broadcast->id];
        });
    }

    public function test_push_goes_only_to_picked_recipients_for_a_selected_broadcast(): void
    {
        Http::fake([self::EXPO_URL => Http::response(['data' => [['status' => 'ok', 'id' => 'a']]])]);
        $picked = $this->userWithToken('sk', 'sk_user', 'ExponentPushToken[sk]');
        $this->userWithToken('sr', 'sr_user', 'ExponentPushToken[sr]');

        $this->createBroadcast(['audience' => Broadcast::AUDIENCE_SELECTED, 'recipients' => [$picked->id]]);

        $this->assertSame(['ExponentPushToken[sk]'], $this->sentTokens());
    }

    public function test_push_goes_only_to_project_members_for_a_project_broadcast(): void
    {
        Http::fake([self::EXPO_URL => Http::response(['data' => [['status' => 'ok', 'id' => 'a']]])]);
        $project = Project::create(['nama_proyek' => 'Proyek A', 'kode_proyek' => 'A']);
        $member = $this->userWithToken('sk', 'sk_user', 'ExponentPushToken[sk]');
        $member->projects()->attach($project->id);
        $this->userWithToken('sr', 'sr_user', 'ExponentPushToken[sr]');

        $this->createBroadcast(['audience' => Broadcast::AUDIENCE_PROJECTS, 'project_ids' => [$project->id]]);

        $this->assertSame(['ExponentPushToken[sk]'], $this->sentTokens());
    }

    public function test_image_only_broadcast_gets_a_default_title_and_body(): void
    {
        Http::fake([self::EXPO_URL => Http::response(['data' => [['status' => 'ok', 'id' => 'a']]])]);
        $this->userWithToken('sk', 'sk_user', 'ExponentPushToken[sk]');

        $this->createBroadcast(['title' => null, 'message' => null]);

        Http::assertSent(fn (Request $request) => $request->data()[0]['title'] === 'Pengumuman baru'
            && $request->data()[0]['body'] === 'Ketuk untuk melihat pengumuman.');
    }

    public function test_no_request_is_made_when_nobody_has_a_token(): void
    {
        Http::fake();
        $this->userWithToken('sk', 'sk_user', null);

        $this->createBroadcast();

        Http::assertNothingSent();
    }

    public function test_tokens_expo_reports_as_not_registered_are_deleted(): void
    {
        Http::fake([self::EXPO_URL => Http::response(['data' => [
            ['status' => 'ok', 'id' => 'a'],
            ['status' => 'error', 'message' => 'not registered', 'details' => ['error' => 'DeviceNotRegistered']],
        ]])]);
        $this->userWithToken('sk', 'sk_user', 'ExponentPushToken[a]');
        $this->userWithToken('sr', 'sr_user', 'ExponentPushToken[b]');

        $this->createBroadcast();

        $this->assertSame(['ExponentPushToken[a]'], PushToken::pluck('token')->all());
    }

    public function test_a_failed_expo_request_keeps_the_tokens_and_does_not_break_creation(): void
    {
        Http::fake([self::EXPO_URL => Http::response(['errors' => [['code' => 'UNAUTHORIZED']]], 401)]);
        $this->userWithToken('sk', 'sk_user', 'ExponentPushToken[a]');

        $broadcast = $this->createBroadcast();

        $this->assertModelExists($broadcast);
        $this->assertSame(1, PushToken::count());
        Http::assertSentCount(1); // 4xx is not retried
    }

    public function test_expired_broadcast_is_not_pushed(): void
    {
        Http::fake();
        $this->userWithToken('sk', 'sk_user', 'ExponentPushToken[a]');
        $broadcast = Broadcast::create([
            'display_mode' => Broadcast::MODE_ONCE,
            'audience' => Broadcast::AUDIENCE_ALL,
            'message' => 'lama',
            'expires_at' => now()->subMinute(),
        ]);

        (new SendBroadcastPush($broadcast->id))->handle(
            app(BroadcastRepository::class),
            app(PushTokenRepository::class),
            app(ExpoPushService::class),
        );

        Http::assertNothingSent();
    }

    public function test_access_token_is_sent_when_configured(): void
    {
        config(['services.expo.access_token' => 'secret-test-token']);
        Http::fake([self::EXPO_URL => Http::response(['data' => [['status' => 'ok', 'id' => 'a']]])]);
        $this->userWithToken('sk', 'sk_user', 'ExponentPushToken[a]');

        $this->createBroadcast();

        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer secret-test-token'));
    }
}
