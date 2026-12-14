<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\BaSignature;
use App\Models\CalonPelanggan;
use App\Models\GasInData;
use App\Models\SrData;
use App\Services\BaSignatureService;
use App\Services\BaTemplateService;
use App\Services\BeritaAcaraService;
use App\Services\PdfTemplateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BaSignatureController extends Controller
{
    public function __construct(
        protected BaSignatureService $signatureService
    ) {}

    /**
     * Daftar status tanda tangan semua BA milik pelanggan.
     */
    public function index(Request $request, CalonPelanggan $customer): JsonResponse
    {
        $allowedDocTypes = $request->user()->allowedDocumentTypes();
        $allowedBaTypes = [];

        foreach (BaSignature::registry() as $baType => $meta) {
            if (in_array($meta['doc_type'], $allowedDocTypes, true)) {
                $allowedBaTypes[] = $baType;
            }
        }

        $statuses = $this->signatureService->getStatusForCustomer(
            $customer->reff_id_pelanggan,
            $allowedBaTypes
        );

        return response()->json([
            'success' => true,
            'customer' => [
                'reff_id_pelanggan' => $customer->reff_id_pelanggan,
                'nama_pelanggan' => $customer->nama_pelanggan,
            ],
            'signatures' => $statuses,
        ]);
    }

    /**
     * Status tanda tangan untuk 1 jenis BA spesifik.
     */
    public function show(Request $request, CalonPelanggan $customer, string $baType): JsonResponse
    {
        $this->authorizeBaType($request, $baType);

        $statuses = $this->signatureService->getStatusForCustomer(
            $customer->reff_id_pelanggan,
            [$baType]
        );

        return response()->json([
            'success' => true,
            'data' => $statuses[$baType] ?? null,
        ]);
    }

    /**
     * Simpan tanda tangan pelanggan untuk 1 jenis BA spesifik.
     */
    public function store(Request $request, CalonPelanggan $customer, string $baType): JsonResponse
    {
        $this->authorizeBaType($request, $baType);

        $readiness = $this->signatureService->checkReadiness($customer, $baType);
        if (! $readiness['ready']) {
            return response()->json([
                'success' => false,
                'message' => $readiness['reason'] ?? 'Dokumen belum siap untuk ditandatangani.',
            ], 422);
        }

        $validated = $request->validate([
            'signature' => ['required', 'string'],
            'signer_name' => ['nullable', 'string', 'max:150'],
            'signer_role' => ['nullable', 'string', 'in:pelanggan,petugas,instalatur'],
        ], [
            'signature.required' => 'Tanda tangan wajib diisi.',
        ]);

        $signerRole = $validated['signer_role'] ?? BaSignature::ROLE_PELANGGAN;

        // Mencegah non-admin menimpa/mengganti tanda tangan yang sudah ada
        if (
            $this->signatureService->hasSignature($customer->reff_id_pelanggan, $baType, $signerRole)
            && ! $request->user()->isAdminLike()
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Tanda tangan sudah tersimpan. Pembatalan atau penggantian tanda tangan hanya dapat dilakukan oleh Admin atau Super Admin.',
            ], 403);
        }

        // Aturan berantai: TTD pelanggan tidak bisa diganti selama TTD pembuat dokumen masih aktif
        if (
            $signerRole === BaSignature::ROLE_PELANGGAN
            && $this->signatureService->hasSignature($customer->reff_id_pelanggan, $baType, BaSignature::ROLE_PETUGAS)
        ) {
            $fnLabel = BaSignature::officerFunctionLabel($baType);

            return response()->json([
                'success' => false,
                'message' => "Tanda tangan pelanggan tidak dapat diubah sebelum tanda tangan {$fnLabel} dibatalkan terlebih dahulu.",
            ], 422);
        }

        try {
            $sig = $this->signatureService->saveSignature(
                reffId: $customer->reff_id_pelanggan,
                baType: $baType,
                base64Data: $validated['signature'],
                signerName: $validated['signer_name'] ?? $customer->nama_pelanggan,
                signerRole: $signerRole,
                userId: $request->user()?->id,
                ipAddress: $request->ip(),
                userAgent: $request->userAgent()
            );

            $statuses = $this->signatureService->getStatusForCustomer(
                $customer->reff_id_pelanggan,
                [$baType],
                $sig->signer_role
            );

            return response()->json([
                'success' => true,
                'message' => 'Tanda tangan '.BaSignature::shortLabelFor($baType).' berhasil disimpan.',
                'data' => $statuses[$baType] ?? null,
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?? 'Data tanda tangan tidak valid.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan tanda tangan: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Batalkan / hapus tanda tangan pelanggan atau pembuat dokumen (petugas).
     * Hanya dapat dilakukan oleh Admin dan Super Admin.
     */
    public function destroy(Request $request, CalonPelanggan $customer, string $baType): JsonResponse
    {
        if (! $request->user()->isAdminLike()) {
            return response()->json([
                'success' => false,
                'message' => 'Pembatalan tanda tangan hanya dapat dilakukan oleh Admin atau Super Admin.',
            ], 403);
        }

        if (! BaSignature::isValidType($baType)) {
            abort(404, 'Jenis Berita Acara tidak dikenal.');
        }

        $validated = $request->validate([
            'signer_role' => ['nullable', 'string', 'in:pelanggan,petugas,instalatur'],
        ]);

        $role = $validated['signer_role'] ?? BaSignature::ROLE_PELANGGAN;

        try {
            $this->signatureService->deleteSignature($customer->reff_id_pelanggan, $baType, $role);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?? 'Pembatalan tanda tangan tidak diizinkan.',
                'errors' => $e->errors(),
            ], 422);
        }

        $roleLabel = $role === BaSignature::ROLE_PETUGAS
            ? BaSignature::officerFunctionLabel($baType)
            : 'Pelanggan';

        $statuses = $this->signatureService->getStatusForCustomer(
            $customer->reff_id_pelanggan,
            [$baType]
        );

        $pendingCount = $this->signatureService->countPendingOfficerTasks($request->user()->id);

        return response()->json([
            'success' => true,
            'message' => 'Tanda tangan '.$roleLabel.' untuk '.BaSignature::shortLabelFor($baType).' berhasil dibatalkan.',
            'data' => $statuses[$baType] ?? null,
            'pending_count' => $pendingCount,
        ]);
    }

    /**
     * Serve gambar PNG tanda tangan untuk preview di UI.
     */
    public function image(Request $request, CalonPelanggan $customer, string $baType)
    {
        $this->authorizeBaType($request, $baType);

        $role = $request->query('role', BaSignature::ROLE_PELANGGAN);
        $sig = $this->signatureService->getSignature($customer->reff_id_pelanggan, $baType, $role);

        if (! $sig || ! $sig->fileExists()) {
            abort(404, 'Tanda tangan tidak ditemukan.');
        }

        return response()->file($sig->getAbsolutePath(), [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        ]);
    }

    /**
     * Preview dokumen PDF Berita Acara secara inline sebelum (atau sesudah) ditandatangani.
     * Menjamin pelanggan selalu dapat membaca dokumen BA terlebih dahulu sebelum membubuhkan tanda tangan.
     */
    public function preview(
        Request $request,
        CalonPelanggan $customer,
        string $baType,
        BeritaAcaraService $beritaAcaraService,
        PdfTemplateService $pdfTemplateService,
        BaTemplateService $baTemplates,
    ) {
        $this->authorizeBaType($request, $baType);

        $readiness = $this->signatureService->checkReadiness($customer, $baType);
        if (! $readiness['ready']) {
            $reason = $readiness['reason'] ?? 'Dokumen belum siap untuk di-preview.';
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $reason,
                ], 422);
            }

            return redirect()
                ->route('customers.show', $customer->reff_id_pelanggan)
                ->with('error', $reason);
        }

        // Berita Acara come from the Word template uploaded on the project page; isometric
        // drawings are still generated below. ?download=1 sends the PDF as a file.
        if (! in_array($baType, [BaSignature::ISO_SK, BaSignature::ISO_SR], true)) {
            $template = $baTemplates->templateFor($customer, $baType);
            if (! $template) {
                $message = $baTemplates->missingMessage($customer, $baType);

                return $request->expectsJson()
                    ? response()->json(['success' => false, 'missing_template' => true, 'message' => $message], 409)
                    : back()->with('error', $message);
            }

            try {
                $pdf = $baTemplates->render($template, $customer, $empty);
            } catch (\Throwable $e) {
                report($e);
                $message = 'Berita Acara gagal dibuat dari template. Coba lagi beberapa saat.';

                return $request->expectsJson()
                    ? response()->json(['success' => false, 'message' => $message], 503)
                    : back()->with('error', $message);
            }

            $filename = sprintf('%s_%s.pdf', BaSignature::shortLabelFor($baType), $customer->reff_id_pelanggan);

            return response($pdf, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.str_replace(' ', '_', $filename).'"',
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                // Placeholders without data, shown as a reminder by PdfPagesViewer.
                'X-Document-Empty-Fields' => rawurlencode(json_encode($empty)),
            ]);
        }

        if ($baType === BaSignature::BA_SK) {
            $sk = $customer->skData;
            if ($sk) {
                $result = $beritaAcaraService->generateSkBeritaAcara($sk, false);
                if ($result['success']) {
                    return $result['pdf']->stream($result['filename']);
                }
            }

            $result = $pdfTemplateService->generateBaSk($customer, false);
            if (! $result['success']) {
                abort(422, $result['message'] ?? 'Gagal memuat preview BA SK.');
            }

            return response()->file($result['path'], [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$result['filename'].'"',
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            ])->deleteFileAfterSend(true);
        }

        if ($baType === BaSignature::BA_MGRT) {
            $result = $pdfTemplateService->generateBaMgrt($customer, false);
            if (! $result['success']) {
                abort(422, $result['message'] ?? 'Gagal memuat preview BA MGRT.');
            }

            return response()->file($result['path'], [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$result['filename'].'"',
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            ])->deleteFileAfterSend(true);
        }

        if ($baType === BaSignature::BA_SR) {
            $sr = $customer->srData ?? tap(new SrData([
                'reff_id_pelanggan' => $customer->reff_id_pelanggan,
                'tanggal_pemasangan' => now(),
            ]), fn (SrData $m) => $m->setRelation('calonPelanggan', $customer));

            $result = $beritaAcaraService->generateSrBeritaAcara($sr, false);
            if (! $result['success']) {
                abort(422, $result['message'] ?? 'Gagal memuat preview BA SR.');
            }

            return $result['pdf']->stream($result['filename']);
        }

        if ($baType === BaSignature::BA_GAS_IN) {
            $gasIn = $customer->gasInData ?? tap(new GasInData([
                'reff_id_pelanggan' => $customer->reff_id_pelanggan,
                'tanggal_gas_in' => now(),
                'status' => 'draft',
            ]), fn (GasInData $m) => $m->setRelation('calonPelanggan', $customer));

            $result = $beritaAcaraService->generateGasInBeritaAcara($gasIn, false);
            if (! $result['success']) {
                abort(422, $result['message'] ?? 'Gagal memuat preview BA Gas In.');
            }

            return $result['pdf']->stream($result['filename']);
        }

        if (in_array($baType, [BaSignature::ISO_SK, BaSignature::ISO_SR], true)) {
            $isoModule = $baType === BaSignature::ISO_SK ? 'sk' : 'sr';

            return app(IsometricDrawingController::class)->pdf($request, $customer->reff_id_pelanggan, $isoModule);
        }

        abort(404, 'Preview untuk jenis Berita Acara ini belum tersedia.');
    }

    protected function authorizeBaType(Request $request, string $baType): void
    {
        if (! BaSignature::isValidType($baType)) {
            abort(404, 'Jenis Berita Acara tidak dikenal.');
        }

        $meta = BaSignature::registry()[$baType];
        $allowedDocTypes = $request->user()->allowedDocumentTypes();

        if (! in_array($meta['doc_type'], $allowedDocTypes, true)) {
            abort(403, 'Anda tidak memiliki akses untuk tanda tangan '.$meta['short_label'].'.');
        }
    }
}
