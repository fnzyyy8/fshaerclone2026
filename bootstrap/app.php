<?php

use App\Http\Middleware\AergasRoleMiddleware;
use App\Http\Middleware\CheckCustomerValidated;
use App\Http\Middleware\CheckRole;
use App\Http\Middleware\EnsureApiUserIsActive;
use App\Http\Middleware\EnsureUserIsActiveAndHasRole;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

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
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
