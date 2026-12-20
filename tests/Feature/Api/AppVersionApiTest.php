<?php

namespace Tests\Feature\Api;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** GET /api/v1/app-version tells the mobile app which APK is the newest (see MobileAppSyncTest). */
class AppVersionApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
        config(['services.mobile_app' => ['repo' => 'owner/mobile', 'token' => 'secret-token', 'notes' => '']]);
    }

    /** The exact JSON also proves that the GitHub token is never sent. */
    public function test_returns_the_synced_version_without_login(): void
    {
        config(['services.mobile_app.notes' => 'Logo baru']);
        Storage::disk('local')->put('mobile-app/latest.json', json_encode([
            'version' => '1.5.0',
            'min_version' => '1.4.2',
            'url' => 'https://api.github.com/repos/owner/mobile/releases/assets/1',
            'digest' => 'sha256:abc',
            'file' => 'mobile-app/JarsByJargas-v1.5.0.apk',
        ]));

        $this->getJson('/api/v1/app-version')
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => null,
                'data' => [
                    'latest_version' => '1.5.0',
                    'min_version' => '1.4.2',
                    'download_url' => Storage::disk('public')->url('mobile-app/JarsByJargas-v1.5.0.apk'),
                    'notes' => 'Logo baru',
                ],
            ]);
    }

    public function test_the_reminder_ends_after_one_day(): void
    {
        $this->freezeSecond();
        $this->storeLatest(minVersion: null);

        $this->travel(23)->hours();
        $this->getJson('/api/v1/app-version')->assertJsonPath('data.latest_version', '1.5.0');

        $this->travel(2)->hours();
        $this->getJson('/api/v1/app-version')->assertJsonPath('data.latest_version', null);
    }

    public function test_a_required_update_stays_after_the_reminder_ended(): void
    {
        $this->storeLatest(minVersion: '1.4.2');
        $this->travel(2)->days();

        // Below 1.4.2: still required. 1.4.2 itself: nothing to show.
        $this->getJson('/api/v1/app-version')
            ->assertJsonPath('data.latest_version', '1.4.2')
            ->assertJsonPath('data.min_version', '1.4.2')
            ->assertJsonPath('data.download_url', Storage::disk('public')->url('mobile-app/JarsByJargas-v1.5.0.apk'));
    }

    private function storeLatest(?string $minVersion): void
    {
        Storage::disk('local')->put('mobile-app/latest.json', json_encode([
            'version' => '1.5.0',
            'min_version' => $minVersion,
            'file' => 'mobile-app/JarsByJargas-v1.5.0.apk',
            'available_at' => now()->toIso8601String(),
        ]));
    }

    public function test_everything_is_null_before_the_first_sync(): void
    {
        $this->getJson('/api/v1/app-version')
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => null,
                'data' => [
                    'latest_version' => null,
                    'min_version' => null,
                    'download_url' => null,
                    'notes' => null,
                ],
            ]);
    }

    /** Guests are limited per IP address, so phones on one network share the login limit (10 per minute). */
    public function test_version_checks_do_not_use_up_the_login_limit(): void
    {
        for ($i = 0; $i < 11; $i++) {
            $this->getJson('/api/v1/app-version')->assertOk();
        }

        // 422 (empty form), not 429 (too many requests).
        $this->postJson('/api/v1/auth/login', [])->assertStatus(422);
    }
}
