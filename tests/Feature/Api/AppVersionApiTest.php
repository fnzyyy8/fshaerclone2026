<?php

namespace Tests\Feature\Api;

use Tests\TestCase;

/** GET /api/v1/app-version tells the mobile app which APK is the newest. */
class AppVersionApiTest extends TestCase
{
    public function test_returns_the_configured_version_without_login(): void
    {
        config(['services.mobile_app' => [
            'latest_version' => '1.5.0',
            'min_version' => '1.4.2',
            'download_url' => 'https://example.com/app-1.5.0.apk',
            'notes' => 'Logo baru',
        ]]);

        $this->getJson('/api/v1/app-version')
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => null,
                'data' => [
                    'latest_version' => '1.5.0',
                    'min_version' => '1.4.2',
                    'download_url' => 'https://example.com/app-1.5.0.apk',
                    'notes' => 'Logo baru',
                ],
            ]);
    }

    public function test_empty_settings_are_returned_as_null(): void
    {
        config(['services.mobile_app' => [
            'latest_version' => '',
            'min_version' => null,
            'download_url' => '',
            'notes' => null,
        ]]);

        $this->getJson('/api/v1/app-version')
            ->assertOk()
            ->assertJsonPath('data', [
                'latest_version' => null,
                'min_version' => null,
                'download_url' => null,
                'notes' => null,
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
