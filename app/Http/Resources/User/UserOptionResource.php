<?php

namespace App\Http\Resources\User;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An account in a "pick users" field: { id, name, username }.
 *
 * @mixin User
 */
class UserOptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->full_name ?: $this->name,
            'username' => $this->username,
        ];
    }
}
