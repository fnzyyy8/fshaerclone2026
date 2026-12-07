<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\NewAccessToken;

/**
 * Token login for the mobile app (Laravel Sanctum personal access tokens).
 * The web app keeps its own session login in Web\AuthController.
 */
class AuthService extends BaseService
{
    /** Token lifetime; the app logs in again once it lapses. */
    public const TOKEN_TTL_DAYS = 30;

    /**
     * @return array{user: User, token: NewAccessToken}
     *
     * @throws BusinessException 401 wrong username/password, 403 inactive or roleless account
     */
    public function login(string $username, string $password, string $deviceName, ?string $ip = null): array
    {
        $user = User::where('username', $username)->first();

        // One message for unknown user and wrong password, so the API does not reveal which usernames exist.
        if (! $user || ! Hash::check($password, $user->password)) {
            Log::warning('Failed API login attempt', ['username' => $username, 'ip' => $ip]);

            throw new BusinessException('Username atau password salah', 401);
        }

        if (! $user->is_active || $user->userRoles()->doesntExist()) {
            throw new BusinessException('Akun Anda tidak aktif atau tidak memiliki hak akses yang valid.', 403);
        }

        $token = $user->createToken($deviceName, ['*'], now()->addDays(self::TOKEN_TTL_DAYS));
        $user->forceFill(['last_login' => now()])->save();

        return ['user' => $user, 'token' => $token];
    }

    /** Revokes only the token used for this request (other devices stay signed in). */
    public function logout(User $user): void
    {
        $user->currentAccessToken()?->delete();
    }
}
