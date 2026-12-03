<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string|null $title
 * @property string|null $message
 * @property string|null $image_path
 * @property string $display_mode
 * @property string $audience
 * @property Carbon $expires_at
 * @property int|null $created_by
 */
class Broadcast extends Model
{
    public const MODE_ONCE = 'once';

    public const MODE_EVERY_LOGIN = 'every_login';

    public const AUDIENCE_ALL = 'all';

    public const AUDIENCE_SELECTED = 'selected';

    /** Public disk: storage/app/public is the folder kept on the VPS volume. */
    public const IMAGE_DISK = 'public';

    public const IMAGE_DIR = 'broadcasts';

    protected $fillable = [
        'title', 'message', 'image_path', 'display_mode', 'audience', 'expires_at', 'created_by',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function recipients(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'broadcast_recipients');
    }

    public function views(): HasMany
    {
        return $this->hasMany(BroadcastView::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('expires_at', '>', now());
    }

    /** Broadcasts addressed to this user: everyone's, or ones they were picked for. */
    public function scopeForUser(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $q) use ($user) {
            $q->where('audience', self::AUDIENCE_ALL)
                ->orWhereHas('recipients', fn (Builder $r) => $r->whereKey($user->id));
        });
    }

    public function isOnce(): bool
    {
        return $this->display_mode === self::MODE_ONCE;
    }
}
