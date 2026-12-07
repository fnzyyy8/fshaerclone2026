<?php

namespace Tests\Feature\Api;

use App\Models\Broadcast;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** /api/v1/broadcasts answers in the standard { success, message, data } shape. */
class BroadcastApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(Broadcast::IMAGE_DISK);
    }

    private function officer(string $role, string $username): User
    {
        $user = User::factory()->create(['username' => $username, 'is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    private function broadcast(array $attributes = []): Broadcast
    {
        return Broadcast::create(array_merge([
            'title' => 'Info',
            'message' => 'Halo semua',
            'display_mode' => Broadcast::MODE_ONCE,
            'audience' => Broadcast::AUDIENCE_ALL,
            'expires_at' => now()->addDay(),
        ], $attributes));
    }

    public function test_index_lists_pending_popups_in_the_standard_shape(): void
    {
        $broadcast = $this->broadcast(['display_mode' => Broadcast::MODE_EVERY_LOGIN]);
        Sanctum::actingAs($this->officer('sk', 'sk_user'));

        $this->getJson('/api/v1/broadcasts')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', null)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0', [
                'id' => $broadcast->id,
                'title' => 'Info',
                'message' => 'Halo semua',
                'display_mode' => Broadcast::MODE_EVERY_LOGIN,
                'expires_at' => $broadcast->expires_at->toIso8601String(),
                'image_path' => null,
            ]);
    }

    public function test_seen_records_the_close_and_hides_a_show_once_popup(): void
    {
        $broadcast = $this->broadcast();
        $this->officer('sr', 'sr_user'); // a second recipient keeps the broadcast alive
        Sanctum::actingAs($this->officer('sk', 'sk_user'));

        $this->postJson("/api/v1/broadcasts/{$broadcast->id}/seen")
            ->assertOk()
            ->assertExactJson(['success' => true, 'message' => null, 'data' => ['recorded' => true]]);

        $this->getJson('/api/v1/broadcasts')->assertOk()->assertJsonCount(0, 'data');
        $this->assertModelExists($broadcast);
    }

    public function test_seen_is_not_recorded_for_a_broadcast_addressed_to_someone_else(): void
    {
        $recipient = $this->officer('sr', 'sr_user');
        $broadcast = $this->broadcast(['audience' => Broadcast::AUDIENCE_SELECTED]);
        $broadcast->recipients()->sync([$recipient->id]);
        Sanctum::actingAs($this->officer('sk', 'sk_user'));

        $this->postJson("/api/v1/broadcasts/{$broadcast->id}/seen")
            ->assertOk()
            ->assertJsonPath('data.recorded', false);

        $this->assertDatabaseCount('broadcast_views', 0);
    }

    public function test_image_of_a_broadcast_for_someone_else_is_404_in_the_standard_shape(): void
    {
        $recipient = $this->officer('sr', 'sr_user');
        $broadcast = $this->broadcast([
            'audience' => Broadcast::AUDIENCE_SELECTED,
            'image_path' => UploadedFile::fake()->image('a.png')->store(Broadcast::IMAGE_DIR, Broadcast::IMAGE_DISK),
        ]);
        $broadcast->recipients()->sync([$recipient->id]);
        Sanctum::actingAs($this->officer('sk', 'sk_user'));

        $this->getJson("/api/v1/broadcasts/{$broadcast->id}/image")
            ->assertNotFound()
            ->assertExactJson(['success' => false, 'message' => 'Data tidak ditemukan.']);
    }

    public function test_unknown_broadcast_is_404(): void
    {
        Sanctum::actingAs($this->officer('sk', 'sk_user'));

        $this->postJson('/api/v1/broadcasts/999999/seen')
            ->assertNotFound()
            ->assertJsonPath('message', 'Data tidak ditemukan.');
    }

    public function test_requests_without_token_are_401(): void
    {
        $this->getJson('/api/v1/broadcasts')
            ->assertUnauthorized()
            ->assertJsonPath('success', false);
    }
}
