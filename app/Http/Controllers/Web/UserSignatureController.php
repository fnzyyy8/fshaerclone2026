<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\UserSignatureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserSignatureController extends Controller
{
    public function __construct(
        protected UserSignatureService $userSignatureService
    ) {}

    /**
     * Halaman setup tanda tangan sebelum masuk ke halaman modul (khusus capel - gas in).
     */
    public function setup(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->hasSignature() || !$user->hasAnyRole(AuthController::SIGNATURE_PROMPT_ROLES)) {
            return redirect(AuthController::resolveHomeUrlFor($user));
        }

        return view('auth.signature-setup', [
            'user'    => $user,
            'nextUrl' => route('module.selector'),
        ]);
    }

    /**
     * Lewati setup tanda tangan untuk sementara di sesi ini.
     */
    public function skipSetup(Request $request): RedirectResponse
    {
        $request->session()->put('signature_setup_skipped', true);

        return redirect(AuthController::resolveHomeUrlFor($request->user()));
    }

    /**
     * Simpan tanda tangan pribadi user (baik dari canvas gambar maupun upload file).
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $mode = $request->input('mode', $request->hasFile('signature_file') ? 'upload' : 'draw');

        try {
            if ($mode === 'upload') {
                $request->validate([
                    'signature_file'  => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
                    'remove_white_bg' => ['nullable', 'boolean'],
                ], [
                    'signature_file.required' => 'Pilih file gambar tanda tangan terlebih dahulu.',
                    'signature_file.mimes'    => 'Format file harus PNG, JPG, JPEG, atau WEBP.',
                    'signature_file.max'      => 'Ukuran file maksimal 2MB.',
                ]);

                $removeWhiteBg = $request->boolean('remove_white_bg', true);
                $user = $this->userSignatureService->saveFromUpload($user, $request->file('signature_file'), $removeWhiteBg);
            } else {
                $validated = $request->validate([
                    'signature' => ['required', 'string'],
                ], [
                    'signature.required' => 'Silakan gambar tanda tangan Anda terlebih dahulu.',
                ]);

                $user = $this->userSignatureService->saveFromBase64($user, $validated['signature']);
            }

            $request->session()->forget('signature_setup_skipped');

            return response()->json([
                'success' => true,
                'message' => 'Tanda tangan Anda berhasil disimpan.',
                'data'    => [
                    'has_signature' => $user->hasSignature(),
                    'image_url'     => $user->getSignatureImageUrl(),
                    'updated_at'    => $user->signature_updated_at?->format('d/m/Y H:i'),
                ],
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?? 'Data tanda tangan tidak valid.',
                'errors'  => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan tanda tangan: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Hapus tanda tangan pribadi user.
     */
    public function destroy(Request $request): JsonResponse
    {
        $this->userSignatureService->deleteSignature($request->user());

        return response()->json([
            'success' => true,
            'message' => 'Tanda tangan berhasil dihapus.',
        ]);
    }

    /**
     * Serve file PNG tanda tangan pribadi milik user yang sedang login.
     */
    public function image(Request $request)
    {
        $user = $request->user();
        if (!$user || !$user->hasSignature()) {
            abort(404, 'Tanda tangan belum tersedia.');
        }

        return response()->file($user->getSignatureAbsolutePath(), [
            'Content-Type'  => 'image/png',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        ]);
    }
}
