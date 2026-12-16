<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Models\User;
use App\Services\UserSignatureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The account's own signature (My Profile) for the mobile app: the one used to sign
 * "Tugas Anda" documents. Same storage and rules as Web/UserSignatureController, without
 * the session; the image comes back as a data URI, so the app needs no extra request.
 */
class ProfileSignatureController extends ApiController
{
    public function __construct(private readonly UserSignatureService $signatures) {}

    public function show(Request $request): JsonResponse
    {
        return $this->ok($this->payload($request->user()));
    }

    /** Drawn on the pad (signature: PNG or SVG data URI) or an uploaded image (signature_file). */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($request->hasFile('signature_file')) {
            $request->validate([
                'signature_file' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
                'remove_white_bg' => ['nullable', 'boolean'],
            ], [
                'signature_file.mimes' => 'Format file harus PNG, JPG, JPEG, atau WEBP.',
                'signature_file.max' => 'Ukuran file maksimal 2MB.',
            ]);

            $user = $this->signatures->saveFromUpload(
                $user,
                $request->file('signature_file'),
                $request->boolean('remove_white_bg', true),
            );
        } else {
            $validated = $request->validate([
                'signature' => ['required', 'string'],
            ], [
                'signature.required' => 'Silakan gambar tanda tangan Anda terlebih dahulu.',
            ]);

            $user = $this->signatures->saveFromBase64($user, $validated['signature']);
        }

        return $this->ok($this->payload($user), 'Tanda tangan Anda berhasil disimpan.');
    }

    public function destroy(Request $request): JsonResponse
    {
        $this->signatures->deleteSignature($request->user());

        return $this->ok($this->payload($request->user()->fresh()), 'Tanda tangan berhasil dihapus.');
    }

    /** @return array{has_signature: bool, image: string|null, updated_at: string|null} */
    private function payload(User $user): array
    {
        return [
            'has_signature' => $user->hasSignature(),
            'image' => $user->getSignatureDataUri(),
            'updated_at' => $user->signature_updated_at?->format('d/m/Y H:i'),
        ];
    }
}
