<?php

namespace App\Http\Resources\PushToken;

use App\Models\PushToken;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A registered phone (POST /api/v1/push-tokens).
 *
 * @mixin PushToken
 */
class PushTokenResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'token' => $this->token,
            'platform' => $this->platform,
        ];
    }
}
