<?php

namespace App\Http\Controllers\Web;

use App\Helpers\ReffIdHelper;
use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\BaseModuleModel;
use App\Models\BaSignature;
use App\Models\CalonPelanggan;
use App\Models\GasInData;
use App\Models\LocationOption;
use App\Models\Project;
use App\Models\ProjectSpk;
use App\Models\SkData;
use App\Models\SrData;
use App\Services\BaSignatureService;
use App\Services\BaTemplateService;
use App\Services\ComprehensiveExportService;
use App\Services\CustomerDocumentService;
use App\Services\CustomerDownloadService;
use App\Services\ExcelService;
use App\Services\ModuleOfficerService;
use App\Services\ModuleRecordService;
use App\Services\NotificationService;
use App\Services\ReportService;
use App\Services\SkConversionService;
use App\Support\Customers\CustomerSheet;
use App\Support\Modules\InputModuleRegistry;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class CalonPelangganController extends Controller
{
    private NotificationService $notificationService;

    private ReportService $reportService;

    private ComprehensiveExportService $exportService;

    public function __construct(
        NotificationService $notificationService,
        ReportService $reportService,
        ComprehensiveExportService $exportService
    ) {
        $this->notificationService = $notificationService;
        $this->reportService = $reportService;
        $this->exportService = $exportService;
    }

    /**
     * Display a listing of customers
     * Returns Blade view for web requests, JSON for AJAX
     */
    public function index(Request $request)
    {
        try {
            $query = CalonPelanggan::with([
                'validatedBy:id,name',
                'skData:id,reff_id_pelanggan,module_status,tanggal_instalasi,tracer_approved_at,cgp_approved_at',
                'srData:id,reff_id_pelanggan,module_status,tanggal_pemasangan,tracer_approved_at,cgp_approved_at',
                'gasInData:id,reff_id_pelanggan,module_status,tanggal_gas_in,tracer_approved_at,cgp_approved_at',
            ]);

            // Filters
            if ($s = trim((string) $request->input('search', ''))) {
                $query->where(function ($q) use ($s) {
                    $q->where('nama_pelanggan', 'like', "%{$s}%")
                        ->orWhere('alamat', 'like', "%{$s}%")
                        ->orWhere('reff_id_pelanggan', 'like', "%{$s}%");
                });
            }
            if ($request->filled('status')) {
                $query->where('status', $request->input('status'));
            }
            if ($request->filled('progress_status')) {
                $query->where('progress_status', $request->input('progress_status'));
            }
            if ($request->filled('kelurahan')) {
                $query->where('kelurahan', 'like', '%'.$request->kelurahan.'%');
            }
            if ($request->filled('padukuhan')) {
                $query->where('padukuhan', 'like', '%'.$request->padukuhan.'%');
            }
            if ($request->filled('date_from')) {
                $query->whereDate('tanggal_registrasi', '>=', $request->date('date_from'));
            }
            if ($request->filled('date_to')) {
                $query->whereDate('tanggal_registrasi', '<=', $request->date('date_to'));
            }

            // Sorting (whitelist)
            $allowedSorts = ['created_at', 'updated_at', 'nama_pelanggan', 'progress_status', 'status', 'kelurahan', 'padukuhan', 'reff_id_pelanggan', 'tanggal_registrasi'];
            $sortBy = in_array($request->input('sort_by'), $allowedSorts, true) ? $request->input('sort_by') : 'created_at';
            $sortDirection = strtolower($request->input('sort_direction')) === 'asc' ? 'asc' : 'desc';

            $query->orderBy($sortBy, $sortDirection);

            // Pagination
            $perPage = min(max((int) $request->input('per_page', 5), 5), 50);
            $customers = $query->paginate($perPage)->appends($request->only([
                'search',
                'status',
                'progress_status',
                'kelurahan',
                'padukuhan',
                'date_from',
                'date_to',
                'sort_by',
                'sort_direction',
                'per_page',
            ]));

            // Updated stats with validation metrics
            $stats = [
                'total_customers' => CalonPelanggan::count(),
                'pending_validation' => CalonPelanggan::where('status', 'pending')->count(),
                'validated_customers' => CalonPelanggan::where('status', 'lanjut')->count(),
                'in_progress_customers' => CalonPelanggan::whereIn('status', ['in_progress', 'lanjut'])
                    ->whereNotIn('progress_status', ['done', 'batal'])
                    ->count(),
                'completed_customers' => CalonPelanggan::where('progress_status', 'done')->count(),
                'cancelled_customers' => CalonPelanggan::where('progress_status', 'batal')
                    ->orWhere('status', 'batal')
                    ->count(),
            ];

            // JSON for AJAX (fetch ?ajax=1); Inertia visits get the Vue page below.
            if (($request->expectsJson() && ! $request->inertia()) || $request->boolean('ajax')) {
                // Transform customers data to include validated_by_name
                $customersData = $customers->getCollection()->map(function ($customer) {
                    $customer->validated_by_name = $customer->validatedBy?->name;

                    return $customer;
                });

                $customers->setCollection($customersData);

                return response()->json([
                    'success' => true,
                    'data' => $customers, // paginator object
                    'stats' => $stats,
                    'filters' => $request->only(['search', 'status', 'progress_status', 'kelurahan', 'padukuhan']),
                    'currentSort' => ['field' => $sortBy, 'direction' => $sortDirection],
                ]);
            }

            $user = $request->user();
            $moduleSummary = fn ($module, string $dateField) => $module ? [
                'id' => $module->id,
                'module_status' => $module->module_status,
                $dateField => $module->{$dateField}?->toDateString(),
            ] : null;

            return Inertia::render('customers/Index', [
                'customers' => $customers->through(fn (CalonPelanggan $c) => [
                    'reff_id_pelanggan' => $c->reff_id_pelanggan,
                    'nama_pelanggan' => $c->nama_pelanggan,
                    'jenis_pelanggan' => $c->jenis_pelanggan,
                    'no_telepon' => $c->no_telepon,
                    'alamat' => $c->alamat,
                    'rt' => $c->rt,
                    'rw' => $c->rw,
                    'padukuhan' => $c->padukuhan,
                    'kelurahan' => $c->kelurahan,
                    'kecamatan' => $c->kecamatan,
                    'kota_kabupaten' => $c->kota_kabupaten,
                    'status' => $c->status,
                    'progress_status' => $c->progress_status,
                    'latitude' => $c->latitude,
                    'longitude' => $c->longitude,
                    'keterangan' => $c->keterangan,
                    'validation_notes' => $c->validation_notes,
                    'validated_at' => $c->validated_at?->toIso8601String(),
                    'validated_by_name' => $c->validatedBy?->name,
                    'tanggal_registrasi' => $c->tanggal_registrasi?->toDateString(),
                    'created_at' => $c->created_at?->toIso8601String(),
                    'sk_data' => $moduleSummary($c->skData, 'tanggal_instalasi'),
                    'sr_data' => $moduleSummary($c->srData, 'tanggal_pemasangan'),
                    'gas_in_data' => $moduleSummary($c->gasInData, 'tanggal_gas_in'),
                    // Selectable in Download Dokumen: a module approved by Tracer then CGP.
                    'downloadable' => CustomerDownloadService::approvedModules($c) !== [],
                ]),
                'stats' => $stats,
                'filters' => $request->only(['search', 'status', 'progress_status', 'date_from', 'date_to', 'sort_by', 'sort_direction', 'per_page']),
                'can' => [
                    'docTypes' => $user->allowedDocumentTypes(),
                    // Bulk / advanced download (admin, CGP, super admin).
                    'download' => $user->hasAnyRole(['admin', 'cgp', 'super_admin']),
                    'photoOptions' => CustomerDownloadService::photoOptions($user->allowedPhotoModules()),
                    'import' => $user->hasAnyRole(['admin', 'tracer', 'super_admin']),
                    'export' => $user->hasAnyRole(['admin', 'tracer', 'super_admin', 'cgp']),
                    'create' => $user->hasAnyRole(['admin', 'tracer', 'super_admin', 'customer_inputer']),
                    'edit' => $user->hasAnyRole(['admin', 'tracer', 'super_admin']),
                    'delete' => $user->isAdminLike(),
                    'copyWhatsapp' => $user->hasRole('customer_inputer'),
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('Error fetching customers', [
                'error' => $e->getMessage(),
                'user_id' => $request->user()?->id,
            ]);

            if ($request->expectsJson() || $request->boolean('ajax')) {
                return response()->json(['success' => false, 'message' => 'Terjadi kesalahan'], 500);
            }

            return back()->with('error', 'Terjadi kesalahan saat memuat data pelanggan');
        }
    }

    /**
     * Show customer details
     */
    public function show(Request $request, string $reffId)
    {
        $customer = CalonPelanggan::with([
            'skData.photoApprovals',
            'srData.photoApprovals',
            'gasInData.photoApprovals',
            'photoApprovals.tracerUser',
            'photoApprovals.cgpUser',
            'auditLogs.user',
        ])->findOrFail($reffId);

        $customer->setAttribute('progress_percentage', $customer->getProgressPercentage());

        if ($request->expectsJson() && ! $request->inertia()) {
            $customer->setAttribute('next_available_module', $customer->getNextAvailableModule());
            $customer->module_completion_status = $this->getModuleCompletionStatus($customer);

            return response()->json(['success' => true, 'data' => $customer]);
        }

        $user = Auth::user();
        $isAdminLike = $user->isAdminLike();

        return Inertia::render('customers/Show', [
            'customer' => $this->customerDetail($customer),
            'modules' => [
                'sk' => $this->moduleLink($customer->skData),
                'sr' => $this->moduleLink($customer->srData),
                'gas_in' => $this->moduleLink($customer->gasInData),
            ],
            'signatures' => $this->visibleSignatureStatuses($customer->reff_id_pelanggan),
            'activities' => $customer->auditLogs->sortByDesc('id')->take(5)->map(fn ($log) => [
                'id' => $log->id,
                'action' => $log->action,
                'description' => $log->description,
                'model_type' => class_basename((string) $log->model_type),
                'time' => $log->created_at?->diffForHumans(),
                'user' => $log->user->name ?? 'System',
            ])->values(),
            'stats' => [
                'photos_total' => $customer->photoApprovals->count(),
                'photos_approved' => $customer->photoApprovals->where('photo_status', 'cgp_approved')->count(),
                'photos_pending' => $customer->photoApprovals->whereIn('photo_status', ['tracer_pending', 'cgp_pending'])->count(),
                'days_since_registration' => $customer->tanggal_registrasi ? (int) $customer->tanggal_registrasi->diffInDays(now()) : 0,
            ],
            'can' => [
                'previewBaGasIn' => in_array('gas_in', $user->allowedDocumentTypes(), true),
                'manage' => $user->hasAnyRole(['admin', 'tracer', 'super_admin']),
                'delete' => $isAdminLike,
                'copyWhatsapp' => $user->hasRole('customer_inputer'),
                'cancelSignature' => $isAdminLike,
                'cancelDocumentation' => $user->hasRole('super_admin'),
                'createSk' => $user->hasAnyRole(['sk', 'tracer', 'admin', 'super_admin']),
                'createSr' => $user->hasAnyRole(['sr', 'tracer', 'admin', 'super_admin']),
                'createGasIn' => $user->hasAnyRole(['gas_in', 'tracer', 'admin', 'super_admin']),
            ],
        ]);
    }

    /**
     * SK / SR / Gas In record of the detail page: link, status, photo count and whether it still
     * has documentation (photos, BA signatures, isometric drawing) to cancel.
     *
     * @return array{id: int, status: string, photos: int, documented: bool}|null
     */
    private function moduleLink(?BaseModuleModel $record): ?array
    {
        return $record ? [
            'id' => $record->id,
            'status' => $record->status ?? 'draft',
            'photos' => $record->photoApprovals->count(),
            'documented' => app(ModuleRecordService::class)->hasDocumentation($record),
        ] : null;
    }

    /**
     * POST /customers/{reffId}/documentation/{module}/cancel (super admin): deletes every photo
     * of the customer's SK / SR / Gas In and the module's BA signatures, with a reason.
     */
    public function cancelDocumentation(Request $request, string $reffId, string $module, ModuleRecordService $records): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        $modelClass = InputModuleRegistry::get($module)['model'];
        $record = $modelClass::where('reff_id_pelanggan', $reffId)->first();
        abort_unless($record, 404, 'Data modul tidak ditemukan.');

        $label = InputModuleRegistry::detail($module)['label'];
        if (! $records->hasDocumentation($record)) {
            return response()->json(['success' => false, 'message' => "Belum ada foto/dokumen {$label}."], 422);
        }

        try {
            $count = $records->cancelDocumentation($record, trim($data['reason']), $request->user());
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['success' => false, 'message' => "Gagal membatalkan dokumentasi {$label}."], 500);
        }

        return response()->json(['success' => true, 'message' => "Dokumentasi {$label} dibatalkan: {$count} foto dihapus, approval Tracer/CGP direset."]);
    }

    /**
     * Customer fields shown on the detail page (and used by the WhatsApp message).
     */
    private function customerDetail(CalonPelanggan $customer): array
    {
        return [
            'reff_id_pelanggan' => $customer->reff_id_pelanggan,
            'display_reff_id' => $customer->display_reff_id,
            'nama_pelanggan' => $customer->nama_pelanggan,
            'no_telepon' => $customer->no_telepon,
            'no_ktp' => $customer->no_ktp,
            'email' => $customer->email,
            'jenis_pelanggan' => $customer->jenis_pelanggan,
            'alamat' => $customer->alamat,
            'rt' => $customer->rt,
            'rw' => $customer->rw,
            'padukuhan' => $customer->padukuhan,
            'kelurahan' => $customer->kelurahan,
            'kecamatan' => $customer->kecamatan,
            'kota_kabupaten' => $customer->kota_kabupaten,
            'provinsi' => $customer->provinsi,
            'latitude' => $customer->latitude,
            'longitude' => $customer->longitude,
            'coordinate_source' => $customer->coordinate_source,
            'status' => $customer->status,
            'progress_status' => $customer->progress_status,
            'progress_percentage' => $customer->getProgressPercentage(),
            'keterangan' => $customer->keterangan,
            'validation_notes' => $customer->validation_notes,
            'validated_at' => $customer->validated_at?->toISOString(),
            'tanggal_registrasi' => $customer->tanggal_registrasi?->toISOString(),
            'created_at' => $customer->created_at?->toISOString(),
            'sk_data' => $customer->skData ? [
                'id' => $customer->skData->id,
                'module_status' => $customer->skData->module_status,
                'tanggal_instalasi' => $customer->skData->tanggal_instalasi?->toISOString(),
            ] : null,
            'sr_data' => $customer->srData ? [
                'id' => $customer->srData->id,
                'module_status' => $customer->srData->module_status,
                'tanggal_pemasangan' => $customer->srData->tanggal_pemasangan?->toISOString(),
            ] : null,
            'gas_in_data' => $customer->gasInData ? [
                'id' => $customer->gasInData->id,
                'module_status' => $customer->gasInData->module_status,
                'tanggal_gas_in' => $customer->gasInData->tanggal_gas_in?->toISOString(),
            ] : null,
        ];
    }

    /**
     * Customer signature status of every BA whose document type the user may see.
     */
    private function visibleSignatureStatuses(string $reffId): array
    {
        $allowedDocTypes = Auth::user()->allowedDocumentTypes();
        $types = collect(BaSignature::registry())
            ->filter(fn (array $meta) => in_array($meta['doc_type'], $allowedDocTypes, true))
            ->keys()
            ->all();

        $signatures = app(BaSignatureService::class);
        $types = $signatures->withoutScannedIsometrics($reffId, $types);

        return $types === [] ? [] : $signatures->getStatusForCustomer($reffId, $types);
    }

    /**
     * Show form for creating new customer
     */
    public function create()
    {
        return Inertia::render('customers/Form', [
            'customer' => null,
            ...$this->customerFormOptions(),
        ]);
    }

    /**
     * Projects (with their region tree) and location options shared by the create and edit forms.
     */
    private function customerFormOptions(): array
    {
        $user = Auth::user();
        $projects = $user->accessibleProjects();
        $projectLocked = ! $user->isSuperAdmin() && $projects->count() <= 1;

        return [
            'projects' => $projects->map(fn ($project) => [
                'id' => $project->id,
                'nama_proyek' => $project->nama_proyek,
                'kode_proyek' => $project->kode_proyek,
            ])->values(),
            'projectRegions' => $projects->mapWithKeys(fn ($project) => [$project->id => $project->getRegionHierarchy()]),
            'defaultProjectId' => $projectLocked && $projects->count() === 1 ? (string) $projects->first()->id : '',
            'projectLocked' => $projectLocked,
            'canManageStatus' => $user->hasAnyRole(['admin', 'tracer', 'super_admin']),
        ];
    }

    /**
     * Store new customer
     */
    public function store(Request $request)
    {
        // Normalize reff_id_pelanggan (uppercase + auto-pad to 8 digits if numeric)
        $request->merge([
            'reff_id_pelanggan' => ReffIdHelper::normalize($request->input('reff_id_pelanggan')),
        ]);

        // Auto-fill project_id jika user non-super-admin hanya punya 1 proyek
        $authUser = $request->user();
        if (! $request->filled('project_id') && $authUser && ! $authUser->isSuperAdmin()) {
            $userProjects = $authUser->getProjectIds();
            if (count($userProjects) === 1) {
                $request->merge(['project_id' => $userProjects[0]]);
            }
        }

        $validator = Validator::make($request->all(), [
            'project_id' => 'required|integer|exists:projects,id',
            'reff_id_pelanggan' => [
                'required',
                'string',
                'max:50',
                'regex:/^[A-Z0-9]+$/',
                Rule::unique('calon_pelanggan', 'reff_id_pelanggan'),
            ],
            'nama_pelanggan' => 'required|string|max:255',
            'alamat' => 'required|string|max:1000',
            'no_telepon' => 'required|string|max:20|regex:/^[0-9+\-\s]+$/',
            'no_ktp' => 'nullable|string|max:20|regex:/^[0-9]+$/',
            'kelurahan' => 'nullable|string|max:120',
            'kota_kabupaten' => 'nullable|string|max:100',
            'kecamatan' => 'nullable|string|max:100',
            'provinsi' => 'nullable|string|max:100',
            'padukuhan' => 'nullable|string|max:120',
            'rt' => 'nullable|string|max:10',
            'rw' => 'nullable|string|max:10',
            'jenis_pelanggan' => 'nullable|in:pengembangan,penetrasi,on_the_spot_penetrasi,on_the_spot_pengembangan',
            'keterangan' => 'nullable|string|max:500',
            'status' => 'sometimes|in:pending,lanjut,in_progress,batal',
            'progress_status' => 'sometimes|in:validasi,sk,sr,gas_in,done,batal',
            'email' => 'nullable|email',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'coordinate_source' => 'nullable|in:manual,gps,maps,survey,excel_import',
        ]);

        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validasi gagal',
                    'errors' => $validator->errors(),
                ], 422);
            }

            return back()->withErrors($validator)->withInput();
        }

        $projectId = (int) $request->input('project_id');
        if ($authUser && ! $authUser->canAccessProject($projectId)) {
            $msg = 'Anda tidak memiliki akses untuk mendaftarkan pelanggan pada proyek yang dipilih.';

            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $msg], 403)
                : back()->with('error', $msg)->withInput();
        }

        $project = Project::with('regions')->findOrFail($projectId);
        if (! $project->allowsRegion(
            $request->input('provinsi'),
            $request->input('kota_kabupaten'),
            $request->input('kecamatan'),
            $request->input('kelurahan'),
            $request->input('padukuhan')
        )) {
            $msg = 'Wilayah (Provinsi/Kota/Kecamatan/Kelurahan'.($project->has_padukuhan_detail ? '/Padukuhan' : '').') tidak termasuk dalam cakupan proyek '.$project->nama_proyek.'.';
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $msg,
                    'errors' => ['kelurahan' => [$msg]],
                ], 422);
            }

            return back()->withErrors(['kelurahan' => $msg])->withInput();
        }

        try {
            $data = $request->only([
                'project_id',
                'reff_id_pelanggan',
                'nama_pelanggan',
                'alamat',
                'no_telepon',
                'no_ktp',
                'kelurahan',
                'kota_kabupaten',
                'kecamatan',
                'provinsi',
                'padukuhan',
                'rt',
                'rw',
                'keterangan',
                'jenis_pelanggan',
                'status',
                'progress_status',
                'email',
                'latitude',
                'longitude',
                'coordinate_source',
            ]);

            $locationDefaults = AppSetting::getLocationDefaults();
            if (! $project->has_padukuhan_detail) {
                $data['padukuhan'] = null;
            }
            $data['kota_kabupaten'] = ($data['kota_kabupaten'] ?? null) ?: $locationDefaults['kota_kabupaten'];
            $data['kecamatan'] = ($data['kecamatan'] ?? null) ?: $locationDefaults['kecamatan'];
            $data['provinsi'] = ($data['provinsi'] ?? null) ?: $locationDefaults['provinsi'];

            // default kalau tidak dikirim
            $data['jenis_pelanggan'] = $data['jenis_pelanggan'] ?? 'pengembangan';
            $data['status'] = $data['status'] ?? 'pending';
            $data['progress_status'] = $data['progress_status'] ?? 'validasi';

            // Customer inputer hanya boleh mendaftarkan; status awal tidak bisa dilewati
            // dan tetap harus divalidasi oleh admin/tracer.
            if (! $request->user()?->hasAnyRole(['admin', 'tracer', 'super_admin'])) {
                $data['status'] = 'pending';
                $data['progress_status'] = 'validasi';
            }

            $data['tanggal_registrasi'] = now();

            // Set coordinate_updated_at if coordinates are provided
            if (! empty($data['latitude']) && ! empty($data['longitude'])) {
                $data['coordinate_updated_at'] = now();
            }

            DB::beginTransaction();

            $customer = CalonPelanggan::create($data);

            LocationOption::ensureHierarchy(
                $data['provinsi'] ?? null,
                $data['kota_kabupaten'] ?? null,
                $data['kecamatan'] ?? null,
                $data['kelurahan'] ?? null
            );

            // Notifikasi jangan block alur
            try {
                $this->notificationService->notifyNewCustomerRegistration($customer);
            } catch (\Throwable $e) {
                Log::warning('Notif gagal dikirim', ['reff_id' => $customer->reff_id_pelanggan, 'err' => $e->getMessage()]);
            }

            DB::commit();

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Pelanggan berhasil didaftarkan',
                    'data' => $customer,
                ], 201);
            }

            return redirect()
                ->route('customers.show', $customer->reff_id_pelanggan)
                ->with('success', 'Pelanggan berhasil didaftarkan');

        } catch (QueryException $qe) {
            DB::rollBack();

            if ((int) ($qe->errorInfo[1] ?? 0) === 1062) {
                $msg = 'Reference ID sudah digunakan.';

                return $request->expectsJson()
                    ? response()->json(['success' => false, 'message' => $msg], 409)
                    : back()->withErrors(['reff_id_pelanggan' => $msg])->withInput();
            }

            Log::error('DB error creating customer', ['err' => $qe->getMessage()]);

            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => 'Terjadi kesalahan'], 500)
                : back()->with('error', 'Terjadi kesalahan saat mendaftarkan pelanggan')->withInput();

        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error creating customer', ['err' => $e->getMessage(), 'data' => $request->all()]);

            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => 'Terjadi kesalahan'], 500)
                : back()->with('error', 'Terjadi kesalahan saat mendaftarkan pelanggan')->withInput();
        }
    }

    private function calculateProgressPercentage($customer): int
    {
        $steps = ['validasi', 'sk', 'sr', 'gas_in', 'done'];
        $currentIndex = array_search($customer->progress_status, $steps);

        if ($currentIndex === false) {
            return 0;
        }
        if ($customer->progress_status === 'done') {
            return 100;
        }

        return round(($currentIndex / (count($steps) - 1)) * 100);
    }

    /**
     * Show form for editing customer
     */
    public function edit(string $reffId)
    {
        $customer = CalonPelanggan::findOrFail($reffId);
        if ($customer->provinsi || $customer->kota_kabupaten || $customer->kecamatan || $customer->kelurahan) {
            LocationOption::ensureHierarchy(
                $customer->provinsi,
                $customer->kota_kabupaten,
                $customer->kecamatan,
                $customer->kelurahan
            );
        }

        return Inertia::render('customers/Form', [
            'customer' => [
                'project_id' => $customer->project_id ? (string) $customer->project_id : '',
                'reff_id_pelanggan' => $customer->reff_id_pelanggan,
                'nama_pelanggan' => $customer->nama_pelanggan,
                'alamat' => $customer->alamat,
                'no_telepon' => $customer->no_telepon,
                'no_ktp' => $customer->no_ktp ?? '',
                'email' => $customer->email ?? '',
                'provinsi' => $customer->provinsi ?? '',
                'kota_kabupaten' => $customer->kota_kabupaten ?? '',
                'kecamatan' => $customer->kecamatan ?? '',
                'kelurahan' => $customer->kelurahan ?? '',
                'padukuhan' => $customer->padukuhan ?? '',
                'rt' => $customer->rt ?? '',
                'rw' => $customer->rw ?? '',
                'jenis_pelanggan' => $customer->jenis_pelanggan ?? 'pengembangan',
                'keterangan' => $customer->keterangan ?? '',
                'latitude' => $customer->latitude !== null ? (string) $customer->latitude : '',
                'longitude' => $customer->longitude !== null ? (string) $customer->longitude : '',
                'coordinate_source' => $customer->coordinate_source ?? 'manual',
                'status' => $customer->status,
                'progress_status' => $customer->progress_status,
                'created_at' => $customer->created_at?->format('d/m/Y H:i'),
                'updated_at' => $customer->updated_at?->format('d/m/Y H:i'),
                'tanggal_registrasi' => $customer->tanggal_registrasi?->format('d/m/Y H:i'),
            ],
            'locationOptions' => LocationOption::getHierarchyForForms(),
            ...$this->customerFormOptions(),
        ]);
    }

    /**
     * Update customer
     */
    public function update(Request $request, string $reffId)
    {
        try {
            Log::info('Customer update request', [
                'reff_id' => $reffId,
                'user_id' => Auth::id(),
                'data' => $request->all(),
            ]);

            $customer = CalonPelanggan::findOrFail($reffId);

            if ($request->filled('expected_updated_at') && $customer->updated_at) {
                try {
                    $expected = Carbon::parse((string) $request->input('expected_updated_at'));
                    if ($customer->updated_at->getTimestamp() > $expected->getTimestamp()) {
                        return response()->json([
                            'success' => false,
                            'message' => 'Data pelanggan telah diubah oleh pengguna lain di server. Muat ulang data sebelum menyimpan perubahan.',
                        ], 409);
                    }
                } catch (\Throwable) {
                    // Ignore malformed client timestamp
                }
            }

            // siapa saja yg boleh ubah reff?
            $canEditReff = $request->user()
                && ($request->user()->isSuperAdmin() || $request->user()->isAdmin() || $request->user()->isTracer());

            // rules dasar
            $rules = [
                'project_id' => 'nullable|integer|exists:projects,id',
                'nama_pelanggan' => 'sometimes|string|max:255',
                'alamat' => 'sometimes|string|max:1000',
                'no_telepon' => 'sometimes|string|max:20|regex:/^[0-9+\-\s]+$/',
                'no_ktp' => 'nullable|string|max:20|regex:/^[0-9]+$/',
                'status' => 'sometimes|in:pending,lanjut,in_progress,batal',
                'progress_status' => 'sometimes|in:validasi,sk,sr,gas_in,done,batal',
                'kelurahan' => 'nullable|string|max:120',
                'kota_kabupaten' => 'nullable|string|max:100',
                'kecamatan' => 'nullable|string|max:100',
                'provinsi' => 'nullable|string|max:100',
                'padukuhan' => 'nullable|string|max:120',
                'rt' => 'nullable|string|max:10',
                'rw' => 'nullable|string|max:10',
                'jenis_pelanggan' => 'nullable|in:pengembangan,penetrasi,on_the_spot_penetrasi,on_the_spot_pengembangan',
                'keterangan' => 'nullable|string|max:500',
                'email' => 'nullable|email',
                'latitude' => 'nullable|numeric|between:-90,90',
                'longitude' => 'nullable|numeric|between:-180,180',
                'coordinate_source' => 'nullable|in:manual,gps,maps,survey,excel_import',
            ];

            // jika boleh ubah reff, tambahkan rule unik (excluded current key)
            if ($canEditReff) {
                $rules['reff_id_pelanggan'] =
                    'sometimes|required|string|max:50|regex:/^[A-Z0-9]+$/|unique:calon_pelanggan,reff_id_pelanggan,'.
                    $reffId.',reff_id_pelanggan';
            }

            $validator = Validator::make($request->all(), $rules);

            if ($validator->fails()) {
                if (($request->expectsJson() || $request->ajax()) && ! $request->inertia()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Validation failed',
                        'errors' => $validator->errors(),
                    ], 422);
                }

                return back()->withErrors($validator)->withInput();
            }

            $validated = $validator->validated();

            // siapkan data update biasa
            $data = $request->only([
                'project_id',
                'nama_pelanggan',
                'alamat',
                'no_telepon',
                'no_ktp',
                'status',
                'progress_status',
                'kelurahan',
                'kota_kabupaten',
                'kecamatan',
                'provinsi',
                'padukuhan',
                'rt',
                'rw',
                'jenis_pelanggan',
                'keterangan',
                'email',
                'latitude',
                'longitude',
                'coordinate_source',
            ]);

            // Update coordinate_updated_at if coordinates are being updated
            if (
                ($request->filled('latitude') && $request->filled('longitude')) &&
                ($customer->latitude !== $request->latitude || $customer->longitude !== $request->longitude)
            ) {
                $data['coordinate_updated_at'] = now();
            }

            foreach (['provinsi', 'kota_kabupaten', 'kecamatan', 'kelurahan'] as $locField) {
                if (array_key_exists($locField, $data)) {
                    $trimmed = trim((string) ($data[$locField] ?? ''));
                    $data[$locField] = $trimmed === '' ? null : $trimmed;
                }
            }

            LocationOption::ensureHierarchy(
                array_key_exists('provinsi', $data) ? $data['provinsi'] : $customer->provinsi,
                array_key_exists('kota_kabupaten', $data) ? $data['kota_kabupaten'] : $customer->kota_kabupaten,
                array_key_exists('kecamatan', $data) ? $data['kecamatan'] : $customer->kecamatan,
                array_key_exists('kelurahan', $data) ? $data['kelurahan'] : $customer->kelurahan
            );

            // kalau boleh dan ada reff baru -> uppercase & set
            if ($canEditReff && $request->filled('reff_id_pelanggan')) {
                $newReff = strtoupper($request->string('reff_id_pelanggan'));
                if ($newReff !== $customer->reff_id_pelanggan) {
                    $customer->reff_id_pelanggan = $newReff;
                }
            }

            // Check if status is changing from 'pending' to 'lanjut' or 'batal', or being cancelled from any state
            $isChangingToValidated = $customer->status === 'pending' &&
                isset($data['status']) &&
                $data['status'] === 'lanjut';

            $isChangingToRejected = $customer->status === 'pending' &&
                isset($data['status']) &&
                $data['status'] === 'batal';

            $isCancelling = ($data['status'] ?? null) === 'batal' || ($data['progress_status'] ?? null) === 'batal';

            // If validating customer, use proper validation method
            if ($isChangingToValidated) {
                Log::info('Customer validation: pending -> lanjut', [
                    'reff_id' => $customer->reff_id_pelanggan,
                    'user_id' => Auth::id(),
                    'notes' => $request->input('validation_notes'),
                ]);

                // Use model's validateCustomer method for proper validation tracking
                $customer->validateCustomer(Auth::id(), $request->input('validation_notes'));

                // Remove status from data since it's already handled by validateCustomer
                unset($data['status']);
            }
            // If rejecting customer validation
            elseif ($isChangingToRejected) {
                Log::info('Customer validation: pending -> batal', [
                    'reff_id' => $customer->reff_id_pelanggan,
                    'user_id' => Auth::id(),
                    'notes' => $request->input('validation_notes'),
                ]);

                // Use model's rejectValidation method
                $customer->rejectValidation(Auth::id(), $request->input('validation_notes'));
                $this->notificationService->markCustomerNotificationsAsRead($customer->reff_id_pelanggan);

                // Remove status/progress_status from data since both are handled by rejectValidation
                unset($data['status'], $data['progress_status']);
            } elseif ($isCancelling) {
                $data['status'] = 'batal';
                $data['progress_status'] = 'batal';
            }

            // Apply other changes
            if (! empty($data)) {
                $customer->fill($data)->save();
            }

            if ($isCancelling && ! $isChangingToRejected) {
                $this->notificationService->markCustomerNotificationsAsRead($customer->reff_id_pelanggan);
            }

            // NOTE: jika ada tabel lain yang refer ke reff_id_pelanggan dan tidak pakai
            // ON UPDATE CASCADE, Anda perlu update manual di tabel-tabel itu.

            $targetReff = $customer->reff_id_pelanggan; // bisa saja berubah

            Log::info('Customer update success', [
                'reff_id' => $targetReff,
                'user_id' => Auth::id(),
                'is_ajax' => $request->expectsJson() || $request->ajax(),
            ]);

            if (($request->expectsJson() || $request->ajax()) && ! $request->inertia()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Pelanggan berhasil diperbarui',
                    'data' => $customer,
                ]);
            }

            return redirect()->route('customers.show', $targetReff)
                ->with('success', 'Pelanggan berhasil diperbarui');

        } catch (Exception $e) {
            Log::error('Error updating customer', ['reff_id' => $reffId, 'error' => $e->getMessage()]);

            if (($request->expectsJson() || $request->ajax()) && ! $request->inertia()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Terjadi kesalahan saat memperbarui pelanggan: '.$e->getMessage(),
                ], 500);
            }

            return back()->with('error', 'Terjadi kesalahan')->withInput();
        }
    }

    /**
     * Messages of the BA templates the customer's project lacks, by module (isometrics are drawn,
     * not templated): e.g. ['gas_in' => ['Template BA Gas In untuk proyek ... belum diupload ...']].
     *
     * @return array<string, list<string>>
     */
    private function missingBaTemplates(CalonPelanggan $customer): array
    {
        $templates = app(BaTemplateService::class);
        $missing = [];
        foreach (BaSignature::registry() as $baType => $meta) {
            if (in_array($baType, [BaSignature::ISO_SK, BaSignature::ISO_SR], true) || $templates->templateFor($customer, $baType)) {
                continue;
            }
            $missing[$meta['module']][] = $templates->missingMessage($customer, $baType);
        }

        return $missing;
    }

    /** "Judul SPK (Nomor)" of the project's first SPK, or the project's own number; null without one. */
    private function firstSpkLabel(?int $projectId): ?string
    {
        if (! $projectId) {
            return null;
        }
        $spk = ProjectSpk::where('project_id', $projectId)->orderBy('urutan')->orderBy('id')->first(['judul_spk', 'nomor_spk']);
        if ($spk) {
            return trim(implode(' ', array_filter([$spk->judul_spk, $spk->nomor_spk ? "({$spk->nomor_spk})" : null]))) ?: null;
        }

        return Project::whereKey($projectId)->value('nomor_spk') ?: null;
    }

    public function validateReff(string $reffId) // ← sengaja TANPA : JsonResponse
    {
        try {
            $id = strtoupper(trim($reffId));

            // 1) cari langsung di calon_pelanggan
            $cp = CalonPelanggan::where('reff_id_pelanggan', $id)->first();

            // 2) fallback kalau nol depan mungkin hilang saat disimpan numerik
            if (! $cp && ctype_digit($id)) {
                $cp = CalonPelanggan::whereRaw('CAST(reff_id_pelanggan AS UNSIGNED) = ?', [(int) $id])->first();
            }

            // 3) fallback: ada di SK → ambil relasi calon_pelanggan
            if (! $cp) {
                $sk = SkData::with('calonPelanggan')
                    ->where('reff_id_pelanggan', $id)
                    ->whereNull('deleted_at')
                    ->first();
                if (! $sk && ctype_digit($id)) {
                    $sk = SkData::with('calonPelanggan')
                        ->whereRaw('CAST(reff_id_pelanggan AS UNSIGNED) = ?', [(int) $id])
                        ->whereNull('deleted_at')
                        ->first();
                }
                if ($sk && $sk->calonPelanggan) {
                    $cp = $sk->calonPelanggan;
                }
            }

            if ($cp) {
                return response()->json([
                    'success' => true,
                    'valid' => false,
                    'exists' => true,
                    'message' => 'Pelanggan ditemukan',
                    'data' => [
                        'reff_id_pelanggan' => $cp->reff_id_pelanggan,
                        'nama_pelanggan' => $cp->nama_pelanggan ?? null,
                        'alamat' => $cp->alamat ?? null,
                        'no_telepon' => $cp->no_telepon ?? null,
                        'rt' => $cp->rt ?? null,
                        'rw' => $cp->rw ?? null,
                        'kelurahan' => $cp->kelurahan ?? null,
                        'padukuhan' => $cp->padukuhan ?? null,
                        'kecamatan' => $cp->kecamatan ?? null,
                        // SPK of the customer's project: the first one, the one printed on the BA.
                        'spk' => $this->firstSpkLabel($cp->project_id),
                        'provinsi' => $cp->provinsi ?? null,
                        'project_id' => $cp->project_id ?? null,
                        // Printed on the pneumatic photo stamps of the mobile app.
                        'nama_proyek' => $cp->project?->nama_proyek,
                        // Accounts a super admin may pick as officer (ModuleOfficerService); null for others.
                        'officers' => app(ModuleOfficerService::class)->optionsFor(auth()->user(), $cp->reff_id_pelanggan),
                        // Conversion appliances of the project for the SK form: [{kode, nama, satuan, jumlah: null}].
                        'conversion_items' => app(SkConversionService::class)->formItems((string) $cp->reff_id_pelanggan),
                        // Status of the module data already made for this customer (null = none yet):
                        // the mobile create pages refuse a customer whose SK / SR / Gas In already exists.
                        'modules' => [
                            'sk' => $cp->skData?->status,
                            'sr' => $cp->srData?->status,
                            'gas_in' => $cp->gasInData?->status,
                        ],
                        // BA whose Word template the project lacks, per module: the create page warns
                        // before the officer fills the form, not when the customer has to sign.
                        'missing_ba_templates' => $this->missingBaTemplates($cp),
                        'status' => $cp->status ?? null,
                        'progress_status' => $cp->progress_status ?? null,
                        'latitude' => $cp->latitude ?? null,
                        'longitude' => $cp->longitude ?? null,
                    ],
                ]);
            }

            return response()->json([
                'success' => false,
                'valid' => true,
                'exists' => false,
                'message' => 'Pelanggan tidak ditemukan',
            ], 404);

        } catch (\Throwable $e) {
            Log::error('validateReff error', ['reff_id' => $reffId, 'err' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Terjadi kesalahan'], 500);
        }
    }

    public function getStats(): JsonResponse
    {
        try {
            $stats = $this->reportService->getCustomerSummaryStats();
            $stats['completion_rate_this_month'] = $this->reportService->getMonthlyCompletionRate();
            $stats['average_completion_time_days'] = $this->reportService->getAverageCompletionTimeInDays();

            return response()->json(['success' => true, 'data' => $stats]);
        } catch (Exception $e) {
            Log::error('Error fetching customer stats', ['error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Terjadi kesalahan'], 500);
        }
    }

    private function applyFilters($query, Request $request): void
    {
        if ($request->filled('search')) {
            $search = $request->string('search');
            $query->where(function ($q) use ($search) {
                $q->where('nama_pelanggan', 'LIKE', '%'.$search.'%')
                    ->orWhere('reff_id_pelanggan', 'LIKE', '%'.$search.'%')
                    ->orWhere('alamat', 'LIKE', '%'.$search.'%')
                    ->orWhere('no_telepon', 'LIKE', '%'.$search.'%');
            });
        }

        foreach (['status', 'progress_status', 'kelurahan', 'padukuhan', 'jenis_pelanggan'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->input($filter));
            }
        }
    }

    private function getModuleCompletionStatus(CalonPelanggan $customer): array
    {
        $modules = ['sk', 'sr', 'gas_in'];
        $status = [];

        foreach ($modules as $module) {
            $relationName = $module.'Data';
            $moduleData = $customer->$relationName;

            // NOTE: fallback ke status/workflow_status bila module_status tidak ada
            $moduleStatus = $moduleData?->module_status
                ?? $moduleData?->status
                ?? $moduleData?->workflow_status
                ?? 'not_started';

            $status[$module] = [
                'status' => $moduleStatus,
                'can_proceed' => $customer->canProceedToModule($module),
            ];
        }

        return $status;
    }

    /**
     * Validate customer (approve)
     */
    public function validateCustomer(Request $request, string $reffId)
    {
        try {
            $customer = CalonPelanggan::findOrFail($reffId);

            if ($customer->status !== 'pending') {
                return response()->json([
                    'success' => false,
                    'message' => 'Pelanggan sudah divalidasi atau dibatalkan',
                ], 422);
            }

            $validator = Validator::make($request->all(), [
                'notes' => 'nullable|string|max:500',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'errors' => $validator->errors(),
                ], 422);
            }

            $success = $customer->validateCustomer(
                Auth::id(),
                $request->input('notes')
            );

            if (! $success) {
                return response()->json([
                    'success' => false,
                    'message' => 'Gagal memvalidasi pelanggan',
                ], 422);
            }

            // SK workers of the project can start now; admins of the project are informed.
            $this->notificationService->notifyCustomerValidated($customer);

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Pelanggan berhasil divalidasi',
                    'data' => $customer->fresh(),
                ]);
            }

            return redirect()->route('customers.show', $customer->reff_id_pelanggan)
                ->with('success', 'Pelanggan berhasil divalidasi');

        } catch (Exception $e) {
            Log::error('Error validating customer', [
                'reff_id' => $reffId,
                'user_id' => Auth::id(),
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat memvalidasi pelanggan',
            ], 500);
        }
    }

    /**
     * Reject customer validation
     */
    public function rejectCustomer(Request $request, string $reffId)
    {
        try {
            $customer = CalonPelanggan::findOrFail($reffId);

            $validator = Validator::make($request->all(), [
                'notes' => 'required|string|max:500',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'errors' => $validator->errors(),
                ], 422);
            }

            $success = $customer->rejectValidation(
                Auth::id(),
                $request->input('notes')
            );

            $this->notificationService->markCustomerNotificationsAsRead($customer->reff_id_pelanggan);

            // Send notification
            $this->notificationService->create(
                'customer_rejected',
                'Pelanggan Ditolak',
                "Pelanggan {$customer->nama_pelanggan} (ID: {$customer->reff_id_pelanggan}) ditolak validasinya.",
                ['customer_id' => $customer->reff_id_pelanggan, 'reff_id_pelanggan' => $customer->reff_id_pelanggan]
            );

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Pelanggan berhasil ditolak',
                    'data' => $customer->fresh(),
                ]);
            }

            return redirect()->route('customers.show', $customer->reff_id_pelanggan)
                ->with('success', 'Pelanggan berhasil ditolak');

        } catch (Exception $e) {
            Log::error('Error rejecting customer', [
                'reff_id' => $reffId,
                'user_id' => Auth::id(),
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat menolak pelanggan',
            ], 500);
        }
    }

    /**
     * Hapus data calon pelanggan beserta relasinya.
     * Hanya dapat dilakukan oleh Admin dan Super Admin.
     */
    public function destroy(Request $request, string $reffId)
    {
        if (! $request->user()?->isAdminLike()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Penghapusan calon pelanggan hanya dapat dilakukan oleh Admin atau Super Admin.',
                ], 403);
            }
            abort(403, 'Penghapusan calon pelanggan hanya dapat dilakukan oleh Admin atau Super Admin.');
        }

        try {
            $customer = CalonPelanggan::findOrFail($reffId);
            $customerName = $customer->nama_pelanggan;
            $customerReffId = $customer->reff_id_pelanggan;
            // Photo folders of every module, deleted from the disk once the rows are gone.
            $records = app(ModuleRecordService::class);

            // Like deleting SK / SR / Gas In: a super admin cancels their documentation first.
            foreach ([$customer->skData, $customer->srData, $customer->gasInData] as $record) {
                if ($record && ($reason = $records->deleteBlockReason($record))) {
                    if ($request->expectsJson()) {
                        return response()->json(['success' => false, 'message' => $reason], 422);
                    }

                    return redirect()->back()->with('error', $reason);
                }
            }
            $photoFolders = $records->photoFolders($customer->photoApprovals()->pluck('storage_path'));

            DB::transaction(function () use ($customer, $customerReffId) {
                app(BaSignatureService::class)->deleteAllForCustomer($customerReffId);
                $customer->photoApprovals()->delete();
                SkData::withTrashed()->where('reff_id_pelanggan', $customerReffId)->forceDelete();
                SrData::withTrashed()->where('reff_id_pelanggan', $customerReffId)->forceDelete();
                GasInData::withTrashed()->where('reff_id_pelanggan', $customerReffId)->forceDelete();
                $customer->delete();
            });

            $records->deleteFolders($photoFolders);

            Log::info('Calon pelanggan deleted', [
                'reff_id_pelanggan' => $customerReffId,
                'nama_pelanggan' => $customerName,
                'deleted_by' => Auth::id(),
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => "Calon pelanggan {$customerName} ({$customerReffId}) berhasil dihapus.",
                    'redirect' => route('customers.index'),
                ]);
            }

            return redirect()->route('customers.index')
                ->with('success', "Calon pelanggan {$customerName} ({$customerReffId}) berhasil dihapus.");

        } catch (ModelNotFoundException $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data calon pelanggan tidak ditemukan.',
                ], 404);
            }

            return redirect()->route('customers.index')
                ->with('error', 'Data calon pelanggan tidak ditemukan.');
        } catch (Exception $e) {
            Log::error('Error deleting calon pelanggan', [
                'reff_id' => $reffId,
                'user_id' => Auth::id(),
                'error' => $e->getMessage(),
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Terjadi kesalahan saat menghapus calon pelanggan: '.$e->getMessage(),
                ], 500);
            }

            return redirect()->back()
                ->with('error', 'Terjadi kesalahan saat menghapus calon pelanggan.');
        }
    }

    /**
     * Export Customer Data (Comprehensive Format)
     */
    public function export(Request $request, ExcelService $excel)
    {
        try {
            // Re-use the existing logic to build the query from filters
            $query = CalonPelanggan::with([
                'validatedBy:id,name',
                'skData.photoApprovals',
                'srData.photoApprovals',
                'gasInData.photoApprovals',
                'photoApprovals.tracerUser',
                'photoApprovals.cgpUser',
            ]);

            // Apply Filters (same as index, extracted to helper method)
            $this->applyFilters($query, $request);

            // Get all results (no pagination)
            $customers = $query->latest('tanggal_registrasi')->get();

            if ($customers->isEmpty()) {
                return back()->with('error', 'Tidak ada data pelanggan yang sesuai filter untuk diexport.');
            }

            // Sheet 1: the full report; sheet 2: the customer columns of the import (CustomerSheet),
            // so the data can be edited and imported again.
            $spreadsheet = $this->exportService->generateSpreadsheet($customers);
            $spreadsheet->getSheet(0)->setTitle('Laporan');
            $excel->addSheet($spreadsheet, 'Data Pelanggan', CustomerSheet::headings(),
                $customers->map(fn (CalonPelanggan $c) => CustomerSheet::row($c)), CustomerSheet::textIndexes());

            return $excel->download($spreadsheet, 'Export_Pelanggan_'.now()->format('Y-m-d_His').'.xlsx');

        } catch (Exception $e) {
            Log::error('Export customers failed', [
                'error' => $e->getMessage(),
                'user_id' => Auth::id(),
            ]);

            return back()->with('error', 'Gagal export data: '.$e->getMessage());
        }
    }

    /**
     * Get all customer IDs with current filters
     * Used for "Select All Pages" functionality
     */
    public function getAllIds(Request $request)
    {
        try {
            // Download Dokumen: only customers with a module approved by Tracer then CGP.
            $query = CustomerDownloadService::scopeDownloadable(CalonPelanggan::query());

            // Apply same filters as index method
            if ($s = trim((string) $request->input('search', ''))) {
                $query->where(function ($q) use ($s) {
                    $q->where('nama_pelanggan', 'like', "%{$s}%")
                        ->orWhere('alamat', 'like', "%{$s}%")
                        ->orWhere('reff_id_pelanggan', 'like', "%{$s}%")
                        ->orWhere('no_telepon', 'like', "%{$s}%");
                });
            }

            if ($status = trim((string) $request->input('status', ''))) {
                $query->where('status', $status);
            }

            if ($progress = trim((string) $request->input('progress', ''))) {
                $query->where('progress_status', $progress);
            }

            // Get all customers matching filters (no pagination)
            $customers = $query->select([
                'reff_id_pelanggan',
                'nama_pelanggan',
            ])->get()->map(function ($customer) {
                return [
                    'reff_id_pelanggan' => $customer->reff_id_pelanggan,
                    'nama_pelanggan' => $customer->nama_pelanggan,
                    'gas_in_data' => $customer->gasInData ? [
                        'id' => $customer->gasInData->id,
                        'tanggal_gas_in' => $customer->gasInData->tanggal_gas_in,
                    ] : null,
                ];
            });

            return response()->json([
                'success' => true,
                'customers' => $customers,
                'total' => $customers->count(),
            ]);
        } catch (Exception $e) {
            Log::error('Failed to get all customer IDs', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data customer: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Download multiple documents merged into PDF files
     * - Single doc type: Returns 1 merged PDF with all customers
     * - Multiple doc types: Returns ZIP with separate merged PDFs per doc type
     */
    /**
     * One document of a customer (CustomerDocumentService): the BA from the project's Word
     * template or the isometric sheet. The route sets $docType (a key of DOC_TYPES) and
     * $download (send as a file instead of inline).
     */
    public function document(Request $request, CalonPelanggan $customer, CustomerDocumentService $documents, string $docType, bool $download = false)
    {
        if (! in_array($docType, $request->user()->allowedDocumentTypes(), true)) {
            abort(403, 'Anda tidak memiliki akses untuk dokumen ini.');
        }
        if ($download) {
            $request->query->set('download', '1');
        }

        return $documents->response($request, $customer, CustomerDocumentService::DOC_TYPES[$docType]);
    }

    /**
     * Documents of up to 100 customers: a ZIP with one PDF each, or with $merged one PDF per
     * document type. The route may fix $docType; otherwise doc_types comes from the request.
     * A customer whose project has no template for a document is skipped.
     */
    public function bulkDocuments(Request $request, CustomerDocumentService $documents, bool $merged = false, ?string $docType = null)
    {
        $ids = $request->input('ids', []);
        if ($docType) {
            $request->merge(['doc_types' => [$docType]]);
        }
        $docTypes = $this->allowedRequestedDocTypes($request);

        if (! $docTypes) {
            return response()->json(['success' => false, 'message' => 'Anda tidak memiliki akses untuk jenis dokumen yang dipilih.'], 403);
        }
        if (! $ids || ! is_array($ids)) {
            return response()->json(['success' => false, 'message' => 'Tidak ada customer yang dipilih'], 400);
        }
        if (count($ids) > 100) {
            return response()->json(['success' => false, 'message' => 'Maksimal 100 customer dapat di-download sekaligus'], 400);
        }

        // Keep the order of the selection.
        $customers = $this->downloadableCustomers($request, $ids);
        if ($customers->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'Data pelanggan tidak ditemukan'], 404);
        }

        try {
            $file = $merged ? $documents->merged($customers, $docTypes) : $documents->zip($customers, $docTypes);
        } catch (Exception $e) {
            Log::error('Bulk documents download failed', ['error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Gagal download dokumen: '.$e->getMessage()], 500);
        }

        if (! $file) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada dokumen yang bisa di-download. Dokumen hanya tersedia setelah modulnya di-approve Tracer lalu CGP, dan template BA proyeknya sudah diupload.',
            ], 422);
        }

        return response()->download($file['path'], $file['filename'])->deleteFileAfterSend(true);
    }

    /**
     * The chosen customers in the order of the selection, only of the user's projects
     * (super admin: all), with their modules for the approval check.
     *
     * @param  list<string>  $ids
     */
    private function downloadableCustomers(Request $request, array $ids)
    {
        $user = $request->user();

        return CalonPelanggan::with(['skData', 'srData', 'gasInData'])->whereIn('reff_id_pelanggan', $ids)->get()
            ->filter(fn (CalonPelanggan $c) => $user->isSuperAdmin() || $user->canAccessProject($c->project_id))
            ->sortBy(fn (CalonPelanggan $c) => array_search($c->reff_id_pelanggan, $ids, true))
            ->values();
    }

    /** Download Advance dialog: how many of the chosen customers have each document / photo. */
    public function downloadAvailability(Request $request, CustomerDownloadService $downloads): JsonResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'max:100'], 'ids.*' => ['string']]);
        $user = $request->user();

        return response()->json($downloads->availability(
            $this->downloadableCustomers($request, $data['ids']),
            $user->allowedDocumentTypes(),
            $user->allowedPhotoModules(),
        ));
    }

    /**
     * Download Advance: documents, photos / isometric scans and a data Excel of the chosen
     * customers, per customer or per kind, as separate files (ZIP) or merged PDFs.
     */
    public function advancedDownload(Request $request, CustomerDownloadService $downloads)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['string'],
            'doc_types' => ['array'],
            'doc_types.*' => ['string'],
            'photos' => ['array'],
            'photos.*' => ['string'],
            'excel' => ['nullable', 'boolean'],
            'layout' => ['required', 'in:customer,type'],
            'merge' => ['nullable', 'boolean'],
        ], ['ids.max' => 'Maksimal 100 customer dapat di-download sekaligus.']);

        $user = $request->user();
        $docTypes = array_values(array_intersect($data['doc_types'] ?? [], $user->allowedDocumentTypes()));
        $photoModules = $user->allowedPhotoModules();
        $photos = array_values(array_filter($data['photos'] ?? [], fn (string $key) => in_array(explode(':', $key)[0], $photoModules, true)));
        $excel = $request->boolean('excel');
        if (! $docTypes && ! $photos && ! $excel) {
            return response()->json(['success' => false, 'message' => 'Pilih minimal satu dokumen, foto, atau data Excel yang boleh Anda download.'], 422);
        }

        $ids = $data['ids'];
        $customers = $this->downloadableCustomers($request, $ids);
        if ($customers->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'Data pelanggan tidak ditemukan'], 404);
        }

        @set_time_limit(0);
        $file = $downloads->build($customers, $docTypes, $photos, $excel, $data['layout'], $request->boolean('merge'));
        if (! $file) {
            return response()->json(['success' => false, 'message' => 'Tidak ada dokumen atau foto yang tersedia. Dokumen dan foto hanya tersedia setelah modulnya di-approve Tracer lalu CGP.'], 422);
        }

        return response()->download($file['path'], $file['filename'])->deleteFileAfterSend(true);
    }

    /**
     * Requested doc_types limited to what the current user may generate
     * (User::allowedDocumentTypes). Defaults to BA Gas In like before.
     *
     * @return array<int, string>
     */
    private function allowedRequestedDocTypes(Request $request): array
    {
        $requested = (array) $request->input('doc_types', ['gas_in']);

        return array_values(array_intersect($requested, $request->user()->allowedDocumentTypes()));
    }

    /**
     * Normalize jenis_pelanggan value from Google Sheet to valid ENUM value.
     */
    private function normalizeJenisPelanggan(string $value): string
    {
        $normalized = strtolower(trim($value));

        $mapping = [
            'pengembangan' => 'pengembangan',
            'penetrasi' => 'penetrasi',
            'on the spot penetrasi' => 'on_the_spot_penetrasi',
            'on the spot pengembangan' => 'on_the_spot_pengembangan',
            'on_the_spot_penetrasi' => 'on_the_spot_penetrasi',
            'on_the_spot_pengembangan' => 'on_the_spot_pengembangan',
            // Handle combined/alternate format from Google Sheet
            'pengembangan (penetrasi)' => 'penetrasi',
            'penetrasi (pengembangan)' => 'pengembangan',
        ];

        return $mapping[$normalized] ?? 'pengembangan';
    }
}
