<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\InputModules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Token login for the mobile app (Laravel Sanctum personal access tokens).
 * The web app keeps its own session login in Web\AuthController.
 */
class AuthController extends Controller
{
    /** Token lifetime; the app logs in again once it lapses. */
    public const TOKEN_TTL_DAYS = 30;

    public function login(Request $request): JsonResponse
    {
        $v = Validator::make($request->all(), [
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:100'],
        ]);

        if ($v->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Data yang dimasukkan tidak valid',
                'errors' => $v->errors(),
            ], 422);
        }

        $user = User::where('username', $request->input('username'))->first();

        // One message for unknown user and wrong password, so the API does not
        // reveal which usernames exist.
        if (! $user || ! Hash::check($request->input('password'), $user->password)) {
            Log::warning('Failed API login attempt', [
                'username' => $request->input('username'),
                'ip' => $request->ip(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Username atau password salah',
            ], 401);
        }

        if (! $user->is_active || $user->userRoles()->doesntExist()) {
            return response()->json([
                'success' => false,
                'message' => 'Akun Anda tidak aktif atau tidak memiliki hak akses yang valid.',
            ], 403);
        }

        $token = $user->createToken(
            $request->input('device_name'),
            ['*'],
            now()->addDays(self::TOKEN_TTL_DAYS)
        );

        $user->forceFill(['last_login' => now()])->save();

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil',
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            'user' => $this->userPayload($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->userPayload($request->user()),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil',
        ]);
    }

    private function userPayload(User $user): array
    {
        $roles = $user->getAllActiveRoles();
        $isSuperAdmin = in_array('super_admin', $roles, true);
        $has = fn (array $allowed) => $isSuperAdmin || array_intersect($allowed, $roles) !== [];

        return [
            'id' => $user->id,
            'name' => $user->name,
            'full_name' => $user->full_name,
            'username' => $user->username,
            'email' => $user->email,
            'role' => $user->role,
            'active_roles' => $roles,
            'last_login' => $user->last_login?->toIso8601String(),
            // Which screens the app should show; the server still checks every request.
            'permissions' => [
                'customers_view' => $has(['sk', 'sr', 'gas_in', 'cgp', 'admin', 'tracer', 'customer_inputer']),
                'customers_create' => $has(['admin', 'tracer', 'customer_inputer']),
                'sk' => $has(['sk', 'tracer', 'admin']),
                'sr' => $has(['sr', 'tracer', 'admin']),
                'gas_in' => $has(['gas_in', 'tracer', 'admin']),
            ],
            // Same cards as the web "Pilih Modul" page; mobile=false means web-only for now.
            'modules' => InputModules::for($user),
            'projects' => $user->accessibleProjects()
                ->map(fn ($p) => ['id' => $p->id, 'nama_proyek' => $p->nama_proyek])
                ->values(),
        ];
    }
}
