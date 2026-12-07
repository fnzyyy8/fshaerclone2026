<?php

namespace App\Http\Resources\Broadcast;

use App\Models\Broadcast;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the super admin Broadcasting page (admin/Broadcasts.vue, type BroadcastRow).
 * Needs `creator` loaded and `recipients_count`; progress is counted by BroadcastService
 * and passed in, so this class runs no query.
 *
 * @mixin Broadcast
 */
class BroadcastAdminResource extends JsonResource
{
    /** @param  array{target: int, seen: int}  $progress */
    public function __construct(Broadcast $resource, private readonly array $progress)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'message' => $this->message,
            'image' => $this->image_path ? route('broadcasts.image', $this->resource) : null,
            'is_once' => $this->isOnce(),
            'expired' => $this->expires_at->isPast(),
            'audience_label' => $this->audience === Broadcast::AUDIENCE_ALL
                ? 'Semua akun aktif'
                : $this->recipients_count.' akun dipilih',
            'progress' => $this->progress,
            'expires_at' => $this->expires_at->copy()->setTimezone(Broadcast::DISPLAY_TZ)->translatedFormat('d M Y H:i'),
            'creator' => $this->creator?->full_name ?: $this->creator?->name ?: '-',
        ];
    }
}
