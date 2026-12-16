<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Tugas Anda" (officer BA signing, web /tugas-anda and API /api/v1/tasks) is not for
 * CGP reviewers: see User::hasOfficerTasks().
 */
class EnsureUserHasOfficerTasks
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->hasOfficerTasks(), 403, 'Tugas Anda tidak tersedia untuk akun CGP.');

        return $next($request);
    }
}
