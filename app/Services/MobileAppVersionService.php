<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class MobileAppVersionService extends BaseService
{
    public function current(): ?array
    {
        return Storage::disk('local')->json('mobile-app/latest.json');
    }

    public function sync(): ?array
    {
        $release = $this->latestRelease();

        if (! $release) {
            return null;
        }

        $file = "mobile-app/JarsByJargas-v{$release['version']}.apk";
        $sameApk = ($this->current()['digest'] ?? null) === $release['digest'];

        if (! $sameApk || ! Storage::disk('public')->exists($file)) {
            $this->download($release, $file);
        }

        $latest = [...$release, 'file' => $file];
        Storage::disk('local')->put('mobile-app/latest.json', json_encode($latest));
        $this->prune($file);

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
