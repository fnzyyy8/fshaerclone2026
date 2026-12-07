<?php

namespace App\Http\Controllers\Web;

use App\Helpers\ReffIdHelper;
use App\Http\Controllers\Controller;
use App\Models\BaSignature;
use App\Models\CalonPelanggan;
use App\Models\IsometricDrawing;
use App\Models\SrData;
use App\Services\BaSignatureService;
use App\Services\GoogleDriveService;
use App\Services\OpenAIService;
use App\Services\PhotoApprovalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SrDataController extends Controller
{
    public function __construct(
        private ?PhotoApprovalService $photoSvc = null,
    ) {}

    public function index(Request $r)
    {
        $q = SrData::with('calonPelanggan')
            ->withCount([
                'photoApprovals as rejected_photos_count' => function ($query) {
                    $query->where(function ($q) {
                        $q->whereNotNull('tracer_rejected_at')
                            ->orWhereNotNull('cgp_rejected_at');
                    });
                },
            ])
            ->latest('id');

        if ($r->filled('q')) {
            $term = trim((string) $r->input('q'));
            $q->where(function ($w) use ($term) {
                $w->where('reff_id_pelanggan', 'like', "%{$term}%")
                    ->orWhere('status', 'like', "%{$term}%")
                    ->orWhere('module_status', 'like', "%{$term}%");
            });
        }

        if ($r->filled('module_status')) {
            $q->where('module_status', $r->input('module_status'));
        }

        if ($r->filled('tanggal_dari')) {
            $q->whereDate('tanggal_pemasangan', '>=', $r->input('tanggal_dari'));
        }

        if ($r->filled('tanggal_sampai')) {
            $q->whereDate('tanggal_pemasangan', '<=', $r->input('tanggal_sampai'));
        }

        $sr = $q->paginate((int) $r->input('per_page', 15))->withQueryString();

        // Load related data for each SR
        $sr->load('createdBy:id,name', 'photoApprovals');

        // Add photo status details for each SR
        $sr->getCollection()->transform(function ($item) {
            $item->photo_status_details = $this->getPhotoStatusDetails($item);

            return $item;
        });

        if ($r->wantsJson() || $r->ajax()) {
            // Calculate stats
            $allSr = SrData::all();
            $stats = [
                'total' => $sr->total(),
                'draft' => $allSr->where('module_status', 'draft')->count(),
                'ready' => $allSr->where('module_status', 'tracer_review')->count(),
                'completed' => $allSr->where('module_status', 'completed')->count(),
                'rejected' => $allSr->where('module_status', 'rejected')->count(),
            ];

            return response()->json([
                'success' => true,
                'data' => $sr,
                'stats' => $stats,
            ]);
        }

        // Calculate stats for initial page load (same logic as AJAX path)
        $stats = [
            'total' => $sr->total(),
            'draft' => SrData::where('module_status', 'draft')->count(),
            'ready' => SrData::where('module_status', 'tracer_review')->count(),
            'completed' => SrData::where('module_status', 'completed')->count(),
            'rejected' => SrData::where('module_status', 'rejected')->count(),
        ];

        return view('sr.index', compact('sr', 'stats'));
    }

    public function create()
    {
        $photoDefs = $this->buildPhotoDefs('SR');

        return view('sr.create', compact('photoDefs'));
    }

    public function edit(SrData $sr)
    {
        $sr->load(['calonPelanggan', 'photoApprovals', 'files']);
        $photoDefs = $this->buildPhotoDefs('SR');
        $isometricDrawing = IsometricDrawing::where('reff_id_pelanggan', $sr->reff_id_pelanggan)
            ->where('module_name', 'sr')
            ->first();
        $sigService = app(BaSignatureService::class);
        $isoEditLock = $sigService->getEditLockStatus($sr->reff_id_pelanggan, [BaSignature::ISO_SR]);
        $materialEditLock = $sigService->getEditLockStatus($sr->reff_id_pelanggan, [BaSignature::ISO_SR, BaSignature::BA_SR, BaSignature::BA_MGRT]);

        return view('sr.edit', compact('sr', 'photoDefs', 'isometricDrawing', 'isoEditLock', 'materialEditLock'));
    }

    public function show(Request $r, SrData $sr)
    {
        $sr->load(['calonPelanggan', 'photoApprovals.tracerUser', 'photoApprovals.cgpUser', 'files', 'tracerApprovedBy', 'cgpApprovedBy']);
        $isometricDrawing = IsometricDrawing::where('reff_id_pelanggan', $sr->reff_id_pelanggan)
            ->where('module_name', 'sr')
            ->first();

        if ($r->wantsJson() || $r->ajax()) {
            return response()->json($sr);
        }

        return view('sr.show', compact('sr', 'isometricDrawing'));
    }

    public function store(Request $r)
    {
        // Use smart lookup to find the actual ID in DB (e.g. "308" instead of forcing "00000308")
        // This matches frontend validateReff logic
        $inputReff = $r->input('reff_id_pelanggan');
        $originalId = ReffIdHelper::findOriginalId($inputReff);

        // Use found ID or fall back to standard normalization
        $finalReffId = $originalId ?? ReffIdHelper::normalize($inputReff);

        $r->merge([
            'reff_id_pelanggan' => $finalReffId,
        ]);

        // Check if customer status is batal (using the resolved ID)
        $customer = CalonPelanggan::where('reff_id_pelanggan', $finalReffId)->first();
        if ($customer && $customer->status === 'batal') {
            return response()->json([
                'success' => false,
                'message' => 'Tidak dapat membuat SR untuk customer dengan status batal. Customer ini sudah dibatalkan.',
            ], 422);
        }

        $materialRules = (new SrData)->getMaterialValidationRules();

        $v = Validator::make($r->all(), array_merge([
            'reff_id_pelanggan' => [
                'required',
                'string',
                'max:50',
                Rule::exists('calon_pelanggan', 'reff_id_pelanggan'),
                Rule::unique('sr_data', 'reff_id_pelanggan')->whereNull('deleted_at'),
            ],
            'tanggal_pemasangan' => ['required', 'date'],
            'notes' => ['nullable', 'string'],
        ], $materialRules), [
            'reff_id_pelanggan.unique' => 'SR untuk reff_id ini sudah ada. Tidak boleh membuat SR duplikat.',
        ]);

        if ($v->fails()) {
            return response()->json(['success' => false, 'errors' => $v->errors()], 422);
        }

        // Double check to prevent race condition (exclude soft deleted records)
        $existingSr = SrData::where('reff_id_pelanggan', $r->reff_id_pelanggan)
            ->whereNull('deleted_at')
            ->first();
        if ($existingSr) {
            return response()->json([
                'success' => false,
                'message' => 'SR untuk reff_id '.$r->reff_id_pelanggan.' sudah ada.',
                'existing_id' => $existingSr->id,
                'existing_status' => $existingSr->status,
            ], 422);
        }

        $data = $v->validated();
        $data['status'] = SrData::STATUS_DRAFT;
        $data['created_by'] = Auth::id();
        $data['updated_by'] = Auth::id();

        $sr = SrData::create($data);
        $this->audit('create', $sr, [], $sr->toArray());

        return response()->json(['success' => true, 'data' => $sr], 201);
    }

    public function update(Request $r, SrData $sr)
    {
        if (! $sr->canEdit()) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak diizinkan untuk mengedit data ini. Status: '.($sr->module_status ?? $sr->status),
            ], 422);
        }

        $sigLock = app(BaSignatureService::class)->getEditLockStatus(
            $sr->reff_id_pelanggan,
            [BaSignature::ISO_SR, BaSignature::BA_SR, BaSignature::BA_MGRT]
        );
        if ($sigLock['locked']) {
            return response()->json([
                'success' => false,
                'message' => $sigLock['message'],
            ], 422);
        }

        $materialRules = $sr->getMaterialValidationRules();

        $v = Validator::make($r->all(), array_merge([
            'tanggal_pemasangan' => ['required', 'date'],
            'notes' => ['nullable', 'string'],
            'created_by' => ['nullable', 'integer', 'exists:users,id'],
        ], $materialRules));

        if ($v->fails()) {
            return response()->json(['success' => false, 'errors' => $v->errors()], 422);
        }

        $old = $sr->getOriginal();
        $sr->fill($v->validated());
        $sr->updated_by = Auth::id();
        $sr->save();

        $this->audit('update', $sr, $old, $sr->toArray());

        return response()->json(['success' => true, 'data' => $sr]);
    }

    public function destroy(SrData $sr)
    {
        $old = $sr->toArray();

        try {
            // Get all related photos/files
            $photoApprovals = $sr->photoApprovals;

            // Track folder paths for deletion
            $folderPathsToDelete = [];

            foreach ($photoApprovals as $photo) {
                // Collect folder paths (extract folder path from storage_path)
                if ($photo->storage_path) {
                    // Extract folder path (everything before the filename)
                    $folderPath = dirname($photo->storage_path);
                    if ($folderPath && $folderPath !== '.' && ! in_array($folderPath, $folderPathsToDelete)) {
                        $folderPathsToDelete[] = $folderPath;
                    }
                }
            }

            // Delete the database record first
            $sr->delete();

            // Delete folders from Google Drive (this will delete all files in the folders)
            $deletedFolders = 0;
            if (! empty($folderPathsToDelete)) {
                $deletedFolders = $this->deleteFoldersFromDrive($folderPathsToDelete);
            }

            $this->audit('delete', $sr, $old, [
                'deleted_folders' => $deletedFolders,
                'attempted_folders' => count($folderPathsToDelete),
            ]);

            return response()->json([
                'success' => true,
                'deleted' => true,
                'files_deleted' => $deletedFolders > 0 ? 'All files in folders' : 0,
                'folders_deleted' => $deletedFolders,
            ]);

        } catch (\Exception $e) {
            Log::error('SR delete error', [
                'sr_id' => $sr->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat menghapus data dan file terkait.',
            ], 500);
        }
    }

    public function redirectByReff(string $reffId)
    {
        try {
            $normalizedReff = strtoupper(trim($reffId));
            $sr = SrData::where('reff_id_pelanggan', $normalizedReff)
                ->whereNull('deleted_at')
                ->first();

            if (! $sr && ctype_digit($normalizedReff)) {
                $sr = SrData::whereRaw('CAST(reff_id_pelanggan AS UNSIGNED) = ?', [(int) $normalizedReff])
                    ->whereNull('deleted_at')
                    ->first();
            }

            if (! $sr) {
                return redirect()->route('sr.index')
                    ->with('error', "SR dengan Reference ID '{$reffId}' tidak ditemukan.");
            }

            return redirect()->route('sr.show', $sr->id);

        } catch (\Exception $e) {
            Log::error('SR redirectByReff failed', [
                'reff_id' => $reffId,
                'error' => $e->getMessage(),
            ]);

            return redirect()->route('sr.index')
                ->with('error', 'Terjadi kesalahan saat mencari SR.');
        }
    }

    public function precheckGeneric(Request $r)
    {
        $v = Validator::make($r->all(), [
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:35840'],
            'slot_type' => ['required', 'string', 'max:100'],
            'module' => ['nullable', 'in:SR'],
        ]);
        if ($v->fails()) {
            return response()->json(['success' => false, 'errors' => $v->errors()], 422);
        }

        $module = (string) $r->input('module', 'SR');
        $slotInput = (string) $r->input('slot_type');

        $cfgAll = config('aergas_photos') ?: [];
        $moduleKey = strtoupper($module);
        $slotCfg = (array) (data_get($cfgAll, "modules.$moduleKey.slots.$slotInput") ?? []);

        if (! $slotCfg) {
            return response()->json(['success' => false, 'message' => "Slot tidak dikenal: {$slotInput}"], 422);
        }

        $customPrompt = $slotCfg['prompt'] ?? null;
        if (! $customPrompt) {
            return response()->json([
                'success' => false,
                'message' => "Prompt validasi tidak dikonfigurasi untuk slot: {$slotInput}",
            ], 422);
        }

        try {
            $openAIService = app(OpenAIService::class);

            $result = $openAIService->validatePhotoWithPrompt(
                imagePath: $r->file('file')->getRealPath(),
                customPrompt: $customPrompt,
                context: [
                    'module' => $moduleKey,
                    'slot' => $slotInput,
                    'label' => $slotCfg['label'] ?? $slotInput,
                ]
            );

            return response()->json([
                'success' => true,
                'ai' => [
                    'passed' => $result['passed'],
                    'score' => $result['confidence'] * 100,
                    'reason' => $result['reason'],
                    'messages' => [$result['reason']],
                    'objects' => [],
                    'rules' => [$slotInput],
                    'confidence' => $result['confidence'],
                ],
                'message' => $result['passed']
                    ? 'Validasi AI berhasil - foto diterima'
                    : 'Validasi AI gagal - '.$result['reason'],
                'debug' => [
                    'prompt_used' => $customPrompt,
                    'raw_response' => $result['raw_response'] ?? null,
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Photo precheck failed', [
                'slot' => $slotInput,
                'module' => $moduleKey,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Validasi AI gagal: '.$e->getMessage(),
                'ai' => [
                    'passed' => false,
                    'score' => 0,
                    'reason' => 'Error during AI validation',
                    'messages' => ['Terjadi kesalahan saat validasi AI'],
                    'objects' => [],
                    'rules' => [$slotInput],
                ],
            ], 500);
        }
    }

    public function uploadDraft(Request $r, SrData $sr)
    {
        $v = Validator::make($r->all(), [
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:35840'],
            'slot_type' => ['required', 'string', 'max:100'],
        ]);

        if ($v->fails()) {
            return response()->json(['success' => false, 'errors' => $v->errors()], 422);
        }

        $slotParam = $r->input('slot_type');
        $slotSlug = Str::slug($slotParam, '_');
        $ext = strtolower($r->file('file')->getClientOriginalExtension() ?: $r->file('file')->extension());
        $ts = now()->format('Ymd_His');
        $targetName = "{$sr->reff_id_pelanggan}_{$slotSlug}_{$ts}.{$ext}";

        $svc = $this->photoSvc ?? app(PhotoApprovalService::class);

        $meta = [];
        if ($sr->calonPelanggan) {
            $meta['customer_name'] = $sr->calonPelanggan->nama_pelanggan;
        }

        $res = $svc->uploadDraftOnly(
            module: 'SR',
            reffId: $sr->reff_id_pelanggan,
            slotIncoming: $slotParam,
            file: $r->file('file'),
            uploadedBy: Auth::id(),
            targetFileName: $targetName,
            meta: $meta
        );

        return response()->json([
            'success' => true,
            'photo_id' => $res['photo_id'] ?? null,
            'filename' => $targetName,
            'message' => 'Upload berhasil tersimpan sebagai draft',
        ], 201);
    }

    public function uploadAndValidate(Request $r, SrData $sr)
    {
        $v = Validator::make($r->all(), [
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:35840'],
            'slot_type' => ['required', 'string', 'max:100'],
            'ai_passed' => ['nullable', 'boolean'],
            'ai_score' => ['nullable', 'numeric'],
            'ai_reason' => ['nullable', 'string'],
            'ai_notes' => ['nullable', 'array'],
        ]);
        if ($v->fails()) {
            return response()->json(['success' => false, 'errors' => $v->errors()], 422);
        }

        $slotParam = (string) $r->input('slot_type');
        $slotSlug = Str::slug($slotParam, '_');

        $ext = strtolower($r->file('file')->getClientOriginalExtension() ?: $r->file('file')->extension());
        $ts = now()->format('Ymd_His');
        $targetName = "{$sr->reff_id_pelanggan}_{$slotSlug}_{$ts}.{$ext}";

        $svc = $this->photoSvc ?? app(PhotoApprovalService::class);

        $res = $svc->storeWithoutAi(
            module: 'SR',
            reffId: $sr->reff_id_pelanggan,
            slotIncoming: $slotParam,
            file: $r->file('file'),
            uploadedBy: Auth::id(),
            targetFileName: $targetName,
            precheck: [
                'ai_passed' => (bool) $r->boolean('ai_passed'),
                'ai_score' => $r->input('ai_score'),
                'ai_reason' => $r->input('ai_reason'),
                'ai_notes' => $r->input('ai_notes', []),
            ]
        );

        $this->recalcSrStatus($sr);

        return response()->json([
            'success' => true,
            'photo_id' => $res['photo_id'] ?? null,
            'filename' => $targetName,
            'message' => 'Upload berhasil dengan hasil AI precheck',
            'ai_result' => [
                'passed' => (bool) $r->boolean('ai_passed'),
                'reason' => $r->input('ai_reason', 'No reason provided'),
                'score' => $r->input('ai_score', 0),
            ],
        ], 201);
    }

    public function readyStatus(SrData $sr)
    {
        return response()->json([
            'all_passed' => $sr->isAllPhotosPassed(),
            'material_complete' => $sr->isMaterialComplete(),
            'can_submit' => $sr->canSubmit(),
            'ai_overall' => $sr->ai_overall_status ?? null,
            'status' => $sr->status,
            'material_summary' => $sr->material_summary,
        ]);
    }

    public function approveTracer(Request $r, SrData $sr)
    {
        if (! $sr->canApproveTracer()) {
            return response()->json(['success' => false, 'message' => 'Belum siap untuk approval tracer.'], 422);
        }
        $old = $sr->getOriginal();
        $sr->status = SrData::STATUS_TRACER_APPROVED;
        $sr->tracer_approved_at = now();
        $sr->tracer_approved_by = Auth::id();
        $sr->tracer_notes = $r->input('notes');
        $sr->save();
        $this->audit('approve', $sr, $old, $sr->toArray());

        return response()->json(['success' => true, 'data' => $sr]);
    }

    public function rejectTracer(Request $r, SrData $sr)
    {
        if ($sr->status !== SrData::STATUS_READY_FOR_TRACER) {
            return response()->json(['success' => false, 'message' => 'Status tidak valid untuk reject tracer.'], 422);
        }
        $old = $sr->getOriginal();
        $sr->status = SrData::STATUS_TRACER_REJECTED;
        $sr->module_status = 'rejected';
        $sr->tracer_notes = $r->input('notes');
        $sr->save();
        $this->audit('reject', $sr, $old, $sr->toArray());

        return response()->json(['success' => true, 'data' => $sr]);
    }

    public function approveCgp(Request $r, SrData $sr)
    {
        if (! $sr->canApproveCgp()) {
            return response()->json(['success' => false, 'message' => 'Belum siap untuk approval CGP.'], 422);
        }
        $old = $sr->getOriginal();
        $sr->status = SrData::STATUS_CGP_APPROVED;
        $sr->cgp_approved_at = now();
        $sr->cgp_approved_by = Auth::id();
        $sr->cgp_notes = $r->input('notes');
        $sr->save();

        // In Parallel Workflow, we do NOT auto-advance to Gas-In here.
        // $customer = $sr->calonPelanggan;
        // if ($customer && $customer->progress_status === 'sr') {
        //     $customer->progress_status = 'gas_in';
        //     $customer->save();
        // }

        $this->audit('approve', $sr, $old, $sr->toArray());

        return response()->json(['success' => true, 'data' => $sr]);
    }

    public function rejectCgp(Request $r, SrData $sr)
    {
        if ($sr->status !== SrData::STATUS_TRACER_APPROVED) {
            return response()->json(['success' => false, 'message' => 'Status tidak valid untuk reject CGP.'], 422);
        }
        $old = $sr->getOriginal();
        $sr->status = SrData::STATUS_CGP_REJECTED;
        $sr->module_status = 'rejected';
        $sr->cgp_notes = $r->input('notes');
        $sr->save();
        $this->audit('reject', $sr, $old, $sr->toArray());

        return response()->json(['success' => true, 'data' => $sr]);
    }

    public function schedule(Request $r, SrData $sr)
    {
        if (! $sr->canSchedule()) {
            return response()->json(['success' => false, 'message' => 'Belum bisa dijadwalkan.'], 422);
        }

        $v = Validator::make($r->all(), [
            'tanggal_pemasangan' => ['required', 'date'],
        ]);
        if ($v->fails()) {
            return response()->json(['success' => false, 'errors' => $v->errors()], 422);
        }

        $old = $sr->getOriginal();
        $sr->fill($v->validated());
        $sr->status = SrData::STATUS_SCHEDULED;
        $sr->save();

        $this->audit('update', $sr, $old, $sr->toArray());

        return response()->json(['success' => true, 'data' => $sr]);
    }

    public function complete(Request $r, SrData $sr)
    {
        if (! $sr->canComplete()) {
            return response()->json(['success' => false, 'message' => 'Belum bisa diselesaikan.'], 422);
        }
        $old = $sr->getOriginal();
        $sr->status = SrData::STATUS_COMPLETED;
        $sr->module_status = 'completed';
        $sr->save();

        // Check if ALL modules are completed to mark customer as DONE
        $customer = $sr->calonPelanggan;
        if ($customer) {
            $skDone = $customer->skData?->module_status === 'completed';
            $srDone = $customer->srData?->module_status === 'completed';
            $gasInDone = $customer->gasInData?->module_status === 'completed';

            if ($skDone && $srDone && $gasInDone) {
                $customer->progress_status = 'done';
                $customer->status = 'lanjut';
                $customer->save();
            }
        }

        $this->audit('update', $sr, $old, $sr->toArray());

        return response()->json(['success' => true, 'data' => $sr]);
    }

    private function buildPhotoDefs(string $module): array
    {
        $cfgAll = config('aergas_photos') ?: [];
        $moduleKey = strtoupper((string) $module);
        $cfgSlots = (array) (
            data_get($cfgAll, "modules.$moduleKey.slots")
            ?? data_get($cfgAll, 'modules.'.strtolower($module).'.slots', [])
        );

        $defs = [];
        foreach ($cfgSlots as $key => $rule) {
            $accept = $rule['accept'] ?? ['image/*'];
            if (is_string($accept)) {
                $accept = [$accept];
            }

            $checks = collect($rule['checks'] ?? [])
                ->map(fn ($c) => $c['label'] ?? $c['id'] ?? '')
                ->filter()->values()->all();

            $defs[] = [
                'field' => $key,
                'label' => $rule['label'] ?? $key,
                'accept' => $accept,
                'required_objects' => $checks,
            ];
        }

        return $defs;
    }

    private function recalcSrStatus(SrData $sr): void
    {
        try {
            if (method_exists($sr, 'syncModuleStatusFromPhotos')) {
                $sr->syncModuleStatusFromPhotos();
            } else {
                if (method_exists($sr, 'recomputeAiOverallStatus')) {
                    $sr->recomputeAiOverallStatus();
                }
                if ($sr->status === SrData::STATUS_DRAFT && $sr->canSubmit()) {
                    $sr->status = SrData::STATUS_READY_FOR_TRACER;
                    $sr->save();
                }
            }
        } catch (\Throwable $e) {
            Log::info('recalcSrStatus soft-failed', ['err' => $e->getMessage()]);
        }
    }

    private function audit(string $action, $model, array $old = [], array $new = []): void
    {
        try {
            $serviceKey = 'App\Services\AergasAuditService';
            if (app()->bound($serviceKey)) {
                app($serviceKey)->logModel($action, $model, $old, $new);
            } else {
                Log::info('audit', [
                    'action' => $action,
                    'model' => class_basename($model),
                    'id' => $model->getKey(),
                    'old' => $old,
                    'new' => $new,
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('audit-failed: '.$e->getMessage());
        }
    }

    /**
     * Delete folders from Google Drive
     */
    private function deleteFoldersFromDrive(array $folderPaths): int
    {
        $deletedCount = 0;

        try {
            $googleDriveService = app(GoogleDriveService::class);

            foreach ($folderPaths as $folderPath) {
                try {
                    if ($googleDriveService->deleteFolder($folderPath)) {
                        $deletedCount++;
                        Log::info('Deleted folder from Google Drive', ['folder_path' => $folderPath]);
                    } else {
                        Log::warning('Failed to delete folder from Google Drive', [
                            'folder_path' => $folderPath,
                            'reason' => 'Service returned false',
                        ]);
                    }
                } catch (\Exception $e) {
                    Log::warning('Failed to delete folder from Google Drive', [
                        'folder_path' => $folderPath,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        } catch (\Exception $e) {
            Log::error('Google Drive folder deletion error', [
                'folder_paths' => $folderPaths,
                'error' => $e->getMessage(),
            ]);
        }

        return $deletedCount;
    }

    public function getRejectionDetails(SrData $sr)
    {
        try {
            // Get config slots for SR module to get original labels
            $cfgSlots = (array) (config('aergas_photos.modules.SR.slots') ?? []);

            $rejectedPhotos = $sr->photoApprovals()
                ->where(function ($q) {
                    $q->whereNotNull('tracer_rejected_at')
                        ->orWhereNotNull('cgp_rejected_at');
                })
                ->with(['tracerUser', 'cgpUser'])
                ->get();

            $rejections = $rejectedPhotos->map(function ($photo) use ($cfgSlots) {
                $rejectedByType = null;
                $rejectedByName = null;
                $reason = null;
                $rejectedDate = null;
                $category = null;

                if ($photo->tracer_rejected_at) {
                    $rejectedByType = 'tracer';
                    $rejectedByName = $photo->tracerUser->name ?? 'Unknown';
                    $reason = $photo->tracer_notes;
                    $rejectedDate = $photo->tracer_rejected_at->format('d/m/Y H:i');
                    $category = $photo->tracer_rejection_category;
                } elseif ($photo->cgp_rejected_at) {
                    $rejectedByType = 'cgp';
                    $rejectedByName = $photo->cgpUser->name ?? 'Unknown';
                    $reason = $photo->cgp_notes;
                    $rejectedDate = $photo->cgp_rejected_at->format('d/m/Y H:i');
                    $category = $photo->cgp_rejection_category;
                }

                // Get original label from config
                $slotLabel = $cfgSlots[$photo->photo_field_name]['label'] ?? $photo->slot_label ?? $photo->photo_field_name;

                return [
                    'photo_field' => $photo->photo_field_name,
                    'slot_label' => $slotLabel,
                    'rejected_by_type' => $rejectedByType,
                    'rejected_by_name' => $rejectedByName,
                    'reason' => $reason,
                    'rejected_date' => $rejectedDate,
                    'category' => $category,
                ];
            });

            return response()->json([
                'success' => true,
                'rejections' => $rejections,
            ]);

        } catch (\Exception $e) {
            Log::error('Get SR rejection details failed', [
                'sr_id' => $sr->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to load rejection details',
            ], 500);
        }
    }

    /**
     * Get photo status details for each required photo field
     * Returns status: uploaded, missing, or corrupted/failed
     */
    private function getPhotoStatusDetails(SrData $sr): array
    {
        $requiredPhotos = $sr->getRequiredPhotos();
        $photoApprovals = $sr->photoApprovals;
        $statusDetails = [];

        foreach ($requiredPhotos as $photoField) {
            $photo = $photoApprovals->firstWhere('photo_field_name', $photoField);

            if (! $photo) {
                $statusDetails[] = [
                    'field' => $photoField,
                    'label' => $this->getPhotoLabel($photoField),
                    'status' => 'missing',
                    'icon' => 'fa-times-circle',
                    'color' => 'text-red-600',
                    'bg' => 'bg-red-50',
                ];
            } else {
                // Check if photo has valid storage_path with filename
                $storagePath = $photo->storage_path ?? '';
                $basename = basename($storagePath);

                // Consider as valid file if:
                // 1. Has file extension (e.g., .jpg, .png, .pdf)
                // 2. Has dot in basename (even without extension, e.g., "file.")
                // 3. Has timestamp pattern (e.g., _20251004_131955)
                $hasValidFile = ! empty($storagePath) && (
                    pathinfo($storagePath, PATHINFO_EXTENSION) !== '' ||
                    strpos($basename, '.') !== false ||
                    preg_match('/_\d{8}_\d{6}/', $basename)
                );

                if ($hasValidFile) {
                    $statusDetails[] = [
                        'field' => $photoField,
                        'label' => $this->getPhotoLabel($photoField),
                        'status' => 'uploaded',
                        'icon' => 'fa-check-circle',
                        'color' => 'text-green-600',
                        'bg' => 'bg-green-50',
                        'ai_status' => $photo->ai_status ?? null,
                    ];
                } else {
                    $statusDetails[] = [
                        'field' => $photoField,
                        'label' => $this->getPhotoLabel($photoField),
                        'status' => 'corrupted',
                        'icon' => 'fa-exclamation-triangle',
                        'color' => 'text-yellow-600',
                        'bg' => 'bg-yellow-50',
                    ];
                }
            }
        }

        return $statusDetails;
    }

    /**
     * Get human-readable label for photo field from config
     */
    private function getPhotoLabel(string $fieldName): string
    {
        // Get label from config first
        $cfgSlots = (array) (config('aergas_photos.modules.SR.slots') ?? []);

        if (isset($cfgSlots[$fieldName]['label'])) {
            return $cfgSlots[$fieldName]['label'];
        }

        // Fallback to hardcoded labels (for backward compatibility)
        $labels = [
            'kondisi_rumah' => 'Kondisi Rumah',
            'denah_lokasi' => 'Denah Lokasi',
            'keterangan_lingkungan' => 'Keterangan Lingkungan',
            'foto_regulator' => 'Foto Regulator',
            'foto_meteran' => 'Foto Meteran',
            'scan_ktp' => 'Scan KTP',
            'scan_kk' => 'Scan KK',
        ];

        return $labels[$fieldName] ?? ucwords(str_replace('_', ' ', $fieldName));
    }
}
