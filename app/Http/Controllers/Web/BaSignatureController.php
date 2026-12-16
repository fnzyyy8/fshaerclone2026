<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\BaSignature;
use App\Models\CalonPelanggan;
use App\Services\BaSignatureService;
use App\Services\CustomerDocumentService;
use Carbon\Carbon;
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
            $this->signatureService->withoutScannedIsometrics($customer->reff_id_pelanggan, $allowedBaTypes)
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
            // Sent by the app when the signature was made offline and is uploaded later.
            'signed_at' => ['nullable', 'date'],
            // Sent by the app when the customer read the offline preview, not the official BA.
            'signed_on_preview' => ['nullable', 'boolean'],
        ], [
            'signature.required' => 'Tanda tangan wajib diisi.',
        ]);

        // Trust the phone's time only within the last 30 days (a wrong clock falls back to now).
        $signedAt = isset($validated['signed_at']) ? Carbon::parse($validated['signed_at']) : null;
        if ($signedAt && ($signedAt->isFuture() || $signedAt->lt(now()->subDays(30)))) {
            $signedAt = null;
        }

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
                userAgent: $request->userAgent(),
                signedAt: $signedAt,
                onPreview: (bool) ($validated['signed_on_preview'] ?? false),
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
        CustomerDocumentService $documents,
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

        // Berita Acara come from the project's Word template, isometric sheets from the drawing.
        // ?download=1 sends the PDF as a file.
        return $documents->response($request, $customer, $baType);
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
