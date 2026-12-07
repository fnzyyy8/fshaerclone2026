<?php

namespace App\Http\Resources\Broadcast;

use App\Models\Broadcast;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A pending popup for the mobile app (GET /api/v1/broadcasts).
 *
 * @mixin Broadcast
 */
class BroadcastPopupResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'message' => $this->message,
            'display_mode' => $this->display_mode,
            'expires_at' => $this->expires_at?->toIso8601String(),
            // Path relative to the API host: the app adds its own base URL,
            // so it works whatever APP_URL the server is configured with.
            'image_path' => $this->image_path
                ? route('api.v1.broadcasts.image', $this->resource, absolute: false)
                : null,
        ];
    }
}
