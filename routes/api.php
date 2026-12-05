<?php

/*
|--------------------------------------------------------------------------
| Mobile app API (React Native), served under /api/v1
|--------------------------------------------------------------------------
| Auth: Sanctum bearer token from POST /api/v1/auth/login.
| Every request is answered in JSON (ForceJsonResponse, see bootstrap/app.php).
|
| Customer and SK / SR / Gas In endpoints reuse the Web controllers and the
| same role / customer.validated middleware as the web routes, so validation,
| project scoping, photo storage and status rules are shared with the web app.
| Approval, PDF and admin actions stay web-only.
*/

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BroadcastController as ApiBroadcastController;
use App\Http\Controllers\Api\ModuleController;
use App\Http\Controllers\Web\BroadcastController;
use App\Http\Controllers\Web\CalonPelangganController;
use App\Http\Controllers\Web\GasInDataController;
use App\Http\Controllers\Web\ProjectController;
use App\Http\Controllers\Web\SkDataController;
use App\Http\Controllers\Web\SrDataController;
use Illuminate\Broadcasting\BroadcastController as ChannelAuthController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function () {

    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('auth.login');

    Route::middleware(['auth:sanctum', 'api.active', 'throttle:120,1'])->group(function () {

        Route::get('/auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::post('/broadcasting/auth', [ChannelAuthController::class, 'authenticate'])->name('broadcasting.auth');

        // Broadcast popups (active announcements from the super admin)
        Route::prefix('broadcasts')->name('broadcasts.')->group(function () {
            Route::get('/', [ApiBroadcastController::class, 'index'])->name('index');
            Route::post('/{broadcast}/seen', [BroadcastController::class, 'seen'])
                ->whereNumber('broadcast')->name('seen');
            Route::get('/{broadcast}/image', [BroadcastController::class, 'image'])
                ->whereNumber('broadcast')->name('image');
        });

        // Form helpers
        Route::get('/projects', [ModuleController::class, 'projects'])->name('projects.index');
        Route::get('/projects/{project}/regions', [ProjectController::class, 'regionsJson'])
            ->whereNumber('project')
            ->name('projects.regions');
        Route::get('/modules/{module}/form', [ModuleController::class, 'form'])
            ->whereIn('module', ['sk', 'sr', 'gas-in'])
            ->name('modules.form');

        // ---------------- Calon pelanggan ----------------
        Route::prefix('customers')->name('customers.')->group(function () {
            Route::middleware('role:sk,sr,gas_in,cgp,admin,super_admin,tracer,customer_inputer')->group(function () {
                Route::get('/', [CalonPelangganController::class, 'index'])->name('index');
                Route::get('/validate-reff/{reffId}', [CalonPelangganController::class, 'validateReff'])
                    ->where('reffId', '[A-Za-z0-9\-]+')
                    ->name('validate-reff');
                Route::get('/{reffId}', [CalonPelangganController::class, 'show'])
                    ->where('reffId', '[A-Za-z0-9\-]+')
                    ->name('show');
            });

            Route::post('/', [CalonPelangganController::class, 'store'])
                ->middleware('role:admin,tracer,super_admin,customer_inputer')
                ->name('store');
        });

        // ---------------- SK / SR / Gas In ----------------
        $modules = [
            // slug     route param  controller                  role                    validated-module
            ['sk', 'sk', SkDataController::class, 'sk', 'sk'],
            ['sr', 'sr', SrDataController::class, 'sr', 'sr'],
            ['gas-in', 'gasIn', GasInDataController::class, 'gas_in', 'gas_in'],
        ];

        foreach ($modules as [$slug, $param, $controller, $role, $validatedModule]) {
            Route::prefix($slug)
                ->name("{$slug}.")
                ->middleware("role:{$role},tracer,admin,super_admin")
                ->group(function () use ($param, $controller, $validatedModule) {
                    Route::get('/', [$controller, 'index'])->name('index');
                    Route::post('/', [$controller, 'store'])
                        ->middleware("customer.validated:{$validatedModule}")
                        ->name('store');
                    Route::get('/by-reff/{reffId}', [ModuleController::class, 'byReff'])
                        ->where('reffId', '[A-Za-z0-9\-]+')
                        ->name('by-reff');

                    // AI pre-check of a photo before it is uploaded (does not store it)
                    Route::post('/photos/precheck', [$controller, 'precheckGeneric'])->name('photos.precheck');

                    Route::get("/{{$param}}", [$controller, 'show'])->whereNumber($param)->name('show');
                    Route::put("/{{$param}}", [$controller, 'update'])->whereNumber($param)->name('update');
                    Route::post("/{{$param}}/photos", [$controller, 'uploadAndValidate'])
                        ->whereNumber($param)->name('photos.upload');
                    Route::post("/{{$param}}/photos/draft", [$controller, 'uploadDraft'])
                        ->whereNumber($param)->name('photos.draft');
                    Route::get("/{{$param}}/ready-status", [$controller, 'readyStatus'])
                        ->whereNumber($param)->name('ready-status');
                    Route::get("/{{$param}}/rejection-details", [$controller, 'getRejectionDetails'])
                        ->whereNumber($param)->name('rejection-details');
                });
        }
    });
});
