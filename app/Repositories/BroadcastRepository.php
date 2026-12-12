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

    /**
     * Broadcasts on the Broadcasting page, newest first, with the creator, the projects and
     * the number of picked recipients. Super admin: all; admin: see Broadcast::scopeManageableBy().
     *
     * @return Collection<int, Broadcast>
     */
    public function adminList(User $viewer): Collection
    {
        return $this->query()
            ->manageableBy($viewer)
            ->with(['creator:id,name,full_name', 'projects:id,nama_proyek'])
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

    /** The viewer may see and delete it on the Broadcasting page. */
    public function isManageableBy(Broadcast $broadcast, User $viewer): bool
    {
        return $this->query()->whereKey($broadcast->id)->manageableBy($viewer)->exists();
    }

    /** Not expired and addressed to the user (everyone's, their project's, or one they were picked for). */
    public function isActiveFor(Broadcast $broadcast, User $user): bool
    {
        return $this->query()->whereKey($broadcast->id)->active()->forUser($user)->exists();
    }

    /** @param  array<int>  $userIds */
    public function syncRecipients(Broadcast $broadcast, array $userIds): void
    {
        $broadcast->recipients()->sync(array_unique($userIds));
    }

    /** @param  array<int>  $projectIds */
    public function syncProjects(Broadcast $broadcast, array $projectIds): void
    {
        $broadcast->projects()->sync(array_unique($projectIds));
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

        // Members read now, so accounts added to the project later are counted too.
        if ($broadcast->audience === Broadcast::AUDIENCE_PROJECTS) {
            $query->whereIn('id', DB::table('project_user')
                ->whereIn('project_id', DB::table('broadcast_projects')->where('broadcast_id', $broadcast->id)->select('project_id'))
                ->select('user_id'));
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
