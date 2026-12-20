<?php

use App\Http\Controllers\PilotComparisonController;
use App\Http\Controllers\Web\AdminController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\BaSignatureController;
use App\Http\Controllers\Web\BaTemplateController;
use App\Http\Controllers\Web\BroadcastController;
use App\Http\Controllers\Web\CalonPelangganController;
use App\Http\Controllers\Web\CgpApprovalController;
use App\Http\Controllers\Web\CgpReviewController;
// use App\Http\Controllers\Web\CgpJalurApprovalController;
use App\Http\Controllers\Web\ComprehensiveReportController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\DriveConnectionController;
use App\Http\Controllers\Web\GasInController;
use App\Http\Controllers\Web\GasInDataController;
use App\Http\Controllers\Web\GoogleMapTilesController;
use App\Http\Controllers\Web\ImportController;
// use App\Http\Controllers\Web\HseDailyReportController;
use App\Http\Controllers\Web\IsometricDrawingController;
use App\Http\Controllers\Web\MapFeatureController;
// use App\Http\Controllers\Web\JalurClusterController;
// use App\Http\Controllers\Web\JalurController;
// use App\Http\Controllers\Web\JalurFittingTypeController;
// use App\Http\Controllers\Web\JalurJointController;
// use App\Http\Controllers\Web\JalurJointImportController;
// use App\Http\Controllers\Web\JalurJointNumberController;
// use App\Http\Controllers\Web\JalurKmzImportController;
// use App\Http\Controllers\Web\JalurLineNumberController;
// use App\Http\Controllers\Web\JalurLoweringController;
// use App\Http\Controllers\Web\JalurLoweringImportController;
// use App\Http\Controllers\Web\JalurMc0ImportController;
// use App\Http\Controllers\Web\JalurTestPackageController;
use App\Http\Controllers\Web\ModuleSelectorController;
use App\Http\Controllers\Web\NotificationController;
use App\Http\Controllers\Web\PdfViewController;
use App\Http\Controllers\Web\PhotoApprovalController;
use App\Http\Controllers\Web\ProjectController;
use App\Http\Controllers\Web\ReportDashboardController;
use App\Http\Controllers\Web\SkController;
use App\Http\Controllers\Web\SkDataController;
use App\Http\Controllers\Web\SrController;
use App\Http\Controllers\Web\SrDataController;
use App\Http\Controllers\Web\SsoController;
use App\Http\Controllers\Web\TracerApprovalController;
// use App\Http\Controllers\Web\TracerJalurApprovalController;
use App\Http\Controllers\Web\TracerReviewController;
use App\Http\Controllers\Web\UserSignatureController;
use App\Http\Controllers\Web\UserTaskController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Spatie\Health\Http\Controllers\HealthCheckResultsController;

Route::get('/', function () {
    return Auth::check()
        ? redirect(AuthController::resolveHomeUrlFor(Auth::user()))
        : redirect()->route('login');
});

// Monitoring: health check results (spatie/laravel-health), super admins only.
// /pulse and /log-viewer are registered by their packages (gates in AppServiceProvider).
Route::get('/health', HealthCheckResultsController::class)
    ->middleware(['auth', 'can:viewMonitoring'])
    ->name('health');

Route::pattern('id', '[0-9]+');
Route::get('/auth/check', [AuthController::class, 'check'])->name('auth.check');
Route::get('/csrf-token', function () {
    return response()->json(['token' => csrf_token()])
        ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
})->name('csrf.token');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login')->middleware('throttle:10,1');
    Route::post('/login', [AuthController::class, 'login'])->name('login.post');

    Route::middleware('throttle:30,1,sso')->prefix('auth/sso')->name('sso.')->group(function () {
        Route::get('/redirect', [SsoController::class, 'redirect'])->name('redirect');
        Route::get('/callback', [SsoController::class, 'callback'])->name('callback');
    });
});

Route::middleware(['auth', 'user.active'])->group(function () {
    // A PDF of this app in a new tab, with the JARS icon (PdfViewController).
    Route::get('/pdf-view', PdfViewController::class)->name('pdf-view');

    Route::get('/setup-tanda-tangan', [UserSignatureController::class, 'setup'])->name('signature.setup');
    Route::post('/setup-tanda-tangan/skip', [UserSignatureController::class, 'skipSetup'])->name('signature.setup.skip');
    Route::get('/pilih-modul', [ModuleSelectorController::class, 'index'])->name('module.selector');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/me', [AuthController::class, 'me'])->name('auth.me');

    // Inertia + Vue starter page (resources/js/domains/dev/pages/Welcome.vue), super admins only.
    Route::get('/vue', fn () => Inertia::render('dev/Welcome', [
        'laravelVersion' => app()->version(),
    ]))->middleware('can:viewMonitoring')->name('vue.welcome');

    // Gallery of the shared Vue components (resources/js/domains/dev/pages/ComponentGallery.vue), super admins only.
    Route::inertia('/vue/components', 'dev/ComponentGallery')
        ->middleware('can:viewMonitoring')
        ->name('vue.components');
    Route::put('/profile', [AuthController::class, 'updateProfile'])->name('profile.update');
    Route::post('/change-password', [AuthController::class, 'changePassword'])->name('password.change');

    // Personal Signature Module (My Profile)
    Route::prefix('profile/signature')->name('profile.signature.')->group(function () {
        Route::post('/', [UserSignatureController::class, 'store'])->name('store');
        Route::delete('/', [UserSignatureController::class, 'destroy'])->name('destroy');
        Route::get('/image', [UserSignatureController::class, 'image'])->name('image');
    });

    // Broadcast popups: every signed-in user can close one and load its image
    Route::prefix('broadcasts')->name('broadcasts.')->group(function () {
        Route::post('/{broadcast}/seen', [BroadcastController::class, 'seen'])->name('seen');
        Route::get('/{broadcast}/image', [BroadcastController::class, 'image'])->name('image');
    });

    // Tugas Anda Module (Officer Signing: Dibuat oleh & Pelaksana Tugas)
    // Not for CGP reviewers (User::hasOfficerTasks); the sidebar hides it for them too.
    Route::prefix('tugas-anda')->name('tasks.')->middleware('officer.tasks')->group(function () {
        Route::get('/', [UserTaskController::class, 'index'])->name('index');
        Route::post('/sign', [UserTaskController::class, 'sign'])->name('sign');
        Route::get('/preview/{customer}/{baType}', [UserTaskController::class, 'preview'])->name('preview');
        Route::delete('/{customer}/{baType}', [UserTaskController::class, 'revoke'])
            ->middleware('role:admin,super_admin')
            ->name('revoke');
    });

    // Reusable Berita Acara Signature Module (per pelanggan + per jenis BA)
    // Proyek Management (Super Admin only for CRUD; authorized users for SPK preview & regions JSON)
    Route::prefix('projects')->name('projects.')->group(function () {
        Route::middleware('role:super_admin')->group(function () {
            Route::get('/create', [ProjectController::class, 'create'])->name('create');
            Route::post('/', [ProjectController::class, 'store'])->name('store');
            Route::post('/storage/refresh', [ProjectController::class, 'refreshStorage'])->name('storage.refresh');
            Route::get('/{project}/edit', [ProjectController::class, 'edit'])->name('edit');

            // BA templates (Word) per SPK, on the project detail page.
            Route::put('/{project}', [ProjectController::class, 'update'])->name('update');
            Route::delete('/{project}', [ProjectController::class, 'destroy'])->name('destroy');
        });

        Route::middleware('role:super_admin,admin')->group(function () {
            Route::get('/', [ProjectController::class, 'index'])->name('index');
            Route::get('/{project}', [ProjectController::class, 'show'])->whereNumber('project')->name('show');
            Route::post('/{project}/spks/{spk}/ba-templates', [BaTemplateController::class, 'store'])->name('ba-templates.store');
            Route::get('/{project}/ba-templates/{template}/download', [BaTemplateController::class, 'download'])->name('ba-templates.download');
            Route::get('/{project}/ba-templates/{template}/preview', [BaTemplateController::class, 'preview'])->name('ba-templates.preview');
            Route::delete('/{project}/ba-templates/{template}', [BaTemplateController::class, 'destroy'])->name('ba-templates.destroy');
        });
        Route::get('/{project}/spk', [ProjectController::class, 'spkFile'])->name('spk');
        Route::get('/{project}/spk/{spk}', [ProjectController::class, 'spkItem'])->name('spk.item');
        Route::get('/{project}/regions', [ProjectController::class, 'regionsJson'])->name('regions');
    });

    // Isometric Drawing Editor & ASME B31.3 PDF Generator
    Route::prefix('isometrics')->name('isometrics.')->group(function () {
        Route::get('/{reffId}/{module}', [IsometricDrawingController::class, 'show'])
            ->where(['reffId' => '[A-Za-z0-9\-]+', 'module' => 'sk|sr'])
            ->name('show');
        Route::post('/{reffId}/{module}', [IsometricDrawingController::class, 'store'])
            ->where(['reffId' => '[A-Za-z0-9\-]+', 'module' => 'sk|sr'])
            ->name('store');
        Route::get('/{reffId}/{module}/pdf', [IsometricDrawingController::class, 'pdf'])
            ->where(['reffId' => '[A-Za-z0-9\-]+', 'module' => 'sk|sr'])
            ->name('pdf');
        Route::post('/settings/asme-specs', [IsometricDrawingController::class, 'updateAsmeSpecs'])
            ->middleware('role:admin,super_admin')
            ->name('asme-specs.update');
    });

    Route::prefix('signatures')->name('signatures.')->group(function () {
        Route::get('/{customer}', [BaSignatureController::class, 'index'])->name('index');
        Route::get('/{customer}/{baType}', [BaSignatureController::class, 'show'])->name('show');
        Route::post('/{customer}/{baType}', [BaSignatureController::class, 'store'])->name('store');
        Route::delete('/{customer}/{baType}', [BaSignatureController::class, 'destroy'])
            ->middleware('role:admin,super_admin')
            ->name('destroy');
        Route::get('/{customer}/{baType}/image', [BaSignatureController::class, 'image'])->name('image');
        Route::get('/{customer}/{baType}/preview', [BaSignatureController::class, 'preview'])->name('preview');
    });

    Route::middleware('role:admin,cgp,tracer,super_admin,jalur')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/dashboard/data', [DashboardController::class, 'getData'])->name('dashboard.data');
        Route::get('/dashboard/installation-trend', [DashboardController::class, 'getInstallationTrend'])->name('dashboard.installation-trend');
        Route::get('/dashboard/activity-metrics', [DashboardController::class, 'getActivityMetrics'])->name('dashboard.activity-metrics');
        Route::get('/dashboard/marker/{customerId}', [DashboardController::class, 'getMarkerDetail'])->name('dashboard.marker-detail');
        Route::get('/dashboard/pipe-exceed-detail', [DashboardController::class, 'getPipeExceedDetail'])->name('dashboard.pipe-exceed-detail');
    });

    // Google map tiles for the shared StreetMap (off unless GOOGLE_MAPS_API_KEY is set).
    Route::prefix('maps/google')->name('maps.google.')->middleware('throttle:60,1')->group(function () {
        Route::get('/session', [GoogleMapTilesController::class, 'session'])->name('session');
        Route::get('/viewport', [GoogleMapTilesController::class, 'viewport'])->name('viewport');
    });

    // Map Features Routes
    Route::prefix('map-features')->name('map-features.')->group(function () {
        Route::get('/', [MapFeatureController::class, 'index'])->name('index');
        Route::post('/', [MapFeatureController::class, 'store'])->name('store');
        Route::put('/{feature}', [MapFeatureController::class, 'update'])->name('update');
        Route::delete('/{feature}', [MapFeatureController::class, 'destroy'])->name('destroy');
        Route::patch('/{feature}/toggle-visibility', [MapFeatureController::class, 'toggleVisibility'])->name('toggle-visibility');
        Route::get('/line-numbers', [MapFeatureController::class, 'getLineNumbers'])->name('line-numbers');
        Route::get('/clusters', [MapFeatureController::class, 'getClusters'])->name('clusters');
    });

    // Report Dashboard Routes
    Route::middleware('role:admin,super_admin')->group(function () {
        Route::get('/reports', [ReportDashboardController::class, 'index'])->name('reports.dashboard');
    });

    Route::get('/reports/export', [ReportDashboardController::class, 'export'])->name('reports.export');
    Route::get('/reports/comprehensive', [ComprehensiveReportController::class, 'index'])->name('reports.comprehensive');
    Route::get('/reports/comprehensive/export', [ComprehensiveReportController::class, 'export'])->name('reports.comprehensive.export');

    // PILOT Comparison Routes
    Route::middleware('role:admin,super_admin,cgp')->prefix('pilot-comparison')->name('pilot-comparison.')->group(function () {
        Route::get('/', [PilotComparisonController::class, 'index'])->name('index');
        Route::get('/create', [PilotComparisonController::class, 'create'])->name('create');
        Route::post('/preview', [PilotComparisonController::class, 'preview'])->name('preview');
        Route::get('/preview/view', [PilotComparisonController::class, 'previewView'])->name('preview-view');
        Route::post('/', [PilotComparisonController::class, 'store'])->name('store');
        Route::get('/{batch}', [PilotComparisonController::class, 'show'])->name('show');
        Route::post('/{batch}/compare', [PilotComparisonController::class, 'compare'])->name('compare');
        Route::delete('/{batch}', [PilotComparisonController::class, 'destroy'])->name('destroy');
        Route::get('/{batch}/export', [PilotComparisonController::class, 'export'])->name('export');
    });

    // Admin Routes
    Route::middleware(['role:super_admin,admin'])
        ->prefix('admin')
        ->name('admin.')
        ->group(function () {
            Route::get('/settings', [AdminController::class, 'settings'])->name('settings');
            Route::get('/users', [AdminController::class, 'usersIndex'])->name('users');

            // Koneksi Google Drive stakeholder (Apps Script di akun masing-masing, token per koneksi).
            Route::prefix('drive-connections')->name('drive-connections.')->controller(DriveConnectionController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{driveConnection}', 'show')->whereNumber('driveConnection')->name('show');
                Route::get('/{driveConnection}/edit', 'edit')->whereNumber('driveConnection')->name('edit');
                Route::put('/{driveConnection}', 'update')->whereNumber('driveConnection')->name('update');
                Route::post('/{driveConnection}/connect', 'connect')->whereNumber('driveConnection')->name('connect');
                Route::post('/{driveConnection}/test', 'test')->whereNumber('driveConnection')->name('test');
                Route::post('/{driveConnection}/disconnect', 'disconnect')->whereNumber('driveConnection')->name('disconnect');
                Route::post('/{driveConnection}/token', 'regenerateToken')->whereNumber('driveConnection')->name('token');
                Route::post('/{driveConnection}/sync', 'sync')->whereNumber('driveConnection')->name('sync');
                Route::post('/{driveConnection}/retry', 'retryFailed')->whereNumber('driveConnection')->name('retry');
                Route::delete('/{driveConnection}', 'destroy')->whereNumber('driveConnection')->name('destroy');
            });

            Route::prefix('api')
                ->name('api.')
                ->group(function () {
                    Route::get('/users', [AdminController::class, 'getUsers'])->name('users');
                    Route::post('/users', [AdminController::class, 'createUser'])->name('users.create');
                    Route::get('/users/{id}', [AdminController::class, 'getUser'])
                        ->whereNumber('id')
                        ->name('users.show');
                    Route::put('/users/{id}', [AdminController::class, 'updateUser'])
                        ->whereNumber('id')
                        ->name('users.update');
                    Route::patch('/users/{id}/toggle', [AdminController::class, 'toggleUserStatus'])
                        ->whereNumber('id')
                        ->name('users.toggle');
                    Route::delete('/users/{id}', [AdminController::class, 'deleteUser'])
                        ->whereNumber('id')
                        ->name('users.delete');

                    // Multi-role management routes
                    Route::get('/users-with-roles', [AdminController::class, 'getUsersWithRoles'])->name('users.with-roles');
                    Route::get('/users/{id}/roles', [AdminController::class, 'getUserWithRoles'])
                        ->whereNumber('id')
                        ->name('users.roles');
                    Route::post('/users/{id}/roles/assign', [AdminController::class, 'assignRoleToUser'])
                        ->whereNumber('id')
                        ->name('users.roles.assign');
                    Route::delete('/users/{id}/roles/remove', [AdminController::class, 'removeRoleFromUser'])
                        ->whereNumber('id')
                        ->name('users.roles.remove');
                    Route::put('/users/{id}/roles/sync', [AdminController::class, 'syncUserRoles'])
                        ->whereNumber('id')
                        ->name('users.roles.sync');
                    Route::get('/system-stats', [AdminController::class, 'getSystemStats'])->name('system-stats');
                    Route::get('/test-integrations', [AdminController::class, 'testIntegrations'])->name('test-integrations');
                    Route::get('/location-settings', [AdminController::class, 'getLocationSettings'])->name('location-settings.get');
                    Route::post('/location-settings', [AdminController::class, 'updateLocationSettings'])->name('location-settings.update');
                    Route::get('/location-options', [AdminController::class, 'getLocationOptions'])->name('location-options.index');
                    Route::post('/location-options', [AdminController::class, 'storeLocationOption'])->name('location-options.store');
                    Route::delete('/location-options/{id}', [AdminController::class, 'deleteLocationOption'])
                        ->whereNumber('id')
                        ->name('location-options.destroy');
                });

            // Broadcasting: super admin to anyone, admin only to their own projects
            // (StoreBroadcastRequest, Broadcast::scopeManageableBy)
            Route::middleware('role:admin,super_admin')
                ->prefix('broadcasts')
                ->name('broadcasts.')
                ->group(function () {
                    Route::get('/', [BroadcastController::class, 'index'])->name('index');
                    Route::post('/', [BroadcastController::class, 'store'])->name('store');
                    Route::delete('/{broadcast}', [BroadcastController::class, 'destroy'])->name('destroy');
                });

            // System Information Routes (Super Admin only)
            Route::middleware('role:super_admin')
                ->prefix('system')
                ->name('system.')
                ->group(function () {
                    Route::get('/phpinfo', function () {
                        return view('info.phpinfo');
                    });
                });
        });

    // Customer Routes
    Route::prefix('customers')->name('customers.')->group(function () {

        // Lihat data calon pelanggan (customer_inputer: hanya lihat + tambah)
        Route::middleware('role:sk,sr,gas_in,cgp,admin,super_admin,tracer,customer_inputer')->group(function () {
            Route::get('/', [CalonPelangganController::class, 'index'])->name('index');
            Route::get('/stats/json', [CalonPelangganController::class, 'getStats'])->name('stats');

            Route::get('/validate-reff/{reffId}', [CalonPelangganController::class, 'validateReff'])
                ->where('reffId', '[A-Z0-9\-]+')->name('validate-reff');
        });

        // Tambah calon pelanggan
        Route::middleware('role:admin,tracer,super_admin,customer_inputer')->group(function () {
            Route::get('/create', [CalonPelangganController::class, 'create'])->name('create');
            Route::post('/', [CalonPelangganController::class, 'store'])->name('store');
        });

        Route::middleware('role:sk,sr,gas_in,cgp,admin,super_admin,tracer')->group(function () {
            Route::get('/export', [CalonPelangganController::class, 'export'])->name('export');

            // Daftar ID untuk mode Download Dokumen
            Route::get('/get-all-ids', [CalonPelangganController::class, 'getAllIds'])
                ->name('get-all-ids');

            // Dokumen per pelanggan (CustomerDocumentService): BA dari template Word proyek,
            // isometrik dari gambarnya. Akses per jenis: User::allowedDocumentTypes.
            foreach (['berita-acara' => 'gas_in', 'ba-mgrt' => 'mgrt', 'ba-sr' => 'ba_sr', 'ba-sk' => 'ba_sk', 'isometrik-sk' => 'isometrik_sk', 'isometrik-sr' => 'isometrik_sr'] as $path => $docType) {
                Route::get("/{customer}/{$path}/preview", [CalonPelangganController::class, 'document'])
                    ->defaults('docType', $docType)->name("{$path}.preview");
                Route::get("/{customer}/{$path}", [CalonPelangganController::class, 'document'])
                    ->defaults('docType', $docType)->defaults('download', true)->name($path);
            }

            // Download banyak pelanggan sekaligus: admin, CGP, super admin saja (pelanggan dibatasi
            // ke proyeknya kecuali super admin; dokumen/foto hanya modul yang sudah approve Tracer lalu CGP).
            Route::middleware('role:admin,cgp,super_admin')->group(function () {
                Route::get('/download-bulk-ba', [CalonPelangganController::class, 'bulkDocuments'])
                    ->defaults('docType', 'gas_in')->name('download-bulk-ba');
                Route::get('/download-bulk-ba-mgrt', [CalonPelangganController::class, 'bulkDocuments'])
                    ->defaults('docType', 'mgrt')->name('download-bulk-ba-mgrt');
                Route::post('/documents/bulk-download', [CalonPelangganController::class, 'bulkDocuments'])
                    ->name('documents.bulk-download');
                Route::post('/documents/bulk-download-merged', [CalonPelangganController::class, 'bulkDocuments'])
                    ->defaults('merged', true)->name('documents.bulk-download-merged');
                // Download Advance: dokumen + foto/isometrik + Excel, per pelanggan / per jenis, ZIP atau PDF gabungan.
                Route::post('/documents/advanced-download', [CalonPelangganController::class, 'advancedDownload'])
                    ->name('documents.advanced-download');
                Route::post('/documents/availability', [CalonPelangganController::class, 'downloadAvailability'])
                    ->name('documents.availability');
            });
        });

        // Detail calon pelanggan (didaftarkan terakhir: pola /{reffId} menangkap segmen huruf besar/angka)
        Route::middleware('role:sk,sr,gas_in,cgp,admin,super_admin,tracer,customer_inputer')->group(function () {
            Route::get('/{reffId}', [CalonPelangganController::class, 'show'])
                ->where('reffId', '[A-Z0-9\-]+')->name('show');
        });

        Route::middleware('role:admin,tracer,super_admin')->group(function () {
            Route::get('/{reffId}/edit', [CalonPelangganController::class, 'edit'])->where('reffId', '[A-Z0-9\-]+')->name('edit');
            Route::put('/{reffId}', [CalonPelangganController::class, 'update'])->where('reffId', '[A-Z0-9\-]+')->name('update');

            Route::post('/{reffId}/validate', [CalonPelangganController::class, 'validateCustomer'])
                ->where('reffId', '[A-Z0-9\-]+')->name('validate');
            Route::post('/{reffId}/reject', [CalonPelangganController::class, 'rejectCustomer'])
                ->where('reffId', '[A-Z0-9\-]+')->name('reject');

        });

        // Batalkan dokumentasi SK / SR / Gas In: hapus semua fotonya (khusus Super Admin)
        Route::post('/{reffId}/documentation/{module}/cancel', [CalonPelangganController::class, 'cancelDocumentation'])
            ->middleware('role:super_admin')
            ->where(['reffId' => '[A-Za-z0-9\-]+', 'module' => 'sk|sr|gas_in'])
            ->name('documentation.cancel');

        // Hapus calon pelanggan (khusus Admin & Super Admin)
        Route::middleware('role:admin,super_admin')->group(function () {
            Route::delete('/{reffId}', [CalonPelangganController::class, 'destroy'])
                ->where('reffId', '[A-Za-z0-9\-]+')->name('destroy');
        });
    });

    // SK Module Routes
    Route::prefix('sk')
        ->name('sk.')
        ->middleware('role:sk,tracer,admin,super_admin')
        ->group(function () {
            Route::get('/', [SkController::class, 'index'])->name('index');
            Route::get('/create', [SkController::class, 'create'])
                ->middleware('customer.validated:sk')
                ->name('create');
            Route::post('/', [SkDataController::class, 'store'])
                ->middleware('customer.validated:sk')
                ->name('store');
            Route::get('/{sk}', [SkController::class, 'show'])
                ->whereNumber('sk')
                ->name('show');
            Route::get('/{sk}/edit', [SkController::class, 'edit'])
                ->whereNumber('sk')
                ->name('edit');
            Route::put('/{sk}', [SkDataController::class, 'update'])
                ->whereNumber('sk')
                ->name('update');
            // Super admin only (same as the API), once the documentation is cancelled.
            Route::delete('/{sk}', [SkController::class, 'destroy'])
                ->whereNumber('sk')
                ->middleware('role:super_admin')
                ->name('destroy');

            // Photo Management
            Route::post('/{sk}/photos', [SkDataController::class, 'uploadAndValidate'])
                ->whereNumber('sk')
                ->name('photos.upload');
            Route::post('/{sk}/photos/draft', [SkDataController::class, 'uploadDraft'])
                ->whereNumber('sk')
                ->name('photos.upload-draft');
            Route::get('/{sk}/ready-status', [SkDataController::class, 'readyStatus'])
                ->whereNumber('sk')
                ->name('ready-status');

            // Workflow Actions
            Route::post('/{sk}/approve-tracer', [SkDataController::class, 'approveTracer'])
                ->whereNumber('sk')
                ->name('approve-tracer');
            Route::post('/{sk}/reject-tracer', [SkDataController::class, 'rejectTracer'])
                ->whereNumber('sk')
                ->name('reject-tracer');
            Route::post('/{sk}/approve-cgp', [SkDataController::class, 'approveCgp'])
                ->whereNumber('sk')
                ->name('approve-cgp');
            Route::post('/{sk}/reject-cgp', [SkDataController::class, 'rejectCgp'])
                ->whereNumber('sk')
                ->name('reject-cgp');
            Route::post('/{sk}/schedule', [SkDataController::class, 'schedule'])
                ->whereNumber('sk')
                ->name('schedule');
            Route::post('/{sk}/complete', [SkDataController::class, 'complete'])
                ->whereNumber('sk')
                ->name('complete');

            // Generate Berita Acara
            Route::get('/{sk}/berita-acara', [SkDataController::class, 'generateBeritaAcara'])
                ->whereNumber('sk')
                ->name('berita-acara');

            // Rejection Details
            Route::get('/{sk}/rejection-details', [SkDataController::class, 'getRejectionDetails'])
                ->whereNumber('sk')
                ->name('rejection-details');

            // Incomplete Details
            Route::get('/{sk}/incomplete-details', [SkDataController::class, 'getIncompleteDetails'])
                ->whereNumber('sk')
                ->name('incomplete-details');

            // Find by Reference ID
            Route::get('/by-reff/{reffId}', [SkDataController::class, 'redirectByReff'])
                ->where('reffId', '[A-Za-z0-9\-]+')
                ->name('by-reff');
        });

    // SR Module Routes
    Route::prefix('sr')
        ->name('sr.')
        ->middleware('role:sr,tracer,admin,super_admin')
        ->group(function () {
            Route::get('/', [SrController::class, 'index'])->name('index');
            Route::get('/create', [SrController::class, 'create'])
                ->middleware('customer.validated:sr')
                ->name('create');
            Route::post('/', [SrDataController::class, 'store'])
                ->middleware('customer.validated:sr')
                ->name('store');
            Route::get('/{sr}', [SrController::class, 'show'])
                ->whereNumber('sr')
                ->name('show');
            Route::get('/{sr}/edit', [SrController::class, 'edit'])
                ->whereNumber('sr')
                ->name('edit');
            Route::put('/{sr}', [SrDataController::class, 'update'])
                ->whereNumber('sr')
                ->name('update');
            // Super admin only (same as the API), once the documentation is cancelled.
            Route::delete('/{sr}', [SrController::class, 'destroy'])
                ->whereNumber('sr')
                ->middleware('role:super_admin')
                ->name('destroy');

            // Photo Management - DIPERBAIKI: gunakan SrDataController
            Route::post('/{sr}/photos', [SrDataController::class, 'uploadAndValidate'])
                ->whereNumber('sr')
                ->name('photos.upload');
            Route::post('/{sr}/photos/draft', [SrDataController::class, 'uploadDraft'])
                ->whereNumber('sr')
                ->name('photos.upload-draft');
            Route::get('/{sr}/ready-status', [SrDataController::class, 'readyStatus'])
                ->whereNumber('sr')
                ->name('ready-status');

            // Workflow Actions
            Route::post('/{sr}/approve-tracer', [SrDataController::class, 'approveTracer'])
                ->whereNumber('sr')
                ->name('approve-tracer');
            Route::post('/{sr}/reject-tracer', [SrDataController::class, 'rejectTracer'])
                ->whereNumber('sr')
                ->name('reject-tracer');
            Route::post('/{sr}/approve-cgp', [SrDataController::class, 'approveCgp'])
                ->whereNumber('sr')
                ->name('approve-cgp');
            Route::post('/{sr}/reject-cgp', [SrDataController::class, 'rejectCgp'])
                ->whereNumber('sr')
                ->name('reject-cgp');
            Route::post('/{sr}/schedule', [SrDataController::class, 'schedule'])
                ->whereNumber('sr')
                ->name('schedule');
            Route::post('/{sr}/complete', [SrDataController::class, 'complete'])
                ->whereNumber('sr')
                ->name('complete');

            // Rejection Details
            Route::get('/{sr}/rejection-details', [SrDataController::class, 'getRejectionDetails'])
                ->whereNumber('sr')
                ->name('rejection-details');

            // Find by Reference ID
            Route::get('/by-reff/{reffId}', [SrDataController::class, 'redirectByReff'])
                ->where('reffId', '[A-Za-z0-9\-]+')
                ->name('by-reff');
        });

    // Gas In Module Routes
    Route::prefix('gas-in')
        ->name('gas-in.')
        ->middleware('role:gas_in,tracer,admin,super_admin')
        ->group(function () {
            Route::get('/', [GasInController::class, 'index'])->name('index');
            Route::get('/create', [GasInController::class, 'create'])
                ->middleware('customer.validated:gas_in')
                ->name('create');
            Route::post('/', [GasInDataController::class, 'store'])
                ->middleware('customer.validated:gas_in')
                ->name('store');
            Route::get('/{gasIn}', [GasInController::class, 'show'])
                ->whereNumber('gasIn')
                ->name('show');
            Route::get('/{gasIn}/edit', [GasInController::class, 'edit'])
                ->whereNumber('gasIn')
                ->name('edit');
            Route::put('/{gasIn}', [GasInDataController::class, 'update'])
                ->whereNumber('gasIn')
                ->name('update');
            // Super admin only (same as the API), once the documentation is cancelled.
            Route::delete('/{gasIn}', [GasInController::class, 'destroy'])
                ->whereNumber('gasIn')
                ->middleware('role:super_admin')
                ->name('destroy');
            Route::get('/{gasIn}/rejection-details', [GasInDataController::class, 'getRejectionDetails'])
                ->whereNumber('gasIn')
                ->name('rejection-details');

            // Photo Management - DIPERBAIKI: gunakan GasInDataController
            Route::post('/{gasIn}/photos', [GasInDataController::class, 'uploadAndValidate'])
                ->whereNumber('gasIn')
                ->name('photos.upload');
            Route::post('/{gasIn}/photos/draft', [GasInDataController::class, 'uploadDraft'])
                ->whereNumber('gasIn')
                ->name('photos.upload-draft');
            Route::get('/{gasIn}/ready-status', [GasInDataController::class, 'readyStatus'])
                ->whereNumber('gasIn')
                ->name('ready-status');

            // Workflow Actions
            Route::post('/{gasIn}/approve-tracer', [GasInDataController::class, 'approveTracer'])
                ->whereNumber('gasIn')
                ->name('approve-tracer');
            Route::post('/{gasIn}/reject-tracer', [GasInDataController::class, 'rejectTracer'])
                ->whereNumber('gasIn')
                ->name('reject-tracer');
            Route::post('/{gasIn}/approve-cgp', [GasInDataController::class, 'approveCgp'])
                ->whereNumber('gasIn')
                ->name('approve-cgp');
            Route::post('/{gasIn}/reject-cgp', [GasInDataController::class, 'rejectCgp'])
                ->whereNumber('gasIn')
                ->name('reject-cgp');
            Route::post('/{gasIn}/schedule', [GasInDataController::class, 'schedule'])
                ->whereNumber('gasIn')
                ->name('schedule');
            Route::post('/{gasIn}/complete', [GasInDataController::class, 'complete'])
                ->whereNumber('gasIn')
                ->name('complete');

            // Generate Berita Acara
            Route::get('/{gasIn}/berita-acara/preview', [GasInDataController::class, 'previewBeritaAcara'])
                ->whereNumber('gasIn')
                ->name('berita-acara.preview');
            Route::get('/{gasIn}/berita-acara', [GasInDataController::class, 'generateBeritaAcara'])
                ->whereNumber('gasIn')
                ->name('berita-acara');
            Route::get('/download-bulk-ba', [GasInDataController::class, 'downloadBulkBeritaAcara'])
                ->name('download-bulk-ba');

            // Download Foto Regulator (MGRT) - Batch dengan filter tanggal
            Route::get('/preview-foto-regulator', [GasInDataController::class, 'previewFotoRegulator'])
                ->name('preview-foto-regulator');
            Route::get('/download-foto-regulator', [GasInDataController::class, 'downloadFotoRegulator'])
                ->name('download-foto-regulator');

            // Download Single Foto MGRT - Direct download by clicking MGRT number
            Route::get('/download-single-foto-mgrt', [GasInDataController::class, 'downloadSingleFotoMGRT'])
                ->name('download-single-foto-mgrt');

            // Export to Excel
            Route::get('/preview-export-excel', [GasInDataController::class, 'previewExportExcel'])
                ->name('preview-export-excel');
            Route::get('/export-excel', [GasInDataController::class, 'exportExcel'])
                ->name('export-excel');

            // Find by Reference ID
            Route::get('/by-reff/{reffId}', [GasInDataController::class, 'redirectByReff'])
                ->where('reffId', '[A-Za-z0-9\-]+')
                ->name('by-reff');
        });

    // HSE DINONAKTIFKAN: route modul HSE dikomentari sementara. Hapus "// " untuk mengaktifkan lagi.
    // // HSE Module Routes
    // Route::prefix('hse')
    //     ->name('hse.')
    //     ->middleware('role:admin,super_admin,hse')
    //     ->group(function () {
    //         // Daily Report CRUD
    //         Route::get('/daily-reports', [HseDailyReportController::class, 'index'])->name('daily-reports.index');
    //         Route::get('/daily-reports/create', [HseDailyReportController::class, 'create'])->name('daily-reports.create');
    //         Route::post('/daily-reports', [HseDailyReportController::class, 'store'])->name('daily-reports.store');
    //         Route::get('/daily-reports/{id}', [HseDailyReportController::class, 'show'])
    //             ->whereNumber('id')
    //             ->name('daily-reports.show');
    //         Route::get('/daily-reports/{id}/edit', [HseDailyReportController::class, 'edit'])
    //             ->whereNumber('id')
    //             ->name('daily-reports.edit');
    //         Route::put('/daily-reports/{id}', [HseDailyReportController::class, 'update'])
    //             ->whereNumber('id')
    //             ->name('daily-reports.update');
    //         Route::delete('/daily-reports/{id}', [HseDailyReportController::class, 'destroy'])
    //             ->whereNumber('id')
    //             ->name('daily-reports.destroy');

    //         // Workflow Actions
    //         Route::post('/daily-reports/{id}/submit', [HseDailyReportController::class, 'submit'])
    //             ->whereNumber('id')
    //             ->name('daily-reports.submit');
    //         Route::post('/daily-reports/{id}/approve', [HseDailyReportController::class, 'approve'])
    //             ->whereNumber('id')
    //             ->name('daily-reports.approve');
    //         Route::post('/daily-reports/{id}/reject', [HseDailyReportController::class, 'reject'])
    //             ->whereNumber('id')
    //             ->name('daily-reports.reject');

    //         // Photo Management
    //         Route::post('/daily-reports/{id}/photos', [HseDailyReportController::class, 'uploadPhoto'])
    //             ->whereNumber('id')
    //             ->name('daily-reports.photos.upload');
    //         Route::delete('/daily-reports/{id}/photos/{photoId}', [HseDailyReportController::class, 'deletePhoto'])
    //             ->whereNumber('id')
    //             ->whereNumber('photoId')
    //             ->name('daily-reports.photos.delete');

    //         // PDF Export
    //         Route::get('/daily-reports/{id}/pdf', [HseDailyReportController::class, 'exportDailyPdf'])
    //             ->whereNumber('id')
    //             ->name('daily-reports.pdf');
    //         Route::get('/reports/weekly-pdf', [HseDailyReportController::class, 'exportWeeklyPdf'])
    //             ->name('reports.weekly-pdf');
    //         Route::get('/reports/monthly-pdf', [HseDailyReportController::class, 'exportMonthlyPdf'])
    //             ->name('reports.monthly-pdf');
    //     });

    // JALUR DINONAKTIFKAN: route modul Jalur dikomentari sementara. Hapus "// " untuk mengaktifkan lagi.
    // // Jalur Module Routes
    // Route::prefix('jalur')
    //     ->name('jalur.')
    //     ->middleware('role:jalur,admin,super_admin')
    //     ->group(function () {
    //         // Main Jalur Dashboard & Reports
    //         Route::get('/', [JalurController::class, 'index'])->name('index');
    //         Route::get('/dashboard', [JalurController::class, 'dashboard'])->name('dashboard');
    //         Route::get('/reports', [JalurController::class, 'reports'])->name('reports');
    //         Route::get('/reports/data', [JalurController::class, 'getReportData'])->name('reports.data');

    //         // KMZ/KML Import
    //         Route::prefix('kmz-import')->name('kmz-import.')->group(function () {
    //             Route::get('/', [JalurKmzImportController::class, 'index'])->name('index');
    //             Route::post('/upload', [JalurKmzImportController::class, 'upload'])->name('upload');
    //             Route::post('/bulk-delete', [JalurKmzImportController::class, 'bulkDelete'])->name('bulk-delete');
    //             Route::post('/{feature}/assign', [JalurKmzImportController::class, 'assign'])->name('assign');
    //             Route::delete('/{feature}', [JalurKmzImportController::class, 'destroy'])->name('destroy');
    //         });

    //         // Cluster Management (Perencanaan)
    //         Route::prefix('clusters')
    //             ->name('clusters.')
    //             ->group(function () {
    //                 Route::get('/', [JalurClusterController::class, 'index'])->name('index');
    //                 Route::get('/create', [JalurClusterController::class, 'create'])->name('create');
    //                 Route::post('/', [JalurClusterController::class, 'store'])->name('store');
    //                 Route::get('/{cluster}', [JalurClusterController::class, 'show'])
    //                     ->name('show');
    //                 Route::get('/{cluster}/edit', [JalurClusterController::class, 'edit'])
    //                     ->name('edit');
    //                 Route::put('/{cluster}', [JalurClusterController::class, 'update'])
    //                     ->name('update');
    //                 Route::delete('/{cluster}', [JalurClusterController::class, 'destroy'])
    //                     ->name('destroy');
    //                 Route::patch('/{cluster}/toggle', [JalurClusterController::class, 'toggleStatus'])
    //                     ->name('toggle');

    //                 // API endpoints
    //                 Route::prefix('api')
    //                     ->name('api.')
    //                     ->group(function () {
    //                         Route::get('/', [JalurClusterController::class, 'apiIndex'])->name('index');
    //                         Route::get('/{cluster}/line-numbers', [JalurClusterController::class, 'getLineNumbers'])
    //                             ->name('line-numbers');
    //                     });
    //             });

    //         // Line Number Management
    //         Route::prefix('line-numbers')
    //             ->name('line-numbers.')
    //             ->group(function () {
    //                 Route::get('/', [JalurLineNumberController::class, 'index'])->name('index');
    //                 Route::get('/create', [JalurLineNumberController::class, 'create'])->name('create');
    //                 Route::post('/', [JalurLineNumberController::class, 'store'])->name('store');
    //                 Route::get('/{lineNumber}', [JalurLineNumberController::class, 'show'])
    //                     ->name('show');
    //                 Route::get('/{lineNumber}/edit', [JalurLineNumberController::class, 'edit'])
    //                     ->name('edit');
    //                 Route::put('/{lineNumber}', [JalurLineNumberController::class, 'update'])
    //                     ->name('update');
    //                 Route::delete('/{lineNumber}', [JalurLineNumberController::class, 'destroy'])
    //                     ->name('destroy');
    //                 Route::patch('/{lineNumber}/toggle', [JalurLineNumberController::class, 'toggleStatus'])
    //                     ->name('toggle');
    //                 Route::put('/{lineNumber}/mc100', [JalurLineNumberController::class, 'updateMC100'])
    //                     ->name('update-mc100');

    //                 // API endpoints
    //                 Route::prefix('api')
    //                     ->name('api.')
    //                     ->group(function () {
    //                         Route::get('/', [JalurLineNumberController::class, 'apiIndex'])->name('index');
    //                         Route::get('/{lineNumber}/stats', [JalurLineNumberController::class, 'getStats'])
    //                             ->name('stats');
    //                     });
    //             });

    //         // MC-0 Import (Estimasi Panjang)
    //         Route::prefix('mc0/import')
    //             ->name('mc0.import.')
    //             ->group(function () {
    //                 Route::get('/', [JalurMc0ImportController::class, 'index'])
    //                     ->name('index');
    //                 Route::get('/template', [JalurMc0ImportController::class, 'downloadTemplate'])
    //                     ->name('template');
    //                 Route::post('/preview', [JalurMc0ImportController::class, 'preview'])
    //                     ->name('preview');
    //                 Route::post('/', [JalurMc0ImportController::class, 'import'])
    //                     ->name('execute');
    //             });

    //         // Lowering Data Management
    //         Route::prefix('lowering')
    //             ->name('lowering.')
    //             ->group(function () {
    //                 Route::get('/', [JalurLoweringController::class, 'index'])->name('index');
    //                 Route::get('/create', [JalurLoweringController::class, 'create'])->name('create');
    //                 Route::post('/', [JalurLoweringController::class, 'store'])->name('store');

    //                 // Import/Export Routes - MUST BE BEFORE {lowering} parameter routes
    //                 Route::prefix('import')
    //                     ->name('import.')
    //                     ->group(function () {
    //                         Route::get('/', [JalurLoweringImportController::class, 'index'])
    //                             ->name('index');
    //                         Route::get('/template', [JalurLoweringImportController::class, 'downloadTemplate'])
    //                             ->name('template');
    //                         Route::post('/preview', [JalurLoweringImportController::class, 'preview'])
    //                             ->name('preview');
    //                         Route::post('/', [JalurLoweringImportController::class, 'import'])
    //                             ->name('execute');
    //                     });

    //                 // Duplicate resolution
    //                 Route::get('/duplicates', [JalurLoweringImportController::class, 'duplicates'])
    //                     ->name('duplicates');
    //                 Route::post('/duplicates/resolve', [JalurLoweringImportController::class, 'resolveDuplicates'])
    //                     ->name('duplicates.resolve');

    //                 // API endpoints - Also before {lowering} parameter routes
    //                 Route::get('/api/line-numbers', [JalurLoweringController::class, 'getLineNumbers'])
    //                     ->name('api.line-numbers');
    //                 Route::get('/api/check-line-availability', [JalurLoweringController::class, 'checkLineNumberAvailability'])
    //                     ->name('api.check-line-availability');

    //                 // Resource routes with {lowering} parameter - MUST BE LAST
    //                 Route::get('/{lowering}', [JalurLoweringController::class, 'show'])
    //                     ->name('show');
    //                 Route::get('/{lowering}/edit', [JalurLoweringController::class, 'edit'])
    //                     ->name('edit');
    //                 Route::put('/{lowering}', [JalurLoweringController::class, 'update'])
    //                     ->name('update');
    //                 Route::delete('/{lowering}', [JalurLoweringController::class, 'destroy'])
    //                     ->name('destroy');

    //                 // Photo upload
    //                 Route::post('/{lowering}/photos', [JalurLoweringController::class, 'uploadPhoto'])
    //                     ->name('photos.upload');

    //                 // Approval Actions
    //                 Route::post('/{lowering}/approve-tracer', [JalurLoweringController::class, 'approveByTracer'])
    //                     ->name('approve-tracer');
    //                 Route::post('/{lowering}/reject-tracer', [JalurLoweringController::class, 'rejectByTracer'])
    //                     ->name('reject-tracer');
    //                 Route::post('/{lowering}/approve-cgp', [JalurLoweringController::class, 'approveByCgp'])
    //                     ->name('approve-cgp');
    //                 Route::post('/{lowering}/reject-cgp', [JalurLoweringController::class, 'rejectByCgp'])
    //                     ->name('reject-cgp');
    //             });

    //         // Joint Data Management
    //         Route::prefix('joint')
    //             ->name('joint.')
    //             ->group(function () {
    //                 Route::get('/', [JalurJointController::class, 'index'])->name('index');
    //                 Route::get('/create', [JalurJointController::class, 'create'])->name('create');
    //                 Route::post('/', [JalurJointController::class, 'store'])->name('store');

    //                 // Import/Export Routes - MUST BE BEFORE {joint} parameter routes
    //                 Route::prefix('import')
    //                     ->name('import.')
    //                     ->group(function () {
    //                         Route::get('/', [JalurJointImportController::class, 'index'])
    //                             ->name('index');
    //                         Route::get('/template', [JalurJointImportController::class, 'downloadTemplate'])
    //                             ->name('template');
    //                         Route::post('/preview', [JalurJointImportController::class, 'preview'])
    //                             ->name('preview');
    //                         Route::get('/preview', function () {
    //                             return redirect()->route('jalur.joint.import.index')
    //                                 ->with('info', 'Silakan upload file untuk melakukan preview.');
    //                         });
    //                         Route::post('/', [JalurJointImportController::class, 'import'])
    //                             ->name('execute');
    //                         Route::get('/execute', function () {
    //                             return redirect()->route('jalur.joint.import.index')
    //                                 ->with('info', 'Silakan upload file untuk melakukan import.');
    //                         });
    //                         Route::get('/duplicates', [JalurJointImportController::class, 'duplicates'])
    //                             ->name('duplicates');
    //                         Route::post('/duplicates/resolve', [JalurJointImportController::class, 'resolveDuplicates'])
    //                             ->name('duplicates.resolve');
    //                     });

    //                 // Resource routes with {joint} parameter - MUST BE AFTER import routes
    //                 Route::get('/{joint}', [JalurJointController::class, 'show'])
    //                     ->name('show');
    //                 Route::get('/{joint}/edit', [JalurJointController::class, 'edit'])
    //                     ->name('edit');
    //                 Route::put('/{joint}', [JalurJointController::class, 'update'])
    //                     ->name('update');
    //                 Route::delete('/{joint}', [JalurJointController::class, 'destroy'])
    //                     ->name('destroy');

    //                 // Photo upload
    //                 Route::post('/{joint}/photos', [JalurJointController::class, 'uploadPhoto'])
    //                     ->name('photos.upload');

    //                 // Approval Actions
    //                 Route::post('/{joint}/approve-tracer', [JalurJointController::class, 'approveByTracer'])
    //                     ->name('approve-tracer');
    //                 Route::post('/{joint}/reject-tracer', [JalurJointController::class, 'rejectByTracer'])
    //                     ->name('reject-tracer');
    //                 Route::post('/{joint}/approve-cgp', [JalurJointController::class, 'approveByCgp'])
    //                     ->name('approve-cgp');
    //                 Route::post('/{joint}/reject-cgp', [JalurJointController::class, 'rejectByCgp'])
    //                     ->name('reject-cgp');

    //                 // API endpoints
    //                 Route::prefix('api')
    //                     ->name('api.')
    //                     ->group(function () {
    //                         Route::get('/fitting-types', [JalurJointController::class, 'getFittingTypes'])
    //                             ->name('fitting-types');
    //                         Route::get('/available-diameters', [JalurJointController::class, 'getAvailableDiameters'])
    //                             ->name('available-diameters');
    //                         Route::get('/line-numbers', [JalurJointController::class, 'getLineNumbers'])
    //                             ->name('line-numbers');
    //                         Route::get('/available-joint-numbers', [JalurJointController::class, 'getAvailableJointNumbers'])
    //                             ->name('available-joint-numbers');
    //                         Route::get('/check-joint-status', [JalurJointController::class, 'checkJointNumberStatus'])
    //                             ->name('check-joint-status');
    //                         Route::get('/check-joint-availability', [JalurJointController::class, 'checkJointAvailability'])
    //                             ->name('check-joint-availability');
    //                     });
    //             });

    //         // Fitting Types Management (Admin only)
    //         Route::prefix('fitting-types')
    //             ->name('fitting-types.')
    //             ->middleware('role:admin,super_admin')
    //             ->group(function () {
    //                 Route::get('/', [JalurFittingTypeController::class, 'index'])->name('index');
    //                 Route::get('/create', [JalurFittingTypeController::class, 'create'])->name('create');
    //                 Route::post('/', [JalurFittingTypeController::class, 'store'])->name('store');
    //                 Route::get('/{fittingType}', [JalurFittingTypeController::class, 'show'])
    //                     ->name('show');
    //                 Route::get('/{fittingType}/edit', [JalurFittingTypeController::class, 'edit'])
    //                     ->name('edit');
    //                 Route::put('/{fittingType}', [JalurFittingTypeController::class, 'update'])
    //                     ->name('update');
    //                 Route::delete('/{fittingType}', [JalurFittingTypeController::class, 'destroy'])
    //                     ->name('destroy');
    //                 Route::patch('/{fittingType}/toggle', [JalurFittingTypeController::class, 'toggleStatus'])
    //                     ->name('toggle-status');
    //             });

    //         // Test Package Management
    //         Route::prefix('test-packages')
    //             ->name('test-package.')
    //             ->group(function () {
    //                 Route::get('/', [JalurTestPackageController::class, 'index'])->name('index');
    //                 Route::get('/create', [JalurTestPackageController::class, 'create'])->name('create');
    //                 Route::post('/', [JalurTestPackageController::class, 'store'])->name('store');
    //                 Route::get('/available-lines/{clusterId}', [JalurTestPackageController::class, 'getAvailableLines'])->name('available-lines');
    //                 Route::get('/{testPackage}', [JalurTestPackageController::class, 'show'])->name('show');
    //                 Route::put('/{testPackage}/update-step', [JalurTestPackageController::class, 'updateStep'])->name('update-step');
    //             });

    //         // Joint Numbers Management (Admin only)
    //         Route::prefix('joint-numbers')
    //             ->name('joint-numbers.')
    //             ->middleware('role:jalur,admin,super_admin')
    //             ->group(function () {
    //                 Route::get('/', [JalurJointNumberController::class, 'index'])->name('index');
    //                 Route::get('/create', [JalurJointNumberController::class, 'create'])->name('create');
    //                 Route::post('/', [JalurJointNumberController::class, 'store'])->name('store');
    //                 Route::get('/{jointNumber}', [JalurJointNumberController::class, 'show'])
    //                     ->name('show');
    //                 Route::get('/{jointNumber}/edit', [JalurJointNumberController::class, 'edit'])
    //                     ->name('edit');
    //                 Route::put('/{jointNumber}', [JalurJointNumberController::class, 'update'])
    //                     ->name('update');
    //                 Route::delete('/{jointNumber}', [JalurJointNumberController::class, 'destroy'])
    //                     ->name('destroy');
    //                 Route::patch('/{jointNumber}/toggle', [JalurJointNumberController::class, 'toggleStatus'])
    //                     ->name('toggle-status');
    //                 Route::post('/batch-create', [JalurJointNumberController::class, 'batchCreate'])
    //                     ->name('batch-create');

    //                 // API routes
    //                 Route::prefix('api')
    //                     ->name('api.')
    //                     ->group(function () {
    //                         Route::get('/available-joint-numbers', [JalurJointNumberController::class, 'getAvailableJointNumbers'])
    //                             ->name('available-joint-numbers');
    //                     });
    //             });
    //     });

    // Photo Approval Management Routes
    Route::prefix('photo-approvals')
        ->name('photos.')
        ->middleware('role:tracer,admin,super_admin')
        ->group(function () {
            Route::get('/', [PhotoApprovalController::class, 'index'])->name('index');
            Route::get('/stats', [PhotoApprovalController::class, 'getStats'])->name('stats');
            Route::get('/pending', [PhotoApprovalController::class, 'getPendingApprovals'])->name('pending');
            Route::get('/{id}', [PhotoApprovalController::class, 'show'])
                ->whereNumber('id')
                ->name('show');

            // Approval Actions
            Route::post('/{id}/tracer/approve', [PhotoApprovalController::class, 'approveByTracer'])
                ->whereNumber('id')
                ->name('tracer.approve');
            Route::post('/{id}/tracer/reject', [PhotoApprovalController::class, 'rejectByTracer'])
                ->whereNumber('id')
                ->name('tracer.reject');
            Route::post('/{id}/cgp/approve', [PhotoApprovalController::class, 'approveByCgp'])
                ->whereNumber('id')
                ->name('cgp.approve');
            Route::post('/{id}/cgp/reject', [PhotoApprovalController::class, 'rejectByCgp'])
                ->whereNumber('id')
                ->name('cgp.reject');
            Route::post('/batch', [PhotoApprovalController::class, 'batchApprove'])->name('batch');
        });

    // Tracer Approval Interface Routes (untuk role admin sebagai Tracer Internal)
    Route::prefix('approvals/tracer')
        ->name('approvals.tracer.')
        ->middleware('role:tracer,admin,super_admin')
        ->group(function () {
            Route::get('/', [TracerApprovalController::class, 'index'])->name('index');
            Route::get('/customers', [TracerReviewController::class, 'customers'])->name('customers');
            Route::get('/customers/{reffId}/photos', [TracerApprovalController::class, 'customerPhotos'])
                ->where('reffId', '[A-Za-z0-9\-]+')
                ->name('photos');
            // Route::get('/jalur-photos', [TracerApprovalController::class, 'jalurPhotos'])->name('jalur-photos');

            // Photo Actions
            Route::post('/photos/approve', [TracerApprovalController::class, 'approvePhoto'])->name('approve-photo');
            Route::post('/photos/replace', [TracerApprovalController::class, 'replacePhoto'])->name('replace-photo');
            Route::post('/ba/approve', [TracerApprovalController::class, 'approveBa'])->name('approve-ba');
            Route::post('/modules/approve', [TracerApprovalController::class, 'approveModule'])->name('approve-module');
            Route::post('/modules/reject', [TracerApprovalController::class, 'rejectModule'])->name('reject-module');

            // JALUR DINONAKTIFKAN: route modul Jalur dikomentari sementara. Hapus "// " untuk mengaktifkan lagi.
            // // Jalur Approval Routes (3-Level: Cluster -> Line -> Evidence)
            // Route::prefix('jalur')->name('jalur.')->group(function () {
            //     // Level 1: Cluster Selection
            //     Route::get('/clusters', [TracerJalurApprovalController::class, 'clusters'])->name('clusters');

            //     // Level 2: Line Selection (per Cluster)
            //     Route::get('/clusters/{clusterId}/lines', [TracerJalurApprovalController::class, 'lines'])->name('lines');

            //     // Level 3: Evidence Review (per Line)
            //     Route::get('/lines/{lineId}/evidence', [TracerJalurApprovalController::class, 'evidence'])->name('evidence');

            //     // Level 3: Evidence Review (per Joint)
            //     Route::get('/joints/{jointId}/evidence', [TracerJalurApprovalController::class, 'jointEvidence'])->name('joint-evidence');

            //     // Approval Actions
            //     Route::post('/approve-photo', [TracerJalurApprovalController::class, 'approvePhoto'])->name('approve-photo');
            //     Route::post('/reject-photo', [TracerJalurApprovalController::class, 'rejectPhoto'])->name('reject-photo');
            //     Route::post('/approve-date', [TracerJalurApprovalController::class, 'approveDatePhotos'])->name('approve-date');
            //     Route::post('/approve-line', [TracerJalurApprovalController::class, 'approveLine'])->name('approve-line');
            //     Route::post('/replace-photo', [TracerJalurApprovalController::class, 'replacePhoto'])->name('replace-photo');
            // });

        });

    // CGP Approval Interface Routes (untuk role CGP & Super Admin + Jalur for specific routes)
    Route::prefix('approvals/cgp')
        ->name('approvals.cgp.')
        ->middleware('role:cgp,super_admin')
        ->group(function () {
            Route::get('/', [CgpApprovalController::class, 'index'])->name('index');
            Route::get('/customers', [CgpReviewController::class, 'customers'])->name('customers');
            Route::get('/customers/{reffId}/photos', [CgpApprovalController::class, 'customerPhotos'])
                ->where('reffId', '[A-Za-z0-9\-]+')
                ->name('customer-photos');

            // Photo & Generated BA Actions (Customers only)
            Route::post('/ba/approve', [CgpApprovalController::class, 'approveBa'])->name('approve-ba');
            Route::post('/ba/revert', [CgpApprovalController::class, 'revertBa'])->name('revert-ba');
            Route::post('/modules/approve', [CgpApprovalController::class, 'approveModule'])->name('approve-module');

            // Slot Completion Check
            Route::get('/slot-completion', [CgpApprovalController::class, 'checkSlotCompletion'])->name('check-slot-completion');
        });

    // CGP Jalur Photos - Accessible by CGP, Super Admin, AND Jalur Role
    Route::prefix('approvals/cgp')
        ->name('approvals.cgp.')
        ->middleware('role:cgp,super_admin,jalur')
        ->group(function () {
            // Route::get('/jalur-photos', [CgpApprovalController::class, 'jalurPhotos'])->name('jalur-photos');
            Route::post('/photos/approve', [CgpApprovalController::class, 'approvePhoto'])->name('approve-photo');
            Route::post('/photos/revert', [CgpApprovalController::class, 'revertApproval'])->name('revert-approval');

            // JALUR DINONAKTIFKAN: route modul Jalur dikomentari sementara. Hapus "// " untuk mengaktifkan lagi.
            // // CGP Jalur Approval Routes (3-Level: Cluster -> Line -> Evidence)
            // Route::prefix('jalur')->name('jalur.')->group(function () {
            //     // Level 1: Cluster Selection
            //     Route::get('/clusters', [CgpJalurApprovalController::class, 'clusters'])->name('clusters');

            //     // Level 2: Line Selection (per Cluster)
            //     Route::get('/clusters/{clusterId}/lines', [CgpJalurApprovalController::class, 'lines'])->name('lines');

            //     // Level 3: Evidence Review (per Line)
            //     Route::get('/lines/{lineId}/evidence', [CgpJalurApprovalController::class, 'evidence'])->name('evidence');

            //     // Level 3: Joint Evidence Review (per Joint)
            //     Route::get('/joints/{jointId}/evidence', [CgpJalurApprovalController::class, 'jointEvidence'])->name('joint-evidence');

            //     // Approval Actions
            //     Route::post('/approve-photo', [CgpJalurApprovalController::class, 'approvePhoto'])->name('approve-photo');
            //     Route::post('/reject-photo', [CgpJalurApprovalController::class, 'rejectPhoto'])->name('reject-photo');
            //     Route::post('/revert-photo', [CgpJalurApprovalController::class, 'revertPhoto'])->name('revert-photo');
            //     Route::post('/approve-date', [CgpJalurApprovalController::class, 'approveDatePhotos'])->name('approve-date');
            //     Route::post('/approve-line', [CgpJalurApprovalController::class, 'approveLine'])->name('approve-line');
            //     Route::post('/replace-photo', [CgpJalurApprovalController::class, 'replacePhoto'])->name('replace-photo');

            //     // Batch Joint Approval Actions
            //     Route::post('/approve-joint-by-date', [CgpJalurApprovalController::class, 'approveJointByDate'])->name('approve-joint-by-date');
            //     Route::post('/approve-joint-by-line', [CgpJalurApprovalController::class, 'approveJointByLine'])->name('approve-joint-by-line');
            // });
        });

    // Notification Routes
    Route::prefix('notifications')
        ->name('notifications.')
        ->group(function () {
            Route::get('/', [NotificationController::class, 'index'])->name('index');
            Route::get('/types', [NotificationController::class, 'getNotificationTypes'])->name('types');
            Route::get('/stats', [NotificationController::class, 'getStats'])->name('stats');
            Route::get('/{id}', [NotificationController::class, 'show'])
                ->whereNumber('id')
                ->name('show');
            Route::post('/{id}/read', [NotificationController::class, 'markAsRead'])
                ->whereNumber('id')
                ->name('read');
            Route::post('/read-all', [NotificationController::class, 'markAllAsRead'])->name('read-all');
            Route::delete('/{id}', [NotificationController::class, 'destroy'])
                ->whereNumber('id')
                ->name('destroy');
            Route::post('/bulk-delete', [NotificationController::class, 'bulkDelete'])->name('bulk-delete');
            Route::post('/bulk-mark-read', [NotificationController::class, 'bulkMarkAsRead'])->name('bulk-mark-read');

            // Development only
            Route::post('/test', [NotificationController::class, 'createTestNotification'])
                ->name('test')
                ->middleware('env:local,development');
        });

    // Import/Export Routes
    Route::prefix('imports')
        ->name('imports.')
        ->middleware('role:admin,super_admin,tracer')
        ->group(function () {
            Route::get('/calon-pelanggan', [ImportController::class, 'formCalonPelanggan'])->name('calon-pelanggan.form');
            Route::get('/calon-pelanggan/template', [ImportController::class, 'downloadTemplateCalonPelanggan'])->name('calon-pelanggan.template');
            Route::post('/calon-pelanggan', [ImportController::class, 'importCalonPelanggan'])->name('calon-pelanggan.import');

            Route::get('/coordinates', [ImportController::class, 'formCoordinates'])->name('coordinates.form');
            Route::get('/coordinates/template', [ImportController::class, 'downloadTemplateCoordinates'])->name('coordinates.template');
            Route::post('/coordinates', [ImportController::class, 'importCoordinates'])->name('coordinates.import');

            Route::get('/report', [ImportController::class, 'downloadReport'])->name('report.download');
        });
});

// Development Routes
if (app()->environment(['local', 'development'])) {
    Route::get('/test-auth', function () {
        return response()->json([
            'authenticated' => Auth::check(),
            'user' => Auth::user(),
            'session_id' => session()->getId(),
        ]);
    });
}
