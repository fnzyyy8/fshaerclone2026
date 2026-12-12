<?php

namespace App\Repositories;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/** @extends BaseRepository<User> */
class UserRepository extends BaseRepository
{
    public function __construct(User $model)
    {
        parent::__construct($model);
    }

    /**
     * Active accounts for the broadcast recipient picker, with their project ids so the
     * form can filter by project. $projectIds limits the list to members of those projects
     * (an admin's own projects); null lists every active account (super admin).
     *
     * @param  array<int>|null  $projectIds
     * @return Collection<int, User>
     */
    public function activeForBroadcastPicker(?array $projectIds): Collection
    {
        return $this->query()
            ->where('is_active', true)
            ->when($projectIds !== null, fn ($q) => $q->whereHas(
                'projects',
                fn ($project) => $project->whereIn('projects.id', $projectIds),
            ))
            ->with('projects:id')
            ->orderBy('name')
            ->get(['id', 'name', 'full_name', 'username']);
    }
}
