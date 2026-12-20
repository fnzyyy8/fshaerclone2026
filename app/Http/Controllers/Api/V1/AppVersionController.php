<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Services\MobileAppVersionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

class AppVersionController extends ApiController
{
    public function __invoke(MobileAppVersionService $version): JsonResponse
    {
        $latest = $version->current();

        return $this->ok([
            'latest_version' => $version->announcedVersion(),
            'min_version' => $latest['min_version'] ?? null,
            'download_url' => $latest ? Storage::disk('public')->url($latest['file']) : null,
            'notes' => config('services.mobile_app.notes') ?: null,
        ]);
    }
}
