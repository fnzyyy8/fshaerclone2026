<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property string|null $title
 * @property string|null $message
 * @property string|null $image_path
 * @property string $display_mode
 * @property string $audience
 * @property Carbon $expires_at
 * @property int|null $created_by
 * @property-read Collection<int, Project> $projects
 */
class Broadcast extends Model
{
    public const MODE_ONCE = 'once';

    public const MODE_EVERY_LOGIN = 'every_login';

    public const AUDIENCE_ALL = 'all';

    public const AUDIENCE_SELECTED = 'selected';

    /** Every active member of the projects in broadcast_projects. */
    public const AUDIENCE_PROJECTS = 'projects';

    /** Public disk: storage/app/public is the folder kept on the VPS volume. */
    public const IMAGE_DISK = 'public';

    public const IMAGE_DIR = 'broadcasts';

    /** Display durations offered in the form, counted from the moment the broadcast is created. */
    public const DURATIONS = [
        '1h' => ['label' => '1 jam', 'minutes' => 60],
        '6h' => ['label' => '6 jam', 'minutes' => 360],
        '1d' => ['label' => '1 hari', 'minutes' => 1440],
        '3d' => ['label' => '3 hari', 'minutes' => 4320],
        '7d' => ['label' => '7 hari', 'minutes' => 10080],
        '14d' => ['label' => '14 hari', 'minutes' => 20160],
        '30d' => ['label' => '30 hari', 'minutes' => 43200],
        'custom' => ['label' => 'Sampai tanggal tertentu', 'minutes' => null],
    ];

    /** Custom end dates are entered and shown in WIB; the app itself stores UTC. */
    public const DISPLAY_TZ = 'Asia/Jakarta';

    /** Format of the custom end date sent by the form (<input type="datetime-local">). */
    public const CUSTOM_EXPIRY_FORMAT = 'Y-m-d\TH:i';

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

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'broadcast_projects');
    }

    public function views(): HasMany
    {
        return $this->hasMany(BroadcastView::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('expires_at', '>', now());
    }

    /** Broadcasts addressed to this user: everyone's, ones for their projects, or ones they were picked for. */
    public function scopeForUser(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $q) use ($user) {
            $q->where('audience', self::AUDIENCE_ALL)
                ->orWhere(fn (Builder $p) => $p
                    ->where('audience', self::AUDIENCE_PROJECTS)
                    ->whereHas('projects', fn (Builder $project) => $project->whereIn('projects.id', self::projectIdsOf($user))))
                ->orWhereHas('recipients', fn (Builder $r) => $r->whereKey($user->id));
        });
    }

    /**
     * Broadcasts an admin may see and delete on the Broadcasting page: addressed to one of
     * their projects and not sent by a super admin. A super admin sees every broadcast.
     */
    public function scopeManageableBy(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query
            ->whereHas('projects', fn (Builder $project) => $project->whereIn('projects.id', self::projectIdsOf($user)))
            ->whereDoesntHave('creator.userRoles', fn (Builder $role) => $role->where('role', 'super_admin'));
    }

    /** Subquery of the user's project ids (project_user), for whereIn. */
    private static function projectIdsOf(User $user): QueryBuilder
    {
        return DB::table('project_user')->where('user_id', $user->id)->select('project_id');
    }

    public function isOnce(): bool
    {
        return $this->display_mode === self::MODE_ONCE;
    }

    /** @return list<array{value: string, label: string}> options of the duration select */
    public static function durationOptions(): array
    {
        return collect(self::DURATIONS)
            ->map(fn (array $duration, string $key) => ['value' => $key, 'label' => $duration['label']])
            ->values()
            ->all();
    }

    /** A custom end date typed in WIB ('2026-12-05T17:00'), as UTC. */
    public static function parseCustomExpiry(string $value): Carbon
    {
        return Carbon::createFromFormat(self::CUSTOM_EXPIRY_FORMAT, $value, self::DISPLAY_TZ)->utc();
    }
}
