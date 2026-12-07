<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Log;

/** Writes errors reported by the mobile app to the `mobile` log channel (readable in the Log Viewer). */
class ClientErrorService extends BaseService
{
    /** @param  array{context: string, name?: ?string, message: string, stack?: ?string, platform?: ?string, app_version?: ?string, update_id?: ?string}  $report */
    public function record(array $report, ?User $user, ?string $ip): void
    {
        Log::channel('mobile')->error("[{$report['context']}] {$report['message']}", [
            'name' => $report['name'] ?? null,
            'user_id' => $user?->id,
            'username' => $user?->username,
            'ip' => $ip,
            'platform' => $report['platform'] ?? null,
            'app_version' => $report['app_version'] ?? null,
            'update_id' => $report['update_id'] ?? null,
            'stack' => $report['stack'] ?? null,
        ]);
    }
}
