<?php

namespace App\Services;

use App\Jobs\SendAppUpdatePush;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class MobileAppVersionService extends BaseService
{
    /** Days the optional update reminder (dialog and push) lasts after a version became available. */
    public const REMINDER_DAYS = 1;

    public function current(): ?array
    {
        return Storage::disk('local')->json('mobile-app/latest.json');
    }

    /**
     * Version the app should remind about. Once the reminder has ended only min_version is left:
     * older apps still have to update, the others see nothing.
     */
    public function announcedVersion(): ?string
    {
        $latest = $this->current();

        if (! $latest) {
            return null;
        }

        $since = $latest['available_at'] ?? null;
        $ended = $since && Carbon::parse($since)->addDays(self::REMINDER_DAYS)->isPast();

        return $ended ? $latest['min_version'] : $latest['version'];
    }

    public function sync(): ?array
    {
        $release = $this->latestRelease();

        if (! $release) {
            return null;
        }

        $file = "mobile-app/JarsByJargas-v{$release['version']}.apk";
        $previous = $this->current();
        $sameApk = ($previous['digest'] ?? null) === $release['digest'];

        if (! $sameApk || ! Storage::disk('public')->exists($file)) {
            $this->download($release, $file);
        }

        // The same version built again does not restart the reminder.
        $sameVersion = ($previous['version'] ?? null) === $release['version'];
        $availableAt = ($sameVersion ? $previous['available_at'] ?? null : null) ?? now()->toIso8601String();

        $latest = [...$release, 'file' => $file, 'available_at' => $availableAt];
        Storage::disk('local')->put('mobile-app/latest.json', json_encode($latest));
        $this->prune($file);

        // Only a higher version: not on the first sync, nor when the same version is built again.
        if ($previous && version_compare($release['version'], $previous['version'], '>')) {
            SendAppUpdatePush::dispatch($release['version']);
        }

        return $latest;
    }

    public function latestRelease(): ?array
    {
        $repo = config('services.mobile_app.repo');

        $release = $this->github()
            ->acceptJson()
            ->timeout(15)
            ->get("https://api.github.com/repos/{$repo}/releases", ['per_page' => 20])
            ->throw()
            ->json();

        return collect($release)
            ->map(fn (array $release) => $this->parseRelease($release))
            ->filter()
            ->sort(fn (array $a, array $b) => version_compare($b['version'], $a['version']))
            ->first();
    }

    private function github(): PendingRequest
    {
        $token = config('services.mobile_app.token');

        return $token ? Http::withToken($token) : Http::createPendingRequest();
    }

    private function download(array $release, string $file): void
    {
        $disk = Storage::disk('public');
        $disk->makeDirectory('mobile-app');
        $temp = "{$file}.part";

        $this->github()
            ->accept('application/octet-stream')
            ->timeout(600)
            ->sink($disk->path($temp))
            ->get($release['url'])
            ->throw();

        if ('sha256:'.hash_file('sha256', $disk->path($temp)) !== $release['digest']) {
            $disk->delete($temp);

            throw new RuntimeException("Checksum APK {$release['version']} tidak cocok.");
        }

        $disk->move($temp, $file);

    }

    private function prune(string $current): void
    {
        $disk = Storage::disk('public');

        $old = collect($disk->files('mobile-app'))
            ->reject(fn (string $file) => $file === $current)
            ->sortDesc(SORT_NATURAL)
            ->skip(1);

        $disk->delete($old->all());

    }

    private function parseRelease(array $release): ?array
    {
        $apk = collect($release['assets'])->first(fn (array $asset) => str_ends_with($asset['name'], '.apk'));

        if (! $apk || ! preg_match('/^apk-preview-(\d+\.\d+\.\d+)(-\d+)?$/', $release['tag_name'], $tag)) {
            return null;
        }

        preg_match('/^Min version: (\d+\.\d+\.\d+)\s*$/m', $release['body'] ?? '', $min);

        return [
            'version' => $tag[1],
            'min_version' => $min[1] ?? null,
            'url' => $apk['url'],
            'digest' => $apk['digest'] ?? null,
        ];
    }
}
