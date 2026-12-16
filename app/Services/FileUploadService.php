<?php

namespace App\Services;

use App\Models\FileStorage;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class FileUploadService
{
    /**
     * Upload foto ke disk lokal (public).
     *
     * Folder: aergas/{MODULE}/{reff}__{slug-nama}/
     *
     * @param  string  $module  'SK' | 'SR'
     * @param  string  $fieldName  nama slot/field di modul
     * @param  int  $uploadedBy  user id
     * @param  string|null  $customerName  untuk penamaan folder {reff}__{slug-nama}
     * @param  array  $options  ['target_name' => 'custom_name.ext']  // opsional
     * @return array{
     *   url:string,
     *   disk:string,          // 'public'
     *   path:string,          // path lokal
     *   file_storage_id:?int,
     *   filename:string,
     *   mime:string,
     *   bytes:int
     * }
     *
     * @throws Exception
     */
    public function uploadPhoto(
        UploadedFile $file,
        string $reffId,
        string $module,        // 'SK' | 'SR'
        string $fieldName,     // slot/field di modul
        int $uploadedBy,
        ?string $customerName = null,
        array $options = []    // 👈 dukung target_name
    ): array {
        $this->validateFile($file);

        $moduleLower = strtolower($module);      // 'sk' | 'sr' untuk DB
        $folderPath = $this->buildFolder($module, $reffId, $customerName);

        // Deteksi ekstensi yang aman
        $ext = strtolower(
            $file->getClientOriginalExtension()
            ?: $file->extension()
            ?: pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION)
            ?: 'jpg'
        );

        $baseName = Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), '_');
        $slotSlug = Str::slug($fieldName, '_');
        $ts = now()->format('Ymd_His');

        // 🔧 PRIORITAS 1: pakai nama yang dipaksa caller (controller/service)
        if (! empty($options['target_name'])) {
            $targetName = (string) $options['target_name'];
            // fallback: kalau caller lupa kasih ekstensi
            if (! Str::of($targetName)->contains('.')) {
                $targetName .= ".{$ext}";
            }
        } else {
            // 🔧 PRIORITAS 2: pola default dari config (opsional), else fallback standar
            // config('aergas_photos.naming.pattern'): 'reff_slot_ts' | 'reff_slot' | 'ts_reff_slot_orig'
            $pattern = (string) data_get(config('aergas_photos'), 'naming.pattern', 'reff_slot_ts');
            switch ($pattern) {
                case 'reff_slot':            // tanpa timestamp (rawan tabrakan kalau tidak hapus yang lama)
                    $targetName = "{$reffId}_{$slotSlug}.{$ext}";
                    break;
                case 'ts_reff_slot_orig':    // lengkap (timestamp + reff + slot + nama asli)
                    $targetName = "{$ts}_{$reffId}_{$slotSlug}_{$baseName}.{$ext}";
                    break;
                case 'reff_slot_ts':         // ✅ REKOMENDASI (unik & ringkas)
                default:
                    $targetName = "{$reffId}_{$slotSlug}_{$ts}.{$ext}";
                    break;
            }
        }

        $bytes = (int) $file->getSize();
        $mime = (string) $file->getMimeType();
        $fileHash = hash_file('sha256', $file->getRealPath());

        // ===== 1) Simpan ke disk lokal (public) =====
        /** @var FilesystemAdapter $diskAdapter */
        $diskAdapter = Storage::disk('public');
        $finalPath = $file->storeAs($folderPath, $targetName, 'public');
        $publicUrl = $this->makePublicUrl($diskAdapter, 'public', $finalPath);

        // Small copy for the review pages and forms (PhotoThumbnailService::url).
        if (str_starts_with($mime, 'image/')) {
            app(PhotoThumbnailService::class)->make($finalPath, 'public');
        }

        // ===== 2) Catat ke file_storages (jika tabel/model tersedia) =====
        $fsId = null;
        try {
            Log::info('FileUploadService creating FileStorage with payload keys', [
                'reff_id' => $reffId,
                'module' => $moduleLower,
                'field' => $fieldName,
                'has_file_hash' => isset($fileHash),
                'file_hash_value' => $fileHash ?? 'NOT_SET',
            ]);

            $payload = [
                'reff_id_pelanggan' => $reffId,
                'module_name' => $moduleLower,
                'field_name' => $fieldName,
                'original_filename' => $file->getClientOriginalName(),
                'stored_filename' => $targetName,
                'file_path' => $finalPath,
                'mime_type' => $mime,
                'file_size' => $bytes,
                'file_hash' => $fileHash,
                'uploaded_by' => $uploadedBy,
            ];

            Log::info('FileUploadService about to create FileStorage', [
                'payload_keys' => array_keys($payload),
                'payload' => $payload,
            ]);

            /** @var FileStorage $fs */
            $fs = FileStorage::create($payload);
            $fsId = $fs->id ?? null;
        } catch (\Throwable $e) {
            Log::info('file_storages insert skipped', ['err' => $e->getMessage()]);
        }

        return [
            'url' => $publicUrl,
            'disk' => 'public',
            'path' => $finalPath,
            'file_storage_id' => $fsId,
            'filename' => $targetName,
            'mime' => $mime,
            'bytes' => $bytes,
        ];
    }

    /**
     * Simpan file ke disk lokal (public) di folder dan nama yang ditentukan caller.
     * Nama tanpa ekstensi akan diberi ekstensi dari file asli.
     *
     * @return array{disk:string, path:string, url:string, filename:string}
     */
    public function storeLocal(UploadedFile $file, string $folder, string $fileName): array
    {
        if (! Str::of($fileName)->contains('.')) {
            $fileName .= '.'.strtolower($file->getClientOriginalExtension() ?: 'jpg');
        }

        /** @var FilesystemAdapter $diskAdapter */
        $diskAdapter = Storage::disk('public');
        $path = (string) $file->storeAs(trim($folder, '/'), $fileName, 'public');

        return [
            'disk' => 'public',
            'path' => $path,
            'url' => $this->makePublicUrl($diskAdapter, 'public', $path),
            'filename' => $fileName,
        ];
    }

    /**
     * Ids of the files stored for a photo slot, taken before a new upload so only these are
     * deleted once the new file is safely stored (see deleteExistingPhoto's $onlyIds).
     *
     * @return list<int>
     */
    public function existingPhotoIds(string $reffId, string $module, string $photoField): array
    {
        return $this->slotFiles($reffId, $module, $photoField)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Deletes the stored files of a photo slot (file, its thumbnail and file_storages row). A file
     * whose path another row still uses (a new upload stored under the same name) is kept.
     *
     * @param  list<int>|null  $onlyIds  only these files of the slot (null = every file of the slot)
     */
    public function deleteExistingPhoto(string $reffId, string $module, string $photoField, ?array $onlyIds = null): void
    {
        try {
            $records = $this->slotFiles($reffId, $module, $photoField)
                ->when($onlyIds !== null, fn ($q) => $q->whereIn('id', $onlyIds))
                ->get();

            foreach ($records as $rec) {
                $recDisk = $rec->storage_disk ?: 'public';
                // Uploads write file_path; older rows used storage_path.
                $path = $rec->file_path ?: $rec->storage_path;
                $stillUsed = $path && FileStorage::query()
                    ->whereKeyNot($records->modelKeys())
                    ->where(fn ($q) => $q->where('file_path', $path)->orWhere('storage_path', $path))
                    ->exists();

                if ($path && $recDisk !== 'gdrive' && ! $stillUsed) {
                    try {
                        $diskAdapter = Storage::disk($recDisk);
                        if ($diskAdapter->exists($path)) {
                            $diskAdapter->delete($path);
                        }
                        app(PhotoThumbnailService::class)->delete($path, $recDisk);
                    } catch (\Throwable $e) {
                        Log::warning('delete local file failed (non fatal)', ['err' => $e->getMessage()]);
                    }
                }

                try {
                    $rec->delete();
                } catch (\Throwable) {
                }
            }
        } catch (\Throwable $e) {
            Log::warning('deleteExistingPhoto soft-failed', ['err' => $e->getMessage()]);
        }
    }

    /**
     * file_storages rows of a photo slot. Uploads write field_name (photo_field_name keeps its
     * default 'unknown'); older rows used photo_field_name.
     *
     * @return Builder<FileStorage>
     */
    private function slotFiles(string $reffId, string $module, string $photoField)
    {
        return FileStorage::query()
            ->where('reff_id_pelanggan', $reffId)
            ->where('module_name', strtolower($module))
            ->where(fn ($q) => $q->where('field_name', $photoField)->orWhere('photo_field_name', $photoField));
    }

    /**
     * Validasi ukuran & mime type (env/config).
     *
     * @throws Exception
     */
    private function validateFile(UploadedFile $file): void
    {
        // Ambil dari aergas_photos.limits dulu; fallback ke services; terakhir ke ENV/default
        $cfgAergas = config('aergas_photos');   // pasti array/null
        $cfgSvc = config('services');        // pasti array/null

        $maxBytes = (int) (
            data_get($cfgAergas, 'limits.max_bytes') ?:
            data_get($cfgSvc, 'photo_max_size_bytes') ?:
            // Default 10MB (env() tidak dibaca di sini agar aman dengan config:cache)
            10 * 1024 * 1024
        );

        $allowedMimes = (array) (
            data_get($cfgAergas, 'limits.allowed_mime_types') ?:
            data_get($cfgSvc, 'allowed_mime_types') ?:
            // Default aman
            ['image/jpeg', 'image/png', 'image/jpg', 'image/webp', 'application/pdf']
        );

        if ($file->getSize() > $maxBytes) {
            throw new Exception('File terlalu besar. Maksimal '.number_format($maxBytes / 1024 / 1024, 2).' MB');
        }
        if (! in_array($file->getMimeType(), $allowedMimes, true)) {
            throw new Exception('Tipe file tidak diizinkan: '.$file->getMimeType());
        }
    }

    /** aergas/{MODULE}/{reff}__{slug-nama} */
    private function buildFolder(string $module, string $reffId, ?string $customerName = null): string
    {
        $module = strtoupper($module); // SK / SR
        $slug = $customerName ? Str::slug($customerName, '_') : null;
        $leaf = $slug ? "{$reffId}__{$slug}" : $reffId;

        return "aergas/{$module}/{$leaf}";
    }

    /**
     * Buat URL publik untuk file lokal.
     * - Jika adapter punya method url() → gunakan
     * - Jika disk 'public' → /storage/{path}
     * - Fallback: path relatif
     */
    private function makePublicUrl(FilesystemAdapter $diskAdapter, string $disk, string $path): string
    {
        if (method_exists($diskAdapter, 'url')) {
            try {
                return $diskAdapter->url($path);
            } catch (\Throwable $e) {
                Log::warning('disk->url() failed, falling back', ['err' => $e->getMessage()]);
            }
        }

        $normalized = str_replace('\\', '/', ltrim($path, '/'));

        if ($disk === 'public') {
            $base = rtrim((string) config('app.url'), '/');

            return "{$base}/storage/{$normalized}";
        }

        return $normalized;
    }
}
