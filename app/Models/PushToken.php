<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Expo push token of one phone, owned by the user signed in there.
 *
 * @property int $id
 * @property int $user_id
 * @property string $token
 * @property string|null $platform
 */
class PushToken extends Model
{
    protected $fillable = ['user_id', 'token', 'platform'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
