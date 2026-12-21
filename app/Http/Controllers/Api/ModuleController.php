<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BaseModuleModel;
use App\Models\GasInData;
use App\Models\SkData;
use App\Models\SrData;
use App\Services\BaSignatureService;
use App\Services\FileUploadService;
use App\Services\PhotoApprovalService;
use App\Services\SkConversionService;
use App\Support\Modules\InputModuleRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Mobile-only helpers around the SK / SR / Gas In modules. Create, update and
 * photo upload go through the shared Web controllers, so the business rules
 * stay in one place; this controller only adds what the web pages get from
 * Blade (form definitions) or from a redirect (lookup by reff id).
 */
class ModuleController extends Controller
{
    /** API module slug => [model class, config key in jars_photos.modules]. */
    private const MODULES = [
        'sk' => [SkData::class, 'SK'],
        'sr' => [SrData::class, 'SR'],
        'gas-in' => [GasInData::class, 'GAS_IN'],
    ];

    /**
     * What the app needs to draw the module form: photo slots and, for SK/SR,
     * material fields with their validation rules.
     */
    public function form(string $module): JsonResponse
    {
        [$modelClass, $configKey] = $this->resolve($module);

        $slots = [];
        foreach ((array) config("jars_photos.modules.$configKey.slots", []) as $key => $rule) {
            $accept = $rule['accept'] ?? ['image/*'];
            $slots[] = [
                'field' => $key,
                'label' => $rule['label'] ?? $key,
                'required' => (bool) ($rule['required'] ?? true),
                'accept' => is_string($accept) ? [$accept] : array_values($accept),
                'checks' => collect($rule['checks'] ?? [])
                    ->map(fn ($c) => $c['label'] ?? $c['id'] ?? '')
                    ->filter()->values()->all(),
            ];
        }

        $materials = [];
        $model = new $modelClass;
        if (method_exists($model, 'getMaterialValidationRules')) {
            $labels = method_exists($model, 'getMaterialLabels') ? $model->getMaterialLabels() : [];
            foreach ($model->getMaterialValidationRules() as $field => $rules) {
                $rules = is_string($rules) ? explode('|', $rules) : (array) $rules;
                // An "in:a,b,c" rule = a fixed list of choices (e.g. SR jenis_tapping): the app shows a picker.
                $inRule = collect($rules)->first(fn ($rule) => is_string($rule) && str_starts_with($rule, 'in:'));
                $materials[] = [
                    'field' => $field,
                    'label' => $labels[$field] ?? $field,
                    'required' => in_array('required', $rules, true),
                    'rules' => array_values(array_filter($rules, 'is_string')),
                    'options' => $inRule ? explode(',', substr($inRule, 3)) : null,
                ];
            }
        }

        return response()->json([
            'success' => true,
            'data' => [
                'module' => $module,
                'date_field' => match ($module) {
                    'sk' => 'tanggal_instalasi',
                    'sr' => 'tanggal_pemasangan',
                    'gas-in' => 'tanggal_gas_in',
                },
                'max_upload_kb' => 35840,
                'photo_slots' => $slots,
                'material_fields' => $materials,
            ],
        ]);
    }

    /** module_status values behind each list filter of the app. */
    private const STATUS_FILTERS = [
        'draft' => ['not_started', 'draft'],
        'review' => ['tracer_review', 'cgp_review'],
        'rejected' => ['rejected'],
        'completed' => ['completed'],
    ];

    /**
     * Light, paginated list for the app's SK / SR / Gas In pages (the web index sends every
     * photo of every row). The model's project scope limits it to the account's projects.
     * Query: search (reff id or customer name), status (draft|review|rejected|completed), per_page.
     */
    public function index(Request $request): JsonResponse
    {
        $module = $this->moduleFromRoute($request);
        [$modelClass, $configKey] = $this->resolve($module);
        $dateField = $this->dateField($module);
        $totalPhotos = count((array) config("jars_photos.modules.$configKey.slots", []));

        $query = $modelClass::query()
            ->with(['calonPelanggan:reff_id_pelanggan,nama_pelanggan,alamat,kelurahan', 'createdBy:id,name'])
            ->withCount('photoApprovals')
            ->latest('updated_at')
            ->latest('id');

        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $query->where(function ($w) use ($search) {
                $w->where('reff_id_pelanggan', 'like', "%{$search}%")
                    ->orWhereHas('calonPelanggan', fn ($c) => $c->where('nama_pelanggan', 'like', "%{$search}%"));
            });
        }

        $status = (string) $request->input('status', '');
        if (isset(self::STATUS_FILTERS[$status])) {
            $query->whereIn('module_status', self::STATUS_FILTERS[$status]);
        }

        $perPage = min(max((int) $request->input('per_page', 20), 1), 50);
        $page = $query->paginate($perPage)->withQueryString();

        $page->through(fn ($row) => [
            'id' => $row->id,
            'reff_id_pelanggan' => $row->reff_id_pelanggan,
            'nama_pelanggan' => $row->calonPelanggan?->nama_pelanggan,
            'alamat' => $row->calonPelanggan?->alamat,
            'kelurahan' => $row->calonPelanggan?->kelurahan,
            'tanggal' => optional($row->{$dateField})->format('Y-m-d') ?? $row->{$dateField},
            'status' => $row->status,
            'module_status' => $row->module_status,
            'photos_uploaded' => min((int) $row->photo_approvals_count, $totalPhotos),
            'photos_total' => $totalPhotos,
            'created_by' => $row->createdBy?->name,
            'updated_at' => optional($row->updated_at)->toIso8601String(),
        ]);

        return response()->json(['success' => true, 'data' => $page]);
    }

    /**
     * One SK / SR / Gas In record for the app's edit pages: header, material values and the
     * photos already uploaded, keyed the way the app forms use them. The model's project
     * scope applies, so a record of another project answers 404.
     */
    public function detail(Request $request): JsonResponse
    {
        $module = $this->moduleFromRoute($request);
        [$modelClass, $configKey] = $this->resolve($module);
        $id = $this->recordId($request);

        $record = $modelClass::with(['calonPelanggan:reff_id_pelanggan,nama_pelanggan', 'photoApprovals'])->find($id);
        abort_unless($record, 404, 'Data tidak ditemukan.');

        $dateField = $this->dateField($module);
        $materials = [];
        if (method_exists($record, 'getMaterialValidationRules')) {
            foreach (array_keys($record->getMaterialValidationRules()) as $field) {
                $materials[$field] = $record->{$field};
            }
        }

        // Text fields of the form too (SR operator, Gas In meter readings), under their column names.
        foreach (InputModuleRegistry::form($record->getModuleName())['fields'] as $field) {
            if (! in_array($field, ['notes', 'isometric_source'], true)) {
                $materials[$field] = $record->{$field};
            }
        }

        $slots = array_keys((array) config("jars_photos.modules.$configKey.slots", []));
        $photos = [];
        foreach ($record->photoApprovals as $photo) {
            if (! in_array($photo->photo_field_name, $slots, true)) {
                continue;
            }
            $photos[$photo->photo_field_name] = [
                'url' => $photo->photo_url,
                'status' => $photo->photo_status,
                'rejection_reason' => $photo->rejection_reason,
            ];
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $record->id,
                'reff_id_pelanggan' => $record->reff_id_pelanggan,
                'nama_pelanggan' => $record->calonPelanggan?->nama_pelanggan,
                'tanggal' => optional($record->{$dateField})->format('Y-m-d'),
                'notes' => $record->notes,
                'status' => $record->status,
                'module_status' => $record->module_status,
                // Material counts and text fields (SR jenis_tapping ... nama_operator, Gas In meter readings).
                'materials' => (object) $materials,
                // SK / SR: aplikasi | gambar | scan (HasIsometricSource); null when none was chosen.
                'isometric_source' => $record->isometric_source ?? null,
                // A signed BA locks the header and materials (PUT answers 422); photos and Kirim Data
                // stay open. The message, or null when nothing is locked.
                'data_lock' => $this->dataLock($record),
                // SK / SR: when the pneumatic "start" photo was taken (Y-m-d H:i:s, app time zone), so the
                // "finish" stamp can print it; null when unknown. Sent back as pneumatic_start_at.
                'pneumatic_start_at' => $record->pneumatic_start_at?->format('Y-m-d H:i:s'),
                // SK only: conversion appliances of the customer's project with the counts
                // ([{kode, nama, satuan, jumlah}], jumlah null = not filled); sent back as konversi[kode].
                'conversion_items' => $record instanceof SkData
                    ? app(SkConversionService::class)->formItems((string) $record->reff_id_pelanggan, $record)
                    : [],
                'photos' => (object) $photos,
            ],
        ]);
    }

    /**
     * DELETE /{sk|sr|gas-in}/{id}/photos/{slot}: removes one uploaded photo (its approval row and
     * its file on local disk), then recomputes the module status from the photos left.
     * Same rule as editing: not on a record the model says cannot be edited (e.g. completed).
     */
    public function deletePhoto(Request $request, FileUploadService $uploader): JsonResponse
    {
        $module = $this->moduleFromRoute($request);
        [$modelClass, $configKey] = $this->resolve($module);
        $id = $this->recordId($request);
        $slot = (string) $request->route('slot');

        $record = $modelClass::find($id);
        abort_unless($record, 404, 'Data tidak ditemukan.');

        if (method_exists($record, 'canEdit') && ! $record->canEdit()) {
            return response()->json([
                'success' => false,
                'message' => 'Foto tidak bisa dihapus. Status: '.($record->module_status ?? $record->status),
            ], 422);
        }

        $photo = $record->photoApprovals()->where('photo_field_name', $slot)->first();
        abort_unless($photo, 404, 'Foto tidak ditemukan.');

        DB::transaction(fn () => $photo->delete());

        // Files last: a failed file delete must not keep the row (the helper only logs it).
        $uploader->deleteExistingPhoto($record->reff_id_pelanggan, $configKey, $slot);

        try {
            $record->refresh()->syncModuleStatusFromPhotos();
        } catch (\Throwable $e) {
            Log::info('syncModuleStatusFromPhotos after photo delete soft-failed', ['err' => $e->getMessage()]);
        }

        return response()->json(['success' => true, 'message' => 'Foto dihapus.']);
    }

    /** The signed-BA lock of the record's header and materials (BaseModuleModel::editBlockReason). */
    private function dataLock(BaseModuleModel $record): ?string
    {
        $lock = app(BaSignatureService::class)->getEditLockStatus(
            (string) $record->reff_id_pelanggan,
            InputModuleRegistry::form($record->getModuleName())['material_lock'],
        );

        return $lock['locked'] ? $lock['message'] : null;
    }

    /**
     * POST /{sk|sr|gas-in}/{id}/submit: sends the record's draft photos for review once every
     * required photo is uploaded. The app signs the BA (customer, then officer) before it sends,
     * so a signed BA does not block this: only a status that forbids editing does.
     */
    public function submit(Request $request, PhotoApprovalService $photos): JsonResponse
    {
        $module = $this->moduleFromRoute($request);
        [$modelClass] = $this->resolve($module);
        $id = $this->recordId($request);

        $record = $modelClass::find($id);
        abort_unless($record, 404, 'Data tidak ditemukan.');

        if (method_exists($record, 'canEdit') && ! $record->canEdit()) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak diizinkan untuk mengubah data ini. Status: '.($record->module_status ?? $record->status),
            ], 422);
        }

        try {
            $sent = $photos->submitDrafts($record, (int) $request->user()->id);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'sent' => $sent,
            'module_status' => $record->refresh()->module_status,
            'message' => $sent > 0 ? 'Foto draft dikirim untuk review.' : 'Tidak ada foto draft.',
        ]);
    }

    private function dateField(string $module): string
    {
        return match ($module) {
            'sk' => 'tanggal_instalasi',
            'sr' => 'tanggal_pemasangan',
            'gas-in' => 'tanggal_gas_in',
        };
    }

    /** Find a module record by customer reff id (the web version redirects). */
    public function byReff(Request $request, string $reffId): JsonResponse
    {
        $module = $this->moduleFromRoute($request);
        [$modelClass] = $this->resolve($module);

        $id = strtoupper(trim($reffId));
        $record = $modelClass::where('reff_id_pelanggan', $id)->first();

        if (! $record && ctype_digit($id)) {
            $record = $modelClass::whereRaw('CAST(reff_id_pelanggan AS UNSIGNED) = ?', [(int) $id])->first();
        }

        if (! $record) {
            return response()->json([
                'success' => false,
                'message' => "Data {$module} untuk reff id '{$reffId}' tidak ditemukan.",
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $record->id,
                'reff_id_pelanggan' => $record->reff_id_pelanggan,
                'module_status' => $record->module_status,
                'status' => $record->status,
            ],
        ]);
    }

    /**
     * Record id of the route ({sk}, {sr} or {gasIn}). {gasIn} is bound to GasInData by
     * Route::model (AppServiceProvider), so it can arrive as the model instead of the id.
     */
    private function recordId(Request $request): int
    {
        $value = collect($request->route()->parameters())->except('slot')->first();

        return (int) ($value instanceof Model ? $value->getKey() : $value);
    }

    private function moduleFromRoute(Request $request): string
    {
        // Route names look like api.v1.sk.by-reff
        return explode('.', (string) $request->route()->getName())[2] ?? '';
    }

    private function resolve(string $module): array
    {
        abort_unless(isset(self::MODULES[$module]), 404, 'Modul tidak dikenal.');

        return self::MODULES[$module];
    }
}
