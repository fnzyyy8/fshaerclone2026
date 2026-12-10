<?php

namespace App\Repositories;

use App\Models\PushToken;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** @extends BaseRepository<PushToken> */
class PushTokenRepository extends BaseRepository
{
    public function __construct(PushToken $model)
    {
        parent::__construct($model);
    }

    /** Saves the token for the user; a token already stored for another account moves to this one. */
    public function register(User $user, string $token, ?string $platform): PushToken
    {
        return $this->query()->updateOrCreate(
            ['token' => $token],
            ['user_id' => $user->id, 'platform' => $platform],
        );
    }

    /** Removes the token only when it belongs to the user. */
    public function removeForUser(User $user, string $token): void
    {
        $this->query()->where('user_id', $user->id)->where('token', $token)->delete();
    }

    /**
     * @param  Builder<User>  $users
     * @return Collection<int, string> distinct tokens of the given users
     */
    public function tokensFor(Builder $users): Collection
    {
        return $this->query()
            ->whereIn('user_id', $users->select('users.id'))
            ->distinct()
            ->pluck('token');
    }

    /** @param  array<int, string>  $tokens */
    public function deleteTokens(array $tokens): void
    {
        if ($tokens) {
            $this->query()->whereIn('token', $tokens)->delete();
        }
    }
}
