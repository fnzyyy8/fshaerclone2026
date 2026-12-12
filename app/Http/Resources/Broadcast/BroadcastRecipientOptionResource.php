<?php

namespace App\Http\Resources\Broadcast;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An account in the broadcast recipient picker: { id, name, username, project_ids }.
 * project_ids lets the form show only members of the chosen projects. Needs `projects` loaded.
 *
 * @mixin User
 */
class BroadcastRecipientOptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->full_name ?: $this->name,
            'username' => $this->username,
            'project_ids' => $this->projects->pluck('id')->map(fn ($id) => (int) $id)->values(),
        ];
    }
}
