<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleMapTilesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget('google_map_tiles:session');
    }

    private function user(): User
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    public function test_session_is_off_without_a_key(): void
    {
        config(['services.google_maps.key' => null]);
        Http::fake();

        $this->actingAs($this->user())->getJson('/maps/google/session')->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_session_is_created_once_and_cached(): void
    {
        config(['services.google_maps.key' => 'test-key']);
        Http::fake([
            'tile.googleapis.com/v1/createSession*' => Http::response([
                'session' => 'token-1',
                'expiry' => (string) (time() + 14 * 86400),
            ]),
        ]);
        $user = $this->user();

        $this->actingAs($user)->getJson('/maps/google/session')
            ->assertOk()
            ->assertJson(['success' => true, 'key' => 'test-key', 'session' => 'token-1']);
        $this->actingAs($user)->getJson('/maps/google/session')->assertJson(['session' => 'token-1']);

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['mapType'] === 'roadmap' && $request['region'] === 'ID');
    }

    public function test_failed_session_is_not_cached(): void
    {
        config(['services.google_maps.key' => 'test-key']);
        Http::fake(['tile.googleapis.com/*' => Http::response(['error' => 'denied'], 403)]);

        $this->actingAs($this->user())->getJson('/maps/google/session')->assertStatus(503);

        $this->assertFalse(Cache::has('google_map_tiles:session'));
    }

    public function test_viewport_returns_the_copyright(): void
    {
        config(['services.google_maps.key' => 'test-key']);
        Cache::put('google_map_tiles:session', 'token-1', 600);
        Http::fake(['tile.googleapis.com/tile/v1/viewport*' => Http::response(['copyright' => 'Map data ©2026 Google'])]);

        $this->actingAs($this->user())
            ->getJson('/maps/google/viewport?zoom=10&north=-7&south=-8&east=111&west=110')
            ->assertOk()
            ->assertJson(['copyright' => 'Map data ©2026 Google']);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'session=token-1'));
    }

    public function test_guest_cannot_get_a_session(): void
    {
        $this->getJson('/maps/google/session')->assertUnauthorized();
    }
}
