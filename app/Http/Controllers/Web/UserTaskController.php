<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\BaSignature;
use App\Models\CalonPelanggan;
use App\Services\BaSignatureService;
use App\Services\CustomerDocumentService;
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
                'success' => true,
                'has_signature' => $user->hasSignature(),
                'pending_count' => $pendingCount,
                'tasks' => $tasks,
            ]);
        }

        return Inertia::render('tasks/Index', [
            'tasks' => $tasks,
            'officerSignatures' => $this->signatureService->officerSignatures($tasks),
            // Super admin only: the officers they may sign with, themselves first.
            'officerOptions' => $this->signatureService->officerOptions($user),
            'canCancelSignature' => $user->isAdminLike(),
            'userName' => $user->full_name ?: $user->name,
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
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['integer'],
            'officer_id' => ['nullable', 'integer'],
        ], [
            'items.required' => 'Pilih minimal satu dokumen untuk ditandatangani.',
            'items.min' => 'Pilih minimal satu dokumen untuk ditandatangani.',
        ]);

        try {
            $result = $this->signatureService->signOfficerTasksForUser(
                user: $user,
                customerSignatureIds: $validated['items'],
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
                officerId: isset($validated['officer_id']) ? (int) $validated['officer_id'] : null,
            );

            $tasks = $this->signatureService->getOfficerTasksForUser($user);
            $pendingCount = collect($tasks)->where('officer_signed', false)->count();

            if ($result['signed_count'] === 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak ada dokumen yang dapat ditandatangani. Pastikan dokumen tersebut diajukan oleh akun Anda dan belum ditandatangani.',
                    'pending_count' => $pendingCount,
                    'tasks' => $tasks,
                ], 422);
            }

            $message = $result['signed_count'] === 1
                ? '1 dokumen berhasil ditandatangani.'
                : $result['signed_count'].' dokumen berhasil ditandatangani secara otomatis.';
            if ($result['missing_signatures'] !== []) {
                $message .= ' '.BaSignatureService::missingSignatureMessage($result['missing_signatures'], $request->user());
            }
            if ($result['wrong_module'] !== []) {
                $message .= ' Dilewati karena petugas pilihan bukan petugas modulnya: '.implode(', ', $result['wrong_module']).'.';
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'signed_count' => $result['signed_count'],
                'skipped_count' => $result['skipped_count'],
                'signed_ids' => $result['signed_ids'],
                'pending_count' => $pendingCount,
                'tasks' => $tasks,
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?? 'Permintaan tidak valid.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menandatangani dokumen: '.$e->getMessage(),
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
        CustomerDocumentService $documents,
    ) {
        if (! BaSignature::isOfficerSignable($baType)) {
            abort(404, 'Jenis dokumen ini tidak termasuk tugas penandatanganan petugas.');
        }

        // Validasi ketat: hanya pekerja yang mengajukan tanda tangan ke customer yang boleh mengakses preview tugas ini
        $customerSig = $this->signatureService->getSignature(
            $customer->reff_id_pelanggan,
            $baType,
            BaSignature::ROLE_PELANGGAN
        );

        if (! $customerSig || ! $this->signatureService->isOfficerTaskOf($request->user(), $customer->reff_id_pelanggan, $baType)) {
            abort(403, 'Anda hanya dapat melihat dan menandatangani dokumen yang tanda tangan pelanggannya Anda ajukan sendiri.');
        }

        // Same document as the BA signature preview: the project's Word template.
        return $documents->response($request, $customer, $baType);
    }

    /**
     * Batalkan tanda tangan pembuat dokumen (petugas) untuk 1 BA.
     * Hanya dapat dilakukan oleh Admin dan Super Admin.
     */
    public function revoke(Request $request, CalonPelanggan $customer, string $baType): JsonResponse
    {
        $user = $request->user();

        if (! $user->isAdminLike()) {
            return response()->json([
                'success' => false,
                'message' => 'Pembatalan tanda tangan pembuat dokumen hanya dapat dilakukan oleh Admin atau Super Admin.',
            ], 403);
        }

        if (! BaSignature::isOfficerSignable($baType)) {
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

        if (! $deleted) {
            return response()->json([
                'success' => false,
                'message' => 'Tanda tangan pembuat dokumen tidak ditemukan.',
            ], 404);
        }

        $tasks = $this->signatureService->getOfficerTasksForUser($user);
        $pendingCount = collect($tasks)->where('officer_signed', false)->count();

        return response()->json([
            'success' => true,
            'message' => 'Tanda tangan '.BaSignature::officerFunctionLabel($baType).' untuk '.BaSignature::shortLabelFor($baType).' berhasil dibatalkan.',
            'pending_count' => $pendingCount,
            'tasks' => $tasks,
        ]);
    }
}
