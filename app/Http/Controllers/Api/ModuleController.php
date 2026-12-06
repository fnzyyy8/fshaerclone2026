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

    /** Accessible projects, for the customer registration form. */
    public function projects(Request $request): JsonResponse
    {
        $projects = $request->user()->accessibleProjects()->map(fn ($p) => [
            'id' => $p->id,
            'nama_proyek' => $p->nama_proyek,
            'kode_proyek' => $p->kode_proyek,
            'nomor_spk' => $p->nomor_spk,
            'tanggal_mulai' => $p->tanggal_mulai,
            'tanggal_selesai' => $p->tanggal_selesai,
            'has_padukuhan_detail' => (bool) $p->has_padukuhan_detail,
        ])->values();

        return response()->json(['success' => true, 'data' => $projects]);
    }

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
                $materials[] = [
                    'field' => $field,
                    'label' => $labels[$field] ?? $field,
                    'required' => in_array('required', $rules, true),
                    'rules' => array_values(array_filter($rules, 'is_string')),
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
