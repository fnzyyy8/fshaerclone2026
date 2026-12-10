<?php

namespace App\Services;

use App\Models\PushToken;
use App\Models\User;
use App\Repositories\PushTokenRepository;

/** Expo push tokens of the mobile app: which phones get notifications for which user. */
class PushTokenService extends BaseService
{
    public function __construct(private readonly PushTokenRepository $tokens) {}

    public function register(User $user, string $token, ?string $platform): PushToken
    {
        return $this->tokens->register($user, $token, $platform);
    }

    public function remove(User $user, string $token): void
    {
        $this->tokens->removeForUser($user, $token);
    }
}
