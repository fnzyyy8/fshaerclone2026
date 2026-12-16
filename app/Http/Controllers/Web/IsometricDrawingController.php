<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\BaSignature;
use App\Models\CalonPelanggan;
use App\Models\IsometricDrawing;
use App\Services\BaSignatureService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class IsometricDrawingController extends Controller
{
    /**
     * Ambil data isometrik yang sudah tersimpan untuk 1 pelanggan + modul (sk / sr).
     */
    public function show(string $reffId, string $module): JsonResponse
    {
        $module = strtolower($module);
        if (! in_array($module, ['sk', 'sr'], true)) {
            return response()->json(['success' => false, 'message' => 'Modul tidak valid.'], 422);
        }

        $customer = CalonPelanggan::where('reff_id_pelanggan', $reffId)->firstOrFail();
        $drawing = IsometricDrawing::where('reff_id_pelanggan', $customer->reff_id_pelanggan)
            ->where('module_name', $module)
            ->first();

        return response()->json([
            'success' => true,
            'data' => $drawing,
            'specs' => AppSetting::getIsometricAsmeSpecs(),
        ]);
    }

    /**
     * Simpan / perbarui gambar isometrik (JSON + SVG + BOM) untuk pelanggan & modul (sk / sr).
     */
    public function store(Request $request, string $reffId, string $module): JsonResponse
    {
        $module = strtolower($module);
        if (! in_array($module, ['sk', 'sr'], true)) {
            return response()->json(['success' => false, 'message' => 'Modul tidak valid.'], 422);
        }

        $customer = CalonPelanggan::where('reff_id_pelanggan', $reffId)->firstOrFail();

        // Kunci pengeditan gambar jika tanda tangan Isometrik sudah ada (pelanggan / petugas)
        $isoBaType = $module === 'sk' ? BaSignature::ISO_SK : BaSignature::ISO_SR;
        $lock = app(BaSignatureService::class)->getEditLockStatus($customer->reff_id_pelanggan, [$isoBaType]);
        if ($lock['locked']) {
            return response()->json([
                'success' => false,
                'message' => $lock['message'],
            ], 422);
        }

        $validated = $request->validate([
            'drawing_number' => ['nullable', 'string', 'max:100'],
            'drawing_json' => ['required', 'array'],
            'svg_markup' => ['required', 'string', 'max:500000'],
            'bom_json' => ['nullable', 'array'],
            'north_angle' => ['nullable', 'integer', 'in:0,90,180,270'],
            'design_code' => ['nullable', 'string', 'max:80'],
            'revision' => ['nullable', 'string', 'max:10'],
            'spec_overrides_json' => ['nullable', 'array'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $specs = AppSetting::getIsometricAsmeSpecs();

        $existing = IsometricDrawing::where('reff_id_pelanggan', $customer->reff_id_pelanggan)
            ->where('module_name', $module)
            ->first();

        $inputDrawingNumber = array_key_exists('drawing_number', $validated)
            ? (trim((string) $validated['drawing_number']) ?: null)
            : $existing?->drawing_number;

        $payload = [
            'drawing_number' => $inputDrawingNumber,
            'revision' => $validated['revision'] ?? ($existing?->revision ?? '0'),
            'design_code' => $validated['design_code'] ?? ($specs['design_code'] ?? 'ASME B31.3'),
            'north_angle' => (int) ($validated['north_angle'] ?? 0),
            'drawing_json' => $validated['drawing_json'],
            'svg_markup' => $validated['svg_markup'],
            'bom_json' => $validated['bom_json'] ?? [],
            'spec_overrides_json' => $validated['spec_overrides_json'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'updated_by' => Auth::id(),
        ];

        if ($existing) {
            $existing->update($payload);
            $drawing = $existing->fresh();
        } else {
            $payload['reff_id_pelanggan'] = $customer->reff_id_pelanggan;
            $payload['module_name'] = $module;
            $payload['created_by'] = Auth::id();
            $drawing = IsometricDrawing::create($payload);
        }

        return response()->json([
            'success' => true,
            'message' => 'Gambar Isometrik '.strtoupper($module).' berhasil disimpan.',
            'data' => $drawing,
            'preview_url' => route('isometrics.pdf', ['reffId' => $customer->reff_id_pelanggan, 'module' => $module]),
            'download_url' => route('isometrics.pdf', ['reffId' => $customer->reff_id_pelanggan, 'module' => $module, 'download' => 1]),
        ]);
    }

    /**
     * Generate PDF Engineering Sheet (A4 Landscape) lengkap dengan gambar isometrik vektor + BOM ASME B31.3.
     */
    public function pdf(Request $request, string $reffId, string $module)
    {
        [$pdf, $filename] = $this->buildPdf($reffId, $module);

        if ($request->boolean('download')) {
            return $pdf->download($filename);
        }

        return $pdf->stream($filename);
    }

    /**
     * The engineering sheet of a customer's SK / SR isometric drawing, with its file name.
     * Also used for the customers' bulk document downloads (CustomerDocumentService).
     *
     * @return array{0: \Barryvdh\DomPDF\PDF, 1: string}
     */
    public function buildPdf(string $reffId, string $module): array
    {
        $module = strtolower($module);
        if (! in_array($module, ['sk', 'sr'], true)) {
            abort(404, 'Modul isometrik tidak valid.');
        }

        $customer = CalonPelanggan::with(['project', 'skData', 'srData'])
            ->where('reff_id_pelanggan', $reffId)
            ->firstOrFail();

        $drawing = IsometricDrawing::with(['createdBy', 'updatedBy'])
            ->where('reff_id_pelanggan', $customer->reff_id_pelanggan)
            ->where('module_name', $module)
            ->first();

        $specs = AppSetting::getIsometricAsmeSpecs();
        if ($drawing && is_array($drawing->spec_overrides_json)) {
            $specs = array_replace_recursive($specs, $drawing->spec_overrides_json);
        }

        $bomRows = $this->buildAsmeBom($customer, $module, $drawing, $specs);

        // Ambil tanda tangan digital khusus Isometrik (iso_sk / iso_sr) untuk Pelanggan & Pembuat Dokumen (PGAS)
        $sigService = app(BaSignatureService::class);
        $baType = $module === 'sk' ? BaSignature::ISO_SK : BaSignature::ISO_SR;
        $custSig = $sigService->getSignature($customer->reff_id_pelanggan, $baType, BaSignature::ROLE_PELANGGAN);
        $offSig = $sigService->getSignature($customer->reff_id_pelanggan, $baType, BaSignature::ROLE_PETUGAS);

        $svgDataUri = null;
        if ($drawing && ! empty($drawing->svg_markup)) {
            $svgDataUri = 'data:image/svg+xml;base64,'.base64_encode($drawing->svg_markup);
        }

        $moduleData = $module === 'sk' ? $customer->skData : $customer->srData;
        if ($moduleData) {
            $moduleData->loadMissing(['tracerApprovedBy', 'cgpApprovedBy']);
        }
        $drawingNumber = trim((string) ($drawing?->drawing_number ?? '')) ?: '-';
        $lineNumber = trim((string) ($drawing?->drawing_json['line_number'] ?? '')) ?: '-';
        $spoolNumber = trim((string) ($drawing?->drawing_json['spool_number'] ?? '')) ?: 'SP-001';

        $checkedByName = $moduleData?->tracerApprovedBy?->full_name
            ?: $moduleData?->tracerApprovedBy?->name
            ?: '';
        $approvedByName = $moduleData?->cgpApprovedBy?->full_name
            ?: $moduleData?->cgpApprovedBy?->name
            ?: '';

        $pdf = Pdf::loadView('documents.isometric-asme-b313', [
            'customer' => $customer,
            'project' => $customer->project,
            'module' => $module,
            'moduleData' => $moduleData,
            'drawing' => $drawing,
            'drawingNumber' => $drawingNumber,
            'lineNumber' => $lineNumber,
            'spoolNumber' => $spoolNumber,
            'svgDataUri' => $svgDataUri,
            'bomRows' => $bomRows,
            'specs' => $specs,
            'customerSignature' => $custSig?->getDataUri(),
            'customerSignerName' => $custSig?->signer_name ?: $customer->nama_pelanggan,
            'customerSignedAt' => $custSig?->signed_at,
            'officerSignature' => $offSig?->getDataUri(),
            'officerSignerName' => $offSig?->signer_name
                ?: ($drawing?->updatedBy?->full_name ?: $drawing?->updatedBy?->name ?: Auth::user()?->full_name ?: Auth::user()?->name),
            'officerSignedAt' => $offSig?->signed_at,
            'checkedByName' => $checkedByName,
            'approvedByName' => $approvedByName,
            // 600px-wide copies: dompdf took over 2 s to decode the full-size transparent PNGs.
            'pgnSolutionLogoPath' => public_path('assets/pdf/PGN_Solution_Logo.png'),
            'pertaminaLogoPath' => public_path('assets/pdf/PGN.png'),
        ]);

        $pdf->setPaper('A4', 'landscape');
        $filename = sprintf('ISOMETRIK_%s_%s.pdf', strtoupper($module), $customer->reff_id_pelanggan);

        return [$pdf, $filename];
    }

    /**
     * Susun tabel Bill of Materials (BOM) berstandar ASME B31.3:
     * Prioritaskan data aktual dari form material SK/SR (jika ada), lalu gabungkan item dari gambar isometrik.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function buildAsmeBom(CalonPelanggan $customer, string $module, ?IsometricDrawing $drawing, array $specs): array
    {
        $specMaterials = $specs['materials'] ?? [];
        $moduleData = $module === 'sk' ? $customer->skData : $customer->srData;
        $drawingBom = is_array($drawing?->bom_json) ? $drawing->bom_json : [];

        // Index quantity dari drawing BOM
        $drawingQtyMap = [];
        foreach ($drawingBom as $item) {
            $field = $item['field'] ?? null;
            if ($field) {
                $drawingQtyMap[$field] = (float) ($item['qty'] ?? 0);
            }
        }

        $rows = [];
        $no = 1;
        foreach ($specMaterials as $field => $meta) {
            if (($meta['module'] ?? '') !== $module) {
                continue;
            }

            // Prioritas: nilai dari form material SK/SR (karena user bisa edit manual), fallback ke hasil gambar isometrik
            $qty = 0.0;
            if ($moduleData && isset($moduleData->{$field}) && (float) $moduleData->{$field} > 0) {
                $qty = (float) $moduleData->{$field};
            } elseif (isset($drawingQtyMap[$field]) && $drawingQtyMap[$field] > 0) {
                $qty = (float) $drawingQtyMap[$field];
            }

            if ($qty <= 0) {
                continue;
            }

            $rows[] = [
                'no' => $no++,
                'field' => $field,
                'label' => $meta['label'] ?? $field,
                'size' => $meta['size'] ?? '-',
                'spec' => $meta['spec'] ?? 'ASME B31.3',
                'schedule' => $meta['schedule'] ?? '-',
                'qty' => $qty,
                'unit' => $meta['unit'] ?? 'pcs',
            ];
        }

        return $rows;
    }

    /**
     * Simpan konfigurasi spesifikasi ASME B31.3 dari halaman System Settings (Admin / Super Admin).
     */
    public function updateAsmeSpecs(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'design_code' => ['required', 'string', 'max:120'],
            'test_standard' => ['required', 'string', 'max:200'],
            'pressure_rating' => ['required', 'string', 'max:150'],
            'general_notes' => ['nullable', 'string', 'max:3000'],
            'materials' => ['nullable', 'array'],
            'materials.*.label' => ['nullable', 'string', 'max:150'],
            'materials.*.size' => ['nullable', 'string', 'max:80'],
            'materials.*.spec' => ['nullable', 'string', 'max:150'],
            'materials.*.schedule' => ['nullable', 'string', 'max:80'],
            'materials.*.unit' => ['nullable', 'string', 'max:20'],
        ]);

        $current = AppSetting::getIsometricAsmeSpecs();
        $current['design_code'] = $validated['design_code'];
        $current['test_standard'] = $validated['test_standard'];
        $current['pressure_rating'] = $validated['pressure_rating'];
        $current['general_notes'] = $validated['general_notes'] ?? $current['general_notes'];

        if (! empty($validated['materials'])) {
            foreach ($validated['materials'] as $field => $mat) {
                if (isset($current['materials'][$field])) {
                    $current['materials'][$field] = array_merge($current['materials'][$field], array_filter($mat, fn ($v) => $v !== null && $v !== ''));
                }
            }
        }

        AppSetting::setIsometricAsmeSpecs($current);

        return response()->json([
            'success' => true,
            'message' => 'Spesifikasi Material Isometrik (ASME B31.3) berhasil disimpan.',
            'data' => $current,
        ]);
    }
}
