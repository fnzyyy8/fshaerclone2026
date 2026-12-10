<?php

namespace Tests\Feature\Api;

use App\Models\PushToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** /api/v1/push-tokens: the app registers its phone for push notifications and removes it on logout. */
class PushTokenApiTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'ExponentPushToken[abc123]';

    private function officer(string $username): User
    {
        $user = User::factory()->create(['username' => $username, 'is_active' => true]);
        $user->assignRole('sk');

        return $user;
    }

    public function test_guest_cannot_register_a_token(): void
    {
        $this->postJson('/api/v1/push-tokens', ['token' => self::TOKEN])->assertUnauthorized();
    }

    public function test_store_registers_the_token_in_the_standard_shape(): void
    {
        $user = $this->officer('sk_user');
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/push-tokens', ['token' => self::TOKEN, 'platform' => 'android'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Notifikasi aktif di perangkat ini.')
            ->assertJsonPath('data.token', self::TOKEN)
            ->assertJsonPath('data.platform', 'android');

        $this->assertDatabaseHas('push_tokens', ['user_id' => $user->id, 'token' => self::TOKEN]);
    }

    public function test_registering_twice_keeps_one_row(): void
    {
        Sanctum::actingAs($this->officer('sk_user'));

        $this->postJson('/api/v1/push-tokens', ['token' => self::TOKEN])->assertOk();
        $this->postJson('/api/v1/push-tokens', ['token' => self::TOKEN])->assertOk();

        $this->assertSame(1, PushToken::count());
    }

    public function test_token_moves_to_the_account_that_signed_in_last(): void
    {
        $first = $this->officer('sk_one');
        $second = $this->officer('sk_two');
        PushToken::create(['user_id' => $first->id, 'token' => self::TOKEN]);
        Sanctum::actingAs($second);

        $this->postJson('/api/v1/push-tokens', ['token' => self::TOKEN])->assertOk();

        $this->assertDatabaseHas('push_tokens', ['user_id' => $second->id, 'token' => self::TOKEN]);
        $this->assertSame(1, PushToken::count());
    }

    public function test_store_rejects_something_that_is_not_an_expo_token(): void
    {
        Sanctum::actingAs($this->officer('sk_user'));

        $this->postJson('/api/v1/push-tokens', ['token' => 'not-a-token'])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors('token');
    }

    public function test_destroy_removes_only_the_users_own_token(): void
    {
        $owner = $this->officer('sk_one');
        $other = $this->officer('sk_two');
        PushToken::create(['user_id' => $owner->id, 'token' => self::TOKEN]);

        Sanctum::actingAs($other);
        $this->deleteJson('/api/v1/push-tokens', ['token' => self::TOKEN])->assertOk();
        $this->assertDatabaseCount('push_tokens', 1);

        Sanctum::actingAs($owner);
        $this->deleteJson('/api/v1/push-tokens', ['token' => self::TOKEN])
            ->assertOk()
            ->assertExactJson(['success' => true, 'message' => 'Notifikasi dimatikan di perangkat ini.', 'data' => null]);
        $this->assertDatabaseCount('push_tokens', 0);
    }
}
