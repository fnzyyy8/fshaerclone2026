<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Models\BaSignature;
use App\Models\CalonPelanggan;
use App\Services\BaSignatureService;
use App\Services\CustomerDocumentService;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Tugas Anda" for the mobile app: BA documents (Dibuat oleh & Pelaksana Tugas) whose customer
 * signature the user collected. Same rules as Web/UserTaskController; revoking stays web-only.
 */
class TaskController extends ApiController
{
    public function __construct(private readonly BaSignatureService $signatures) {}

    /** Every task of the user, pending and signed, plus whether a signature is set in My Profile. */
    public function index(Request $request): JsonResponse
    {
        return $this->ok($this->payload($request));
    }

    /** Signs the chosen documents with the signature from My Profile. */
    public function sign(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['integer'],
        ], [
            'items.required' => 'Pilih minimal satu dokumen untuk ditandatangani.',
            'items.min' => 'Pilih minimal satu dokumen untuk ditandatangani.',
        ]);

        // A missing signature throws a ValidationException: answered as 422 with its message.
        $result = $this->signatures->signOfficerTasksForUser(
            user: $request->user(),
            customerSignatureIds: $validated['items'],
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        if ($result['signed_count'] === 0) {
            return ApiResponse::error(
                'Tidak ada dokumen yang dapat ditandatangani. Pastikan dokumen tersebut diajukan oleh akun Anda dan belum ditandatangani.',
                422,
            );
        }

        $message = $result['signed_count'] === 1
            ? '1 dokumen berhasil ditandatangani.'
            : $result['signed_count'].' dokumen berhasil ditandatangani.';
        if ($result['missing_signatures'] !== []) {
            $message .= ' '.BaSignatureService::missingSignatureMessage($result['missing_signatures'], $request->user());
        }

        return $this->ok($this->payload($request), $message);
    }

    /** The BA PDF, only for the user who collected the customer's signature. */
    public function preview(
        Request $request,
        CalonPelanggan $customer,
        string $baType,
        CustomerDocumentService $documents,
    ): Response {
        abort_unless(BaSignature::isOfficerSignable($baType), 404, 'Jenis dokumen ini tidak termasuk tugas penandatanganan petugas.');

        $customerSignature = $this->signatures->getSignature(
            $customer->reff_id_pelanggan,
            $baType,
            BaSignature::ROLE_PELANGGAN,
        );
        abort_if(
            ! $customerSignature || ! $this->signatures->isOfficerTaskOf($request->user(), $customer->reff_id_pelanggan, $baType),
            403,
            'Anda hanya dapat melihat dokumen yang tanda tangan pelanggannya Anda ajukan sendiri.',
        );

        return $documents->response($request, $customer, $baType);
    }

    /** @return array{has_signature: bool, pending_count: int, tasks: list<array<string, mixed>>} */
    private function payload(Request $request): array
    {
        $user = $request->user()->fresh() ?? $request->user();
        $tasks = $this->signatures->getOfficerTasksForUser($user);

        return [
            'has_signature' => $user->hasSignature(),
            'pending_count' => collect($tasks)->where('officer_signed', false)->count(),
            'tasks' => $tasks,
        ];
    }
}
