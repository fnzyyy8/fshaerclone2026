<?php

use App\Exceptions\BusinessException;
use App\Http\Middleware\AergasRoleMiddleware;
use App\Http\Middleware\CheckCustomerValidated;
use App\Http\Middleware\CheckRole;
use App\Http\Middleware\EnsureApiUserIsActive;
use App\Http\Middleware\EnsureUserHasOfficerTasks;
use App\Http\Middleware\EnsureUserIsActiveAndHasRole;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\HandleInertiaRequests;
use App\Support\Http\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Sentry\Laravel\Integration;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

// Set PHP execution time limits
ini_set('max_execution_time', '1500');
ini_set('max_input_time', '1500');

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        // Mobile app API: always answer in JSON, never a view or redirect.
        $middleware->api(prepend: [
            ForceJsonResponse::class,
        ]);

        $middleware->web(append: HandleInertiaRequests::class);

        $middleware->alias([
            'api.active' => EnsureApiUserIsActive::class,
            // 'role' => AergasRoleMiddleware::class,
            'role' => CheckRole::class,
            'customer.validated' => CheckCustomerValidated::class,
            'user.active' => EnsureUserIsActiveAndHasRole::class,
            'officer.tasks' => EnsureUserHasOfficerTasks::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Report unhandled exceptions to Sentry. Does nothing while SENTRY_LARAVEL_DSN is empty.
        Integration::handles($exceptions);

        // JSON clients: the mobile API (/api/*) and fetch/axios calls from Vue that are not Inertia visits.
        // Returning null leaves the exception to Laravel (error page, redirect, Inertia form errors).
        $wantsJson = fn (Request $request): bool => $request->is('api/*')
            || ($request->expectsJson() && ! $request->inertia());

        $exceptions->render(fn (ValidationException $e, Request $request) => $wantsJson($request)
            ? ApiResponse::error($e->getMessage(), $e->status, $e->errors())
            : null);

        $exceptions->render(fn (BusinessException $e, Request $request) => $wantsJson($request)
            ? ApiResponse::error($e->getMessage(), $e->status())
            : back()->withInput()->with('error', $e->getMessage()));

        $exceptions->render(fn (AuthenticationException $e, Request $request) => $wantsJson($request)
            ? ApiResponse::error('Sesi berakhir, silakan login kembali.', 401)
            : null);

        $exceptions->render(fn (HttpExceptionInterface $e, Request $request) => $wantsJson($request)
            ? ApiResponse::fromHttpException($e)
            : null);

        // Anything unexpected: a generic message; details stay in the log (and on screen when APP_DEBUG=true).
        $exceptions->render(fn (Throwable $e, Request $request) => $wantsJson($request)
            && ! config('app.debug')
            && ! $e instanceof HttpResponseException
            ? ApiResponse::error('Terjadi kesalahan pada server.', 500)
            : null);
    })->create();
