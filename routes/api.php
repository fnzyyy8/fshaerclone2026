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

use App\Http\Controllers\Api\ModuleController;
use App\Http\Controllers\Api\V1\AppVersionController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BaTemplateController;
use App\Http\Controllers\Api\V1\BroadcastController;
use App\Http\Controllers\Api\V1\ClientErrorController;
use App\Http\Controllers\Api\V1\CustomerLocationController;
use App\Http\Controllers\Api\V1\ProfileSignatureController;
use App\Http\Controllers\Api\V1\ProjectController;
use App\Http\Controllers\Api\V1\PushTokenController;
use App\Http\Controllers\Api\V1\TaskController;
use App\Http\Controllers\Web\BaSignatureController;
use App\Http\Controllers\Web\CalonPelangganController;
use App\Http\Controllers\Web\GasInDataController;
use App\Http\Controllers\Web\SkDataController;
use App\Http\Controllers\Web\SrDataController;
use App\Http\Middleware\HandleIdempotencyKey;
use Illuminate\Broadcasting\BroadcastController as ChannelAuthController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function () {

    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('auth.login');

    // Error reports from the app, also before sign-in (written to the `mobile` log).
    Route::post('/client-errors', [ClientErrorController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('client-errors.store');

    Route::get('/app-version', AppVersionController::class)
        ->middleware('throttle:60,1,app-version')
        ->name('app-version');

    Route::middleware(['auth:sanctum', 'api.active', 'throttle:120,1', HandleIdempotencyKey::class])->group(function () {

        Route::get('/auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        // Push notifications: the app registers this phone after sign-in and removes it before logout.
        Route::post('/push-tokens', [PushTokenController::class, 'store'])->name('push-tokens.store');
        Route::delete('/push-tokens', [PushTokenController::class, 'destroy'])->name('push-tokens.destroy');
        Route::post('/broadcasting/auth', [ChannelAuthController::class, 'authenticate'])->name('broadcasting.auth');

        // Broadcast popups (active announcements from the super admin)
        Route::prefix('broadcasts')->name('broadcasts.')->group(function () {
            Route::get('/', [BroadcastController::class, 'index'])->name('index');
            Route::post('/{broadcast}/seen', [BroadcastController::class, 'seen'])
                ->whereNumber('broadcast')->name('seen');
            Route::get('/{broadcast}/image', [BroadcastController::class, 'image'])
                ->whereNumber('broadcast')->name('image');
        });

        // The account's own signature (My Profile), used to sign Tugas Anda documents
        Route::prefix('profile/signature')->name('profile.signature.')->group(function () {
            Route::get('/', [ProfileSignatureController::class, 'show'])->name('show');
            Route::post('/', [ProfileSignatureController::class, 'store'])->name('store');
            Route::delete('/', [ProfileSignatureController::class, 'destroy'])->name('destroy');
        });

        // Tugas Anda: BA documents the user signs as "Dibuat oleh" / "Pelaksana Tugas"
        Route::prefix('tasks')->name('tasks.')->middleware('officer.tasks')->group(function () {
            Route::get('/', [TaskController::class, 'index'])->name('index');
            Route::post('/sign', [TaskController::class, 'sign'])->name('sign');
            Route::get('/{customer}/{baType}/preview', [TaskController::class, 'preview'])
                ->where('baType', '[a-z_]+')
                ->name('preview');
        });

        // BA templates kept on the phone for the offline preview (base PDF + placeholder positions)
        Route::prefix('ba-templates')->name('ba-templates.')->group(function () {
            Route::get('/', [BaTemplateController::class, 'index'])->name('index');
            Route::get('/{template}/base', [BaTemplateController::class, 'base'])->whereNumber('template')->name('base');
            Route::get('/{template}/fields', [BaTemplateController::class, 'fields'])->whereNumber('template')->name('fields');
        });

        // BA signatures of a customer: same controller and rules as the web (/signatures).
        // Who may sign which BA follows the user's document types (authorizeBaType); cancelling stays web-only.
        Route::prefix('signatures')->name('signatures.')->group(function () {
            Route::get('/{customer}', [BaSignatureController::class, 'index'])->name('index');
            // Values for the offline BA preview on the phone (BaTemplateController).
            Route::get('/{customer}/ba-data', [BaTemplateController::class, 'customerData'])->name('ba-data');
            Route::post('/{customer}/{baType}', [BaSignatureController::class, 'store'])
                ->where('baType', '[a-z_]+')->name('store');
            Route::get('/{customer}/{baType}/preview', [BaSignatureController::class, 'preview'])
                ->where('baType', '[a-z_]+')->name('preview');
        });

        // Projects: list and region tree for everyone, changes for super admins
        Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
        Route::get('/projects/{project}/regions', [ProjectController::class, 'regions'])
            ->whereNumber('project')
            ->name('projects.regions');
        Route::middleware('role:super_admin')->group(function () {
            Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');
            Route::get('/projects/{project}', [ProjectController::class, 'show'])
                ->whereNumber('project')->name('projects.show');
            Route::put('/projects/{project}', [ProjectController::class, 'update'])
                ->whereNumber('project')->name('projects.update');
            Route::delete('/projects/{project}', [ProjectController::class, 'destroy'])
                ->whereNumber('project')->name('projects.destroy');
        });

        // Form helpers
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

            // GPS position from the SK / SR / Gas In form (CustomerLocationController).
            Route::put('/{reffId}/location', [CustomerLocationController::class, 'update'])
                ->middleware('role:sk,sr,gas_in,cgp,admin,super_admin,tracer,customer_inputer')
                ->where('reffId', '[A-Za-z0-9\-]+')
                ->name('location');

            // Same roles as the web: edit + validate/reject for admin, tracer and super admin.
            Route::middleware('role:admin,tracer,super_admin')->group(function () {
                Route::put('/{reffId}', [CalonPelangganController::class, 'update'])
                    ->where('reffId', '[A-Za-z0-9\-]+')
                    ->name('update');
                Route::post('/{reffId}/validate', [CalonPelangganController::class, 'validateCustomer'])
                    ->where('reffId', '[A-Za-z0-9\-]+')
                    ->name('validate');
                Route::post('/{reffId}/reject', [CalonPelangganController::class, 'rejectCustomer'])
                    ->where('reffId', '[A-Za-z0-9\-]+')
                    ->name('reject');
            });

            // Deleting removes the customer's SK/SR/Gas In data too: admin and super admin only.
            Route::delete('/{reffId}', [CalonPelangganController::class, 'destroy'])
                ->middleware('role:admin,super_admin')
                ->where('reffId', '[A-Za-z0-9\-]+')
                ->name('destroy');
        });

        //        Route::prefix('sk')->name('sk.')->group(function () {
        //            Route::middleware('role:sk,admin,super_admin')->group(function () {
        //                Route::get('/', SkDataController::class)->name('index');
        //
        //            });
        //        });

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
                    // Light list for the app (the web index above sends every photo of every row).
                    Route::get('/list', [ModuleController::class, 'index'])->name('list');
                    Route::post('/', [$controller, 'store'])
                        ->middleware("customer.validated:{$validatedModule}")
                        ->name('store');
                    Route::get('/by-reff/{reffId}', [ModuleController::class, 'byReff'])
                        ->where('reffId', '[A-Za-z0-9\-]+')
                        ->name('by-reff');

                    Route::get("/{{$param}}", [$controller, 'show'])->whereNumber($param)->name('show');
                    // App edit pages: header, materials and uploaded photos in the app's shape.
                    Route::get("/{{$param}}/detail", [ModuleController::class, 'detail'])->whereNumber($param)->name('detail');
                    Route::put("/{{$param}}", [$controller, 'update'])->whereNumber($param)->name('update');
                    // Super admin only, once the documentation is cancelled; also removes the photo folders on disk.
                    Route::delete("/{{$param}}", [$controller, 'destroy'])->whereNumber($param)
                        ->middleware('role:super_admin')->name('destroy');
                    Route::post("/{{$param}}/photos", [$controller, 'uploadAndValidate'])
                        ->whereNumber($param)->name('photos.upload');
                    // Remove one uploaded photo (app edit pages): super admin only.
                    Route::delete("/{{$param}}/photos/{slot}", [ModuleController::class, 'deletePhoto'])
                        ->whereNumber($param)->where('slot', '[A-Za-z0-9_]+')
                        ->middleware('role:super_admin')->name('photos.delete');
                    Route::post("/{{$param}}/photos/draft", [$controller, 'uploadDraft'])
                        ->whereNumber($param)->name('photos.draft');
                    // Send the draft photos for review once every required photo is there (app edit pages).
                    Route::post("/{{$param}}/submit", [ModuleController::class, 'submit'])
                        ->whereNumber($param)->name('submit');
                    Route::get("/{{$param}}/ready-status", [$controller, 'readyStatus'])
                        ->whereNumber($param)->name('ready-status');
                    Route::get("/{{$param}}/rejection-details", [$controller, 'getRejectionDetails'])
                        ->whereNumber($param)->name('rejection-details');
                });
        }
    });
});
