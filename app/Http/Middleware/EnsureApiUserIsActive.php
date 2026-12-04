<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * API counterpart of EnsureUserIsActiveAndHasRole: a token whose user was
 * deactivated or lost every role stops working at once and is revoked.
 */
class EnsureApiUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->is_active || $user->userRoles()->doesntExist()) {
            $user?->currentAccessToken()?->delete();

            return response()->json([
                'success' => false,
                'message' => 'Akun Anda tidak aktif atau tidak memiliki hak akses yang valid.',
            ], 403);
        }

        return $next($request);
    }
}
