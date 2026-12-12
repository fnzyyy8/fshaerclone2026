<?php

namespace App\Http\Resources\Broadcast;

use App\Models\Broadcast;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the Broadcasting page (admin/Broadcasts.vue, type BroadcastRow).
 * Needs `creator` and `projects` loaded and `recipients_count`; progress is counted by BroadcastService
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
            'audience_label' => match ($this->audience) {
                Broadcast::AUDIENCE_ALL => 'Semua akun aktif',
                Broadcast::AUDIENCE_PROJECTS => 'Semua anggota proyek',
                default => $this->recipients_count.' akun dipilih',
            },
            'projects' => $this->projects->pluck('nama_proyek')->values(),
            'progress' => $this->progress,
            'expires_at' => $this->expires_at->copy()->setTimezone(Broadcast::DISPLAY_TZ)->translatedFormat('d M Y H:i'),
            'creator' => $this->creator?->full_name ?: $this->creator?->name ?: '-',
        ];
    }
}
