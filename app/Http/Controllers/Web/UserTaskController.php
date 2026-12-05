<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\BaSignature;
use App\Models\CalonPelanggan;
use App\Models\SrData;
use App\Services\BaSignatureService;
use App\Services\BeritaAcaraService;
use App\Services\PdfTemplateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserTaskController extends Controller
{
    public function __construct(
        protected BaSignatureService $signatureService
    ) {}

    /**
     * Halaman Tugas Anda: daftar dokumen BA (Dibuat oleh & Pelaksana Tugas)
     * milik pekerja yang mengajukan tanda tangan kepada customer.
     */
    public function index(Request $request): Response|JsonResponse
    {
        $user = $request->user();
        $tasks = $this->signatureService->getOfficerTasksForUser($user);

        if ($request->expectsJson() && ! $request->inertia()) {
            $pendingCount = collect($tasks)->where('officer_signed', false)->count();

            return response()->json([
                'success'       => true,
                'has_signature' => $user->hasSignature(),
                'pending_count' => $pendingCount,
                'tasks'         => $tasks,
            ]);
        }

        return Inertia::render('tasks/Index', [
            'tasks'              => $tasks,
            'hasSignature'       => $user->hasSignature(),
            'canCancelSignature' => $user->isAdminLike(),
            'signatureUrl'       => $user->getSignatureImageUrl(),
            'userName'           => $user->full_name ?: $user->name,
        ]);
    }

    /**
     * Tandatangani dokumen terpilih (atau seluruh dokumen pending) dalam satu klik
     * menggunakan tanda tangan pribadi di My Profile.
     * Hanya pekerja yang mengajukan tanda tangan kepada customer yang dapat menandatangani.
     */
    public function sign(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'items'   => ['required', 'array', 'min:1'],
            'items.*' => ['integer'],
        ], [
            'items.required' => 'Pilih minimal satu dokumen untuk ditandatangani.',
            'items.min'      => 'Pilih minimal satu dokumen untuk ditandatangani.',
        ]);

        try {
            $result = $this->signatureService->signOfficerTasksForUser(
                user: $user,
                customerSignatureIds: $validated['items'],
                ipAddress: $request->ip(),
                userAgent: $request->userAgent()
            );

            $tasks = $this->signatureService->getOfficerTasksForUser($user);
            $pendingCount = collect($tasks)->where('officer_signed', false)->count();

            if ($result['signed_count'] === 0) {
                return response()->json([
                    'success'       => false,
                    'message'       => 'Tidak ada dokumen yang dapat ditandatangani. Pastikan dokumen tersebut diajukan oleh akun Anda dan belum ditandatangani.',
                    'pending_count' => $pendingCount,
                    'tasks'         => $tasks,
                ], 422);
            }

            $message = $result['signed_count'] === 1
                ? '1 dokumen berhasil ditandatangani.'
                : $result['signed_count'] . ' dokumen berhasil ditandatangani secara otomatis.';

            return response()->json([
                'success'       => true,
                'message'       => $message,
                'signed_count'  => $result['signed_count'],
                'skipped_count' => $result['skipped_count'],
                'signed_ids'    => $result['signed_ids'],
                'pending_count' => $pendingCount,
                'tasks'         => $tasks,
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?? 'Permintaan tidak valid.',
                'errors'  => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menandatangani dokumen: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Preview dokumen PDF Berita Acara milik user (hanya untuk pekerja yang mengajukan TTD ke customer).
     */
    public function preview(
        Request $request,
        CalonPelanggan $customer,
        string $baType,
        BeritaAcaraService $beritaAcaraService,
        PdfTemplateService $pdfTemplateService
    ) {
        if (!BaSignature::isOfficerSignable($baType)) {
            abort(404, 'Jenis dokumen ini tidak termasuk tugas penandatanganan petugas.');
        }

        // Validasi ketat: hanya pekerja yang mengajukan tanda tangan ke customer yang boleh mengakses preview tugas ini
        $customerSig = $this->signatureService->getSignature(
            $customer->reff_id_pelanggan,
            $baType,
            BaSignature::ROLE_PELANGGAN
        );

        if (!$customerSig || (int) $customerSig->signed_by_user_id !== (int) $request->user()->id) {
            abort(403, 'Anda hanya dapat melihat dan menandatangani dokumen yang tanda tangan pelanggannya Anda ajukan sendiri.');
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
            if (!$result['success']) {
                abort(422, $result['message'] ?? 'Gagal memuat preview BA SK.');
            }

            return response()->file($result['path'], [
                'Content-Type'        => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $result['filename'] . '"',
                'Cache-Control'       => 'no-store, no-cache, must-revalidate, max-age=0',
            ])->deleteFileAfterSend(true);
        }

        if ($baType === BaSignature::BA_MGRT) {
            $result = $pdfTemplateService->generateBaMgrt($customer, false);
            if (!$result['success']) {
                abort(422, $result['message'] ?? 'Gagal memuat preview BA MGRT.');
            }

            return response()->file($result['path'], [
                'Content-Type'        => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $result['filename'] . '"',
                'Cache-Control'       => 'no-store, no-cache, must-revalidate, max-age=0',
            ])->deleteFileAfterSend(true);
        }

        if ($baType === BaSignature::BA_SR) {
            $sr = $customer->srData ?? tap(new SrData([
                'reff_id_pelanggan'  => $customer->reff_id_pelanggan,
                'tanggal_pemasangan' => now(),
            ]), fn (SrData $m) => $m->setRelation('calonPelanggan', $customer));

            $result = $beritaAcaraService->generateSrBeritaAcara($sr, false);
            if (!$result['success']) {
                abort(422, $result['message'] ?? 'Gagal memuat preview BA SR.');
            }

            return $result['pdf']->stream($result['filename']);
        }

        if (in_array($baType, [BaSignature::ISO_SK, BaSignature::ISO_SR], true)) {
            $isoModule = $baType === BaSignature::ISO_SK ? 'sk' : 'sr';
            return app(IsometricDrawingController::class)->pdf($request, $customer->reff_id_pelanggan, $isoModule);
        }

        abort(404, 'Preview dokumen tidak tersedia.');
    }

    /**
     * Batalkan tanda tangan pembuat dokumen (petugas) untuk 1 BA.
     * Hanya dapat dilakukan oleh Admin dan Super Admin.
     */
    public function revoke(Request $request, CalonPelanggan $customer, string $baType): JsonResponse
    {
        $user = $request->user();

        if (!$user->isAdminLike()) {
            return response()->json([
                'success' => false,
                'message' => 'Pembatalan tanda tangan pembuat dokumen hanya dapat dilakukan oleh Admin atau Super Admin.',
            ], 403);
        }

        if (!BaSignature::isOfficerSignable($baType)) {
            return response()->json([
                'success' => false,
                'message' => 'Jenis dokumen tidak valid.',
            ], 404);
        }

        $deleted = $this->signatureService->deleteSignature(
            $customer->reff_id_pelanggan,
            $baType,
            BaSignature::ROLE_PETUGAS
        );

        if (!$deleted) {
            return response()->json([
                'success' => false,
                'message' => 'Tanda tangan pembuat dokumen tidak ditemukan.',
            ], 404);
        }

        $tasks = $this->signatureService->getOfficerTasksForUser($user);
        $pendingCount = collect($tasks)->where('officer_signed', false)->count();

        return response()->json([
            'success'       => true,
            'message'       => 'Tanda tangan ' . BaSignature::officerFunctionLabel($baType) . ' untuk ' . BaSignature::shortLabelFor($baType) . ' berhasil dibatalkan.',
            'pending_count' => $pendingCount,
            'tasks'         => $tasks,
        ]);
    }
}
