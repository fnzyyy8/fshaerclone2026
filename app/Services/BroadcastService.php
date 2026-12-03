<?php

namespace App\Services;

use App\Models\Broadcast;
use App\Models\BroadcastView;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class BroadcastService
{
    /** Upload files younger than this are never treated as orphans (an upload may be in progress). */
    private const ORPHAN_GRACE_SECONDS = 3600;

    /**
     * @param  array{title?: ?string, message?: ?string, display_mode: string, audience: string, expires_at: \DateTimeInterface, recipients?: array<int>}  $data
     */
    public function create(array $data, ?UploadedFile $image, User $creator): Broadcast
    {
        $imagePath = $image?->store(Broadcast::IMAGE_DIR, Broadcast::IMAGE_DISK);

        try {
            return DB::transaction(function () use ($data, $imagePath, $creator) {
                $broadcast = Broadcast::create([
                    'title' => $data['title'] ?? null,
                    'message' => $data['message'] ?? null,
                    'image_path' => $imagePath ?: null,
                    'display_mode' => $data['display_mode'],
                    'audience' => $data['audience'],
                    'expires_at' => $data['expires_at'],
                    'created_by' => $creator->id,
                ]);

                if ($broadcast->audience === Broadcast::AUDIENCE_SELECTED) {
                    $broadcast->recipients()->sync(array_unique($data['recipients'] ?? []));
                }

                return $broadcast;
            });
        } catch (\Throwable $e) {
            if ($imagePath) {
                Storage::disk(Broadcast::IMAGE_DISK)->delete($imagePath);
            }
            throw $e;
        }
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

        return Broadcast::query()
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

    /** Record that the user closed the popup; deletes the broadcast if that was the last one needed. */
    public function markSeen(Broadcast $broadcast, User $user): bool
    {
        $addressed = Broadcast::query()->whereKey($broadcast->id)->active()->forUser($user)->exists();
        if (! $addressed) {
            return false;
        }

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

        $this->deleteIfComplete($broadcast);

        return true;
    }

    /** Active users the broadcast is addressed to. */
    public function targetUsers(Broadcast $broadcast): Builder
    {
        $query = User::query()->where('is_active', true);

        if ($broadcast->audience === Broadcast::AUDIENCE_SELECTED) {
            $query->whereIn('id', $broadcast->recipients()->select('users.id'));
        }

        return $query;
    }

    /** @return array{target: int, seen: int} */
    public function progress(Broadcast $broadcast): array
    {
        $target = $this->targetUsers($broadcast)->count();
        $seen = $broadcast->views()->whereIn('user_id', $this->targetUsers($broadcast)->select('id'))->count();

        return ['target' => $target, 'seen' => min($seen, $target)];
    }

    /** Expired, or shown once to every active recipient. */
    public function isComplete(Broadcast $broadcast): bool
    {
        if ($broadcast->expires_at->isPast()) {
            return true;
        }

        if (! $broadcast->isOnce()) {
            return false;
        }

        ['target' => $target, 'seen' => $seen] = $this->progress($broadcast);

        return $seen >= $target;
    }

    public function deleteIfComplete(Broadcast $broadcast): bool
    {
        if (! $this->isComplete($broadcast)) {
            return false;
        }

        $this->delete($broadcast);

        return true;
    }

    /** Removes the broadcast, its recipients and views (FK cascade) and its image file. */
    public function delete(Broadcast $broadcast): void
    {
        $imagePath = $broadcast->image_path;

        $broadcast->delete();

        if ($imagePath) {
            Storage::disk(Broadcast::IMAGE_DISK)->delete($imagePath);
        }
    }

    /**
     * Deletes every finished broadcast and any image file no broadcast points to.
     *
     * @return array{broadcasts: int, files: int}
     */
    public function prune(): array
    {
        $deleted = 0;

        $candidates = Broadcast::query()
            ->where(fn (Builder $q) => $q
                ->where('expires_at', '<=', now())
                ->orWhere('display_mode', Broadcast::MODE_ONCE))
            ->get();

        foreach ($candidates as $broadcast) {
            if ($this->deleteIfComplete($broadcast)) {
                $deleted++;
            }
        }

        return ['broadcasts' => $deleted, 'files' => $this->deleteOrphanImages()];
    }

    private function deleteOrphanImages(): int
    {
        $disk = Storage::disk(Broadcast::IMAGE_DISK);
        $referenced = Broadcast::query()->whereNotNull('image_path')->pluck('image_path')->flip();
        $cutoff = now()->subSeconds(self::ORPHAN_GRACE_SECONDS)->getTimestamp();
        $removed = 0;

        foreach ($disk->files(Broadcast::IMAGE_DIR) as $file) {
            if ($referenced->has($file) || $disk->lastModified($file) > $cutoff) {
                continue;
            }

            $disk->delete($file);
            $removed++;
        }

        return $removed;
    }
}
