<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GasInData;
use App\Models\SkData;
use App\Models\SrData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Mobile-only helpers around the SK / SR / Gas In modules. Create, update and
 * photo upload go through the shared Web controllers, so the business rules
 * stay in one place; this controller only adds what the web pages get from
 * Blade (form definitions) or from a redirect (lookup by reff id).
 */
class ModuleController extends Controller
{
    /** API module slug => [model class, config key in aergas_photos.modules]. */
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
        foreach ((array) config("aergas_photos.modules.$configKey.slots", []) as $key => $rule) {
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
        'review' => ['ai_validation', 'tracer_review', 'cgp_review'],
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
        $totalPhotos = count((array) config("aergas_photos.modules.$configKey.slots", []));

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
