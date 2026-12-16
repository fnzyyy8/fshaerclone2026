<?php

namespace App\Services;

use App\Models\User;
use App\Support\Signature\SvgSignatureRasterizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class UserSignatureService
{
    /**
     * Simpan tanda tangan user dari canvas (data URI PNG base64).
     */
    public function saveFromBase64(User $user, string $base64Data): User
    {
        $binary = $this->decodeSignaturePng($base64Data);
        $processed = $this->normalizePng($binary, false);

        return $this->storeBinary($user, $processed);
    }

    /**
     * Simpan tanda tangan user dari file gambar upload (PNG/JPG/WEBP).
     */
    public function saveFromUpload(User $user, UploadedFile $file, bool $removeWhiteBg = true): User
    {
        $raw = @file_get_contents($file->getRealPath());
        if ($raw === false || strlen($raw) < 100) {
            throw ValidationException::withMessages([
                'signature_file' => ['File gambar tanda tangan tidak dapat dibaca atau kosong.'],
            ]);
        }

        if (strlen($raw) > 2 * 1024 * 1024) {
            throw ValidationException::withMessages([
                'signature_file' => ['Ukuran file tanda tangan maksimal 2MB.'],
            ]);
        }

        $processed = $this->normalizePng($raw, $removeWhiteBg);

        return $this->storeBinary($user, $processed);
    }

    /**
     * Hapus tanda tangan tersimpan milik user.
     */
    public function deleteSignature(User $user): void
    {
        $absPath = $user->getSignatureAbsolutePath();
        if ($absPath && is_file($absPath)) {
            @unlink($absPath);
        }

        $user->forceFill([
            'signature_path' => null,
            'signature_updated_at' => null,
        ])->save();

        Log::info('User personal signature deleted', ['user_id' => $user->id]);
    }

    protected function storeBinary(User $user, string $pngBinary): User
    {
        $relativeDir = 'signatures/users';
        $absoluteDir = storage_path('app/'.$relativeDir);

        if (! is_dir($absoluteDir) && ! mkdir($absoluteDir, 0755, true) && ! is_dir($absoluteDir)) {
            throw new \RuntimeException('Gagal membuat direktori penyimpanan tanda tangan.');
        }

        $oldAbsolutePath = $user->getSignatureAbsolutePath();

        // Gunakan nama file unik per versi agar browser & FPDF selalu membaca tanda tangan terbaru
        // tanpa mengganggu snapshot tanda tangan pada dokumen yang sudah ditandatangani sebelumnya.
        $versionTag = now()->format('YmdHis').'_'.bin2hex(random_bytes(4));
        $relativePath = "{$relativeDir}/user_{$user->id}_{$versionTag}.png";
        $absolutePath = storage_path('app/'.$relativePath);

        if (file_put_contents($absolutePath, $pngBinary) === false) {
            throw new \RuntimeException('Gagal menyimpan file tanda tangan.');
        }

        $user->forceFill([
            'signature_path' => $relativePath,
            'signature_updated_at' => now(),
        ])->save();

        // Hapus file tanda tangan profil lama setelah file baru berhasil tersimpan
        if ($oldAbsolutePath && $oldAbsolutePath !== $absolutePath && is_file($oldAbsolutePath)) {
            @unlink($oldAbsolutePath);
        }

        Log::info('User personal signature saved', [
            'user_id' => $user->id,
            'signature_path' => $relativePath,
        ]);

        return $user->fresh();
    }

    protected function decodeSignaturePng(string $base64Data): string
    {
        // The mobile app sends its pad as SVG strokes; they become the same PNG as the web pad.
        if (preg_match('/^data:image\/svg\+xml;base64,(.+)$/s', trim($base64Data), $svg)) {
            $decoded = base64_decode($svg[1], true);
            if ($decoded === false) {
                throw ValidationException::withMessages([
                    'signature' => ['Data tanda tangan kosong atau rusak. Silakan gambar ulang.'],
                ]);
            }
            $base64Data = 'data:image/png;base64,'.base64_encode(SvgSignatureRasterizer::toPng($decoded));
        }

        if (! preg_match('/^data:image\/png;base64,(.+)$/s', trim($base64Data), $matches)) {
            throw ValidationException::withMessages([
                'signature' => ['Format tanda tangan harus berupa gambar PNG yang valid.'],
            ]);
        }

        $binary = base64_decode($matches[1], true);
        if ($binary === false || strlen($binary) < 200) {
            throw ValidationException::withMessages([
                'signature' => ['Data tanda tangan kosong atau rusak. Silakan gambar ulang.'],
            ]);
        }

        if (strlen($binary) > 2 * 1024 * 1024) {
            throw ValidationException::withMessages([
                'signature' => ['Ukuran gambar tanda tangan terlalu besar (maksimal 2MB).'],
            ]);
        }

        return $binary;
    }

    /**
     * Validasi tinta, opsional hapus background putih (untuk foto/scan),
     * auto-crop padding transparan, dan resize maksimal 900x450 agar rapi di PDF.
     */
    protected function normalizePng(string $binary, bool $removeWhiteBg): string
    {
        if (! function_exists('imagecreatefromstring')) {
            return $binary;
        }

        $src = @imagecreatefromstring($binary);
        if (! $src) {
            throw ValidationException::withMessages([
                'signature' => ['File gambar tanda tangan tidak valid. Gunakan format PNG, JPG, atau WEBP.'],
            ]);
        }

        $w = imagesx($src);
        $h = imagesy($src);

        // Resize awal bila gambar sangat besar agar proses pixel tetap cepat
        $maxDim = 1200;
        if ($w > $maxDim || $h > $maxDim) {
            $scale = min($maxDim / $w, $maxDim / $h);
            $nw = max(1, (int) round($w * $scale));
            $nh = max(1, (int) round($h * $scale));
            $resized = imagecreatetruecolor($nw, $nh);
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
            $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
            imagefilledrectangle($resized, 0, 0, $nw, $nh, $transparent);
            imagecopyresampled($resized, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
            $src = $resized;
            $w = $nw;
            $h = $nh;
        }

        $work = imagecreatetruecolor($w, $h);
        imagealphablending($work, false);
        imagesavealpha($work, true);
        $transparent = imagecolorallocatealpha($work, 0, 0, 0, 127);
        imagefilledrectangle($work, 0, 0, $w, $h, $transparent);

        $minX = $w;
        $minY = $h;
        $maxX = -1;
        $maxY = -1;

        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $rgba = imagecolorat($src, $x, $y);
                $alpha = ($rgba & 0x7F000000) >> 24;
                $r = ($rgba >> 16) & 0xFF;
                $g = ($rgba >> 8) & 0xFF;
                $b = $rgba & 0xFF;

                if ($alpha >= 120) {
                    continue;
                }

                // Hapus latar belakang putih / hampir putih jika diaktifkan (untuk upload scan/foto)
                if ($removeWhiteBg && $r >= 232 && $g >= 232 && $b >= 232) {
                    continue;
                }

                $col = imagecolorallocatealpha($work, $r, $g, $b, $alpha);
                imagesetpixel($work, $x, $y, $col);

                if ($r < 245 || $g < 245 || $b < 245) {
                    if ($x < $minX) {
                        $minX = $x;
                    }
                    if ($y < $minY) {
                        $minY = $y;
                    }
                    if ($x > $maxX) {
                        $maxX = $x;
                    }
                    if ($y > $maxY) {
                        $maxY = $y;
                    }
                }
            }
        }

        if ($maxX < $minX || $maxY < $minY) {
            throw ValidationException::withMessages([
                'signature' => ['Tanda tangan tampak kosong. Pastikan gambar memiliki goresan tinta yang jelas.'],
            ]);
        }

        // Crop ke bounding box goresan dengan padding simetris
        $pad = 16;
        $cropX = max(0, $minX - $pad);
        $cropY = max(0, $minY - $pad);
        $cropW = min($w - $cropX, ($maxX - $minX + 1) + $pad * 2);
        $cropH = min($h - $cropY, ($maxY - $minY + 1) + $pad * 2);

        // Skala akhir agar proporsional (maks 800x400)
        $targetW = $cropW;
        $targetH = $cropH;
        if ($targetW > 800 || $targetH > 400) {
            $scale = min(800 / $targetW, 400 / $targetH);
            $targetW = max(1, (int) round($targetW * $scale));
            $targetH = max(1, (int) round($targetH * $scale));
        }

        $out = imagecreatetruecolor($targetW, $targetH);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        $outTransparent = imagecolorallocatealpha($out, 0, 0, 0, 127);
        imagefilledrectangle($out, 0, 0, $targetW, $targetH, $outTransparent);
        imagecopyresampled($out, $work, 0, 0, $cropX, $cropY, $targetW, $targetH, $cropW, $cropH);

        ob_start();
        imagepng($out, null, 6);
        $pngBytes = ob_get_clean();

        if ($pngBytes === false || $pngBytes === '') {
            throw new \RuntimeException('Gagal memproses gambar tanda tangan.');
        }

        return $pngBytes;
    }
}
