<?php

namespace App\Repositories;

use App\Models\Broadcast;
use App\Models\BroadcastView;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;

/** @extends BaseRepository<Broadcast> */
class BroadcastRepository extends BaseRepository
{
    public function __construct(Broadcast $model)
    {
        parent::__construct($model);
    }

    /** @return Collection<int, Broadcast> newest first, with the creator and the number of picked recipients */
    public function adminList(): Collection
    {
        return $this->query()
            ->with('creator:id,name,full_name')
            ->withCount('recipients')
            ->latest()
            ->get();
    }

    /**
     * Broadcasts the user should see now, oldest first.
     *
     * once:        hidden after the user has closed it one time.
     * every_login: hidden after the user closed it during the current login,
     *              shown again after their next login.
     *
     * @return Collection<int, Broadcast>
     */
    public function pendingFor(User $user): Collection
    {
        $lastLogin = $user->last_login;

        return $this->query()
            ->active()
            ->forUser($user)
            ->whereDoesntHave('views', function (Builder $view) use ($user, $lastLogin) {
                $view->where('user_id', $user->id);

                if ($lastLogin) {
                    $view->where(function (Builder $q) use ($lastLogin) {
                        $q->whereHas('broadcast', fn (Builder $b) => $b->where('display_mode', Broadcast::MODE_ONCE))
                            ->orWhere('last_seen_at', '>=', $lastLogin);
                    });
                }
            })
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    /** Not expired and addressed to the user (everyone's, or one they were picked for). */
    public function isActiveFor(Broadcast $broadcast, User $user): bool
    {
        return $this->query()->whereKey($broadcast->id)->active()->forUser($user)->exists();
    }

    /** @param  array<int>  $userIds */
    public function syncRecipients(Broadcast $broadcast, array $userIds): void
    {
        $broadcast->recipients()->sync(array_unique($userIds));
    }

    /** Count one more close of the popup by the user; the first one creates the row. */
    public function recordView(Broadcast $broadcast, User $user): void
    {
        $now = now();
        $updated = BroadcastView::query()
            ->where('broadcast_id', $broadcast->id)
            ->where('user_id', $user->id)
            ->update(['view_count' => DB::raw('view_count + 1'), 'last_seen_at' => $now]);

        if ($updated === 0) {
            BroadcastView::query()->insertOrIgnore([
                'broadcast_id' => $broadcast->id,
                'user_id' => $user->id,
                'view_count' => 1,
                'first_seen_at' => $now,
                'last_seen_at' => $now,
            ]);
        }
    }

    /** @return Builder<User> active users the broadcast is addressed to */
    public function targetUsers(Broadcast $broadcast): Builder
    {
        $query = User::query()->where('is_active', true);

        if ($broadcast->audience === Broadcast::AUDIENCE_SELECTED) {
            $query->whereIn('id', $broadcast->recipients()->select('users.id'));
        }

        return $query;
    }

    /** Target users who closed the popup at least once. */
    public function seenCount(Broadcast $broadcast): int
    {
        return $broadcast->views()->whereIn('user_id', $this->targetUsers($broadcast)->select('id'))->count();
    }

    /** @return Collection<int, Broadcast> broadcasts that may be finished: expired, or shown once */
    public function pruneCandidates(): Collection
    {
        return $this->query()
            ->where(fn (Builder $q) => $q
                ->where('expires_at', '<=', now())
                ->orWhere('display_mode', Broadcast::MODE_ONCE))
            ->get();
    }

    /** @return SupportCollection<string, int> image paths still used by a broadcast, as keys */
    public function referencedImagePaths(): SupportCollection
    {
        return $this->query()->whereNotNull('image_path')->pluck('image_path')->flip();
    }
}
