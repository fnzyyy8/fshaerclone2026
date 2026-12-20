<?php

namespace App\Http\Controllers\Web;

use App\Exceptions\BusinessException;
use App\Services\SsoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SsoRedirect;
use Throwable;

class SsoController extends WebController
{
    public function __construct(private readonly SsoService $sso) {}

    public function redirect(): SsoRedirect
    {
        return Socialite::driver('keycloak')->enablePKCE()->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        try {
            $ssoUser = Socialite::driver('keycloak')->enablePKCE()->user();
            $user = $this->sso->login($ssoUser);
        } catch (BusinessException $e) {
            return redirect()->route('login')->with('error', $e->getMessage());
        } catch (Throwable $e) {
            Log::warning('SSO Login Failed', ['exception' => $e::class, 'ip' => $request->ip()]);

            return redirect()->route('login')->with('error', 'Login SSO gagal. Silahkan coba lagi.');
        }

        Auth::login($user);
        $request->session()->put('sso_id_token', $ssoUser->accessTokenResponseBody['id_token'] ?? null);

        return redirect(AuthController::resolveHomeUrlFor($user));
    }
}
