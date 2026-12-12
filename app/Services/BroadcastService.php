<?php

namespace App\Services;

use App\Jobs\SendBroadcastPush;
use App\Models\Broadcast;
use App\Models\Project;
use App\Models\User;
use App\Repositories\BroadcastRepository;
use App\Repositories\UserRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Storage;

class BroadcastService extends BaseService
{
    /** Upload files younger than this are never treated as orphans (an upload may be in progress). */
    private const ORPHAN_GRACE_SECONDS = 3600;

    public function __construct(
        private readonly BroadcastRepository $broadcasts,
        private readonly UserRepository $users,
    ) {}

    /** @return Collection<int, Broadcast> broadcasts the viewer may see on the Broadcasting page, newest first */
    public function adminList(User $viewer): Collection
    {
        return $this->broadcasts->adminList($viewer);
    }

    /** @return Collection<int, User> active accounts the sender can address: everyone for a super admin, members of their projects for an admin */
    public function recipientOptions(User $sender): Collection
    {
        return $this->users->activeForBroadcastPicker($sender->isSuperAdmin() ? null : $sender->getProjectIds());
    }

    /** @return SupportCollection<int, Project> active projects the sender can address */
    public function projectOptions(User $sender): SupportCollection
    {
        return $sender->accessibleProjects()->where('is_active', true)->values();
    }

    /** The viewer may see and delete it: super admin always, admin per Broadcast::scopeManageableBy(). */
    public function canManage(Broadcast $broadcast, User $viewer): bool
    {
        return $this->broadcasts->isManageableBy($broadcast, $viewer);
    }

    /**
     * @param  array{title?: ?string, message?: ?string, display_mode: string, audience: string, duration: string, expires_at?: ?string, recipients?: array<int>, project_ids?: array<int>, send_push?: ?bool}  $data
     */
    public function create(array $data, ?UploadedFile $image, User $creator): Broadcast
    {
        $expiresAt = $this->resolveExpiry($data['duration'], $data['expires_at'] ?? null);
        $imagePath = $image?->store(Broadcast::IMAGE_DIR, Broadcast::IMAGE_DISK);

        try {
            $broadcast = $this->transaction(function () use ($data, $expiresAt, $imagePath, $creator) {
                $broadcast = $this->broadcasts->create([
                    'title' => $data['title'] ?? null,
                    'message' => $data['message'] ?? null,
                    'image_path' => $imagePath ?: null,
                    'display_mode' => $data['display_mode'],
                    'audience' => $data['audience'],
                    'expires_at' => $expiresAt,
                    'created_by' => $creator->id,
                ]);

                if ($broadcast->audience === Broadcast::AUDIENCE_SELECTED) {
                    $this->broadcasts->syncRecipients($broadcast, $data['recipients'] ?? []);
                }

                if ($broadcast->audience !== Broadcast::AUDIENCE_ALL) {
                    $this->broadcasts->syncProjects($broadcast, $data['project_ids'] ?? []);
                }

                return $broadcast;
            });
        } catch (\Throwable $e) {
            if ($imagePath) {
                Storage::disk(Broadcast::IMAGE_DISK)->delete($imagePath);
            }
            throw $e;
        }

        // Only when the sender asked for it: phones of the addressed users get a push
        // notification (queued, sent by the queue worker). Otherwise the popup shows on next open.
        if (! empty($data['send_push'])) {
            SendBroadcastPush::dispatch($broadcast->id);
        }

        return $broadcast;
    }

    /** End time from a duration key ('1h', '3d', ...) or, for 'custom', the WIB date typed in the form. */
    public function resolveExpiry(string $duration, ?string $customExpiresAt): Carbon
    {
        $minutes = Broadcast::DURATIONS[$duration]['minutes'];

        return $minutes === null
            ? Broadcast::parseCustomExpiry((string) $customExpiresAt)
            : now()->addMinutes($minutes);
    }

    /**
     * Broadcasts the user should see now, oldest first (once / every_login rules in the repository).
     *
     * @return Collection<int, Broadcast>
     */
    public function pendingFor(User $user): Collection
    {
        return $this->broadcasts->pendingFor($user);
    }

    /** Record that the user closed the popup; deletes the broadcast if that was the last one needed. */
    public function markSeen(Broadcast $broadcast, User $user): bool
    {
        if (! $this->broadcasts->isActiveFor($broadcast, $user)) {
            return false;
        }

        $this->broadcasts->recordView($broadcast, $user);
        $this->deleteIfComplete($broadcast);

        return true;
    }

    /**
     * Absolute path of the image file, when this user may load it: whoever can manage the
     * broadcast (Broadcasting page), others only while it is active and addressed to them.
     * Null otherwise.
     */
    public function imagePathFor(Broadcast $broadcast, User $user): ?string
    {
        $allowed = $this->canManage($broadcast, $user) || $this->broadcasts->isActiveFor($broadcast, $user);
        $disk = Storage::disk(Broadcast::IMAGE_DISK);

        if (! $allowed || ! $broadcast->image_path || ! $disk->exists($broadcast->image_path)) {
            return null;
        }

        return $disk->path($broadcast->image_path);
    }

    /** @return array{target: int, seen: int} */
    public function progress(Broadcast $broadcast): array
    {
        $target = $this->broadcasts->targetUsers($broadcast)->count();
        $seen = $this->broadcasts->seenCount($broadcast);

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

        $this->broadcasts->delete($broadcast);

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

        foreach ($this->broadcasts->pruneCandidates() as $broadcast) {
            if ($this->deleteIfComplete($broadcast)) {
                $deleted++;
            }
        }

        return ['broadcasts' => $deleted, 'files' => $this->deleteOrphanImages()];
    }

    private function deleteOrphanImages(): int
    {
        $disk = Storage::disk(Broadcast::IMAGE_DISK);
        $referenced = $this->broadcasts->referencedImagePaths();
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
