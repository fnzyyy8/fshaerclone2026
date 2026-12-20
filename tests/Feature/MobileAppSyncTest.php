<?php

namespace Tests\Feature;

use App\Jobs\SendAppUpdatePush;
use App\Services\MobileAppVersionService;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** mobile-app:sync copies the newest APK from GitHub Releases to the public disk. */
class MobileAppSyncTest extends TestCase
{
    private const RELEASES_URL = 'https://api.github.com/repos/owner/mobile/releases';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
        Http::preventStrayRequests();
        Queue::fake();
        config(['services.mobile_app' => ['repo' => 'owner/mobile', 'token' => null, 'notes' => null]]);
    }

    private function release(string $tag, string $apk, string $body = '', ?string $digest = null): array
    {
        return [
            'tag_name' => $tag,
            'body' => $body,
            'assets' => [[
                'name' => 'jars-preview.apk',
                'url' => self::RELEASES_URL."/assets/{$tag}",
                'digest' => $digest ?? 'sha256:'.hash('sha256', $apk),
            ]],
        ];
    }

    /** @param  array<string, array<string, mixed>>  $releases  APK content => release */
    private function fakeGitHub(array $releases): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([
            self::RELEASES_URL.'?*' => Http::response(array_values($releases)),
            ...collect($releases)->mapWithKeys(fn (array $release, string $apk) => [
                $release['assets'][0]['url'] => Http::response($apk),
            ])->all(),
        ]);
    }

    private function sync(): ?array
    {
        return app(MobileAppVersionService::class)->sync();
    }

    public function test_downloads_the_highest_version_and_reads_the_minimum_version(): void
    {
        $this->fakeGitHub([
            'apk-9' => $this->release('apk-preview-1.9.0', 'apk-9'),
            'apk-10' => $this->release('apk-preview-1.10.0-12', 'apk-10', "Commit: abc\nMin version: 1.4.2\n\nLogo baru"),
            'apk-old' => $this->release('apk-preview-6', 'apk-old'),
        ]);

        $this->artisan('mobile-app:sync')->expectsOutputToContain('1.10.0')->assertSuccessful();

        $this->assertSame('apk-10', Storage::disk('public')->get('mobile-app/JarsByJargas-v1.10.0.apk'));
        $this->assertCount(1, Storage::disk('public')->files('mobile-app'));

        $current = app(MobileAppVersionService::class)->current();
        $this->assertSame('1.10.0', $current['version']);
        $this->assertSame('1.4.2', $current['min_version']);
    }

    public function test_does_not_download_the_same_apk_twice(): void
    {
        $this->fakeGitHub(['apk' => $this->release('apk-preview-1.5.0', 'apk')]);

        $this->sync();
        $this->sync();

        // Two release lists, one download.
        Http::assertSentCount(3);
    }

    public function test_wrong_checksum_keeps_the_previous_version(): void
    {
        $this->fakeGitHub(['good' => $this->release('apk-preview-1.4.2', 'good')]);
        $this->sync();

        $this->fakeGitHub(['bad' => $this->release('apk-preview-1.5.0', 'bad', digest: 'sha256:wrong')]);

        try {
            $this->sync();
            $this->fail('A wrong checksum must stop the sync.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('1.5.0', $e->getMessage());
        }

        $this->assertSame('1.4.2', app(MobileAppVersionService::class)->current()['version']);
        $this->assertSame(['mobile-app/JarsByJargas-v1.4.2.apk'], Storage::disk('public')->files('mobile-app'));
    }

    public function test_keeps_only_the_two_newest_apks(): void
    {
        foreach (['1.8.0', '1.9.0', '1.10.0'] as $version) {
            $this->fakeGitHub([$version => $this->release("apk-preview-{$version}", $version)]);
            $this->sync();
        }

        $this->assertEqualsCanonicalizing([
            'mobile-app/JarsByJargas-v1.9.0.apk',
            'mobile-app/JarsByJargas-v1.10.0.apk',
        ], Storage::disk('public')->files('mobile-app'));
    }

    public function test_a_higher_version_notifies_the_phones_once(): void
    {
        $this->fakeGitHub(['old' => $this->release('apk-preview-1.4.2', 'old')]);
        $this->sync();
        Queue::assertNothingPushed();

        $this->fakeGitHub(['new' => $this->release('apk-preview-1.5.0', 'new')]);
        $this->sync();
        $this->sync();

        Queue::assertPushedTimes(SendAppUpdatePush::class, 1);
        Queue::assertPushed(SendAppUpdatePush::class, fn (SendAppUpdatePush $job) => $job->version === '1.5.0');
    }

    public function test_the_reminder_starts_again_only_for_another_version(): void
    {
        $this->freezeSecond();
        $start = now()->toIso8601String();
        $this->fakeGitHub(['first' => $this->release('apk-preview-1.5.0', 'first')]);
        $this->sync();

        $this->travel(5)->hours();
        $this->fakeGitHub(['rebuild' => $this->release('apk-preview-1.5.0-20', 'rebuild')]);
        $this->assertSame($start, $this->sync()['available_at']);

        $this->fakeGitHub(['next' => $this->release('apk-preview-1.6.0', 'next')]);
        $this->assertSame(now()->toIso8601String(), $this->sync()['available_at']);
    }

    public function test_a_rebuild_or_a_failed_download_does_not_notify(): void
    {
        $this->fakeGitHub(['first' => $this->release('apk-preview-1.5.0', 'first')]);
        $this->sync();

        $this->fakeGitHub(['rebuild' => $this->release('apk-preview-1.5.0-20', 'rebuild')]);
        $this->sync();

        $this->fakeGitHub(['bad' => $this->release('apk-preview-1.6.0', 'bad', digest: 'sha256:wrong')]);
        $this->assertThrows(fn () => $this->sync(), RuntimeException::class);

        Queue::assertNothingPushed();
    }

    public function test_sends_the_token_for_a_private_repo(): void
    {
        config(['services.mobile_app.token' => 'test-token']);
        $this->fakeGitHub(['apk' => $this->release('apk-preview-1.5.0', 'apk')]);

        $this->sync();

        Http::assertSentCount(2);
        Http::assertNotSent(fn (Request $request) => ! $request->hasHeader('Authorization', 'Bearer test-token'));
    }

    public function test_does_nothing_without_a_repo(): void
    {
        config(['services.mobile_app.repo' => null]);

        $this->artisan('mobile-app:sync')->assertSuccessful();

        $this->assertNull(app(MobileAppVersionService::class)->current());
    }
}
