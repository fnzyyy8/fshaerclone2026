<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Makes every /api request ask for JSON, so the shared web controllers and
 * middleware (role, customer.validated, auth) answer with JSON instead of a
 * view or a redirect, even when the mobile client forgets the Accept header.
 */
class ForceJsonResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');

        return $next($request);
    }
}
