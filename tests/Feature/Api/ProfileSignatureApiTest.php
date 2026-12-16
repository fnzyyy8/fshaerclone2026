<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** /api/v1/profile/signature: the account's own signature (My Profile) from the app. */
class ProfileSignatureApiTest extends TestCase
{
    use RefreshDatabase;

    private const SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 300 150" width="300" height="150">'
        .'<path d="M 20 100 L 60 40 L 100 110 L 140 30" fill="none" stroke="#111827" stroke-width="3"/>'
        .'<path d="M 180 80 L 260 80" fill="none" stroke="#111827" stroke-width="3"/></svg>';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['is_active' => true]);
        $this->user->assignRole('sk');
    }

    protected function tearDown(): void
    {
        // Signature files are real files in storage/app/signatures/users: remove the test's own.
        $path = $this->user->fresh()?->getSignatureAbsolutePath();
        if ($path && is_file($path)) {
            @unlink($path);
        }

        parent::tearDown();
    }

    private function svgDataUrl(string $svg = self::SVG): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    public function test_show_needs_a_token(): void
    {
        $this->getJson('/api/v1/profile/signature')->assertUnauthorized();
    }

    public function test_show_answers_no_signature_yet(): void
    {
        Sanctum::actingAs($this->user);

        $this->getJson('/api/v1/profile/signature')
            ->assertOk()
            ->assertJsonPath('data.has_signature', false)
            ->assertJsonPath('data.image', null);
    }

    public function test_store_saves_the_pad_svg_as_a_png(): void
    {
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/profile/signature', ['signature' => $this->svgDataUrl()])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.has_signature', true)
            ->assertJsonPath('message', 'Tanda tangan Anda berhasil disimpan.');

        $user = $this->user->fresh();
        $this->assertTrue($user->hasSignature());
        $this->assertStringStartsWith("\x89PNG", (string) file_get_contents($user->getSignatureAbsolutePath()));
        $this->assertStringStartsWith('data:image/png;base64,', (string) $this->getJson('/api/v1/profile/signature')->json('data.image'));
    }

    public function test_store_rejects_an_empty_pad(): void
    {
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/profile/signature', [
            'signature' => $this->svgDataUrl('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 300 150"></svg>'),
        ])->assertStatus(422)->assertJsonPath('success', false);

        $this->assertFalse($this->user->fresh()->hasSignature());
    }

    public function test_store_refuses_a_file_that_is_not_an_image(): void
    {
        Sanctum::actingAs($this->user);

        $this->post('/api/v1/profile/signature', [
            'signature_file' => UploadedFile::fake()->create('ttd.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $this->assertFalse($this->user->fresh()->hasSignature());
    }

    public function test_destroy_removes_the_signature(): void
    {
        Sanctum::actingAs($this->user);
        $this->postJson('/api/v1/profile/signature', ['signature' => $this->svgDataUrl()])->assertOk();
        $path = $this->user->fresh()->getSignatureAbsolutePath();

        $this->deleteJson('/api/v1/profile/signature')
            ->assertOk()
            ->assertJsonPath('data.has_signature', false);

        $this->assertFileDoesNotExist($path);
        $this->assertNull($this->user->fresh()->signature_path);
    }
}
