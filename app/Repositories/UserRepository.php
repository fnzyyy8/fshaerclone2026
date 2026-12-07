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

    /** @return Collection<int, User> active accounts for a "pick users" field, by name */
    public function activeForPicker(): Collection
    {
        return $this->query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'full_name', 'username']);
    }
}
