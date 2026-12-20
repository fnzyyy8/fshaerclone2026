<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\User;
use App\Models\UserRole;
use Laravel\Socialite\Two\User as SsoUser;

class SsoService extends BaseService
{
    /**@throws BusinessException 403 no active local account, or no role in this app */
    public function login(SsoUser $ssoUser): User
    {
        $roles = $this->roles($ssoUser);
        $user = $this->findUser($ssoUser);

        if (! $user?->is_active || $roles === []) {
            throw new BusinessException('Akun tidak aktif atau belum diberi akses ke JARS.', 403);
        }

        return $this->transaction(function () use ($user, $ssoUser, $roles): User {
            $user->forceFill(['sso_id' => $ssoUser->getId(), 'last_login' => now()])->save();

            if (array_diff($roles, $user->getAllActiveRoles()) || array_diff($user->getAllActiveRoles(), $roles)) {
                $user->syncRoles($roles);
            }

            return $user;
        });
    }

    private function findUser(SsoUser $ssoUser): ?User
    {
        $linked = User::where('sso_id', $ssoUser->getId())->first();

        if ($linked || ($ssoUser->getRaw()['email_verified'] ?? false) !== true) {
            return $linked;
        }

        return User::whereNull('sso_id')->where('email', $ssoUser->getEmail())->first();
    }

    /**@return list<string> */
    private function roles(SsoUser $ssoUser): array
    {
        return array_values(array_intersect(UserRole::AVAILABLE_ROLES, $ssoUser->getRaw()['roles'] ?? []));
    }
}
