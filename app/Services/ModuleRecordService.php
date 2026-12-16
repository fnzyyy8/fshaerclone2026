<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BaArchive;
use App\Models\BaReview;
use App\Models\BaSignature;
use App\Models\FileStorage;
use App\Models\IsometricDrawing;
use App\Models\User;
use App\Repositories\ModuleRecordRepository;
use App\Support\Modules\InputModuleRegistry;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * List and delete records of an input module (SK now; SR / Gas In later). Shared by the
 * web (Inertia) controller and the API controller of the module.
 */
class ModuleRecordService
{
    public function __construct(private readonly ModuleRecordRepository $records) {}

    /**
     * One page of records; each gets `photo_statuses` (one entry per required photo).
     *
     * @param  array{search?: string, module_status?: string, tanggal_dari?: string, tanggal_sampai?: string}  $filters
     */
    public function paginate(string $module, array $filters, int $perPage): LengthAwarePaginator
    {
        $page = $this->records->paginate($module, $filters, $perPage);
        $slots = $this->slots($module);

        foreach ($page->items() as $record) {
            $record->setAttribute('photo_statuses', $this->photoStatuses($record, $slots));
        }

        return $page;
    }

    /** @return array{total: int, draft: int, ready: int, completed: int, rejected: int} */
    public function stats(string $module): array
    {
        $counts = $this->records->countByStatus($module);

        return [
            'total' => (int) $counts->sum(),
            'draft' => $counts->get('draft', 0),
            'ready' => $counts->get('tracer_review', 0),
            'completed' => $counts->get('completed', 0),
            'rejected' => $counts->get('rejected', 0),
        ];
    }

    /** Super admins only, as on the routes. */
    public function canDelete(User $user): bool
    {
        return $user->hasRole('super_admin');
    }

    /**
     * Why the record cannot be deleted yet: it still has documentation (photos, BA signatures of
     * the module or an isometric drawing). A super admin cancels it first ("Batalkan Dokumentasi").
     */
    public function deleteBlockReason(Model $record): ?string
    {
        if (! $this->hasDocumentation($record)) {
            return null;
        }

        $label = InputModuleRegistry::detail($record->getModuleName())['label'];

        return "{$label} {$record->reff_id_pelanggan} masih punya foto/dokumen. Batalkan dokumentasinya dulu di halaman detail calon pelanggan.";
    }

    /** Photos, BA signatures of the module or an isometric drawing (SK / SR), in any project. */
    public function hasDocumentation(Model $record): bool
    {
        $reffId = (string) $record->reff_id_pelanggan;
        $module = $record->getModuleName();

        return $record->photoApprovals()->withoutGlobalScopes()->exists()
            || BaSignature::withoutGlobalScopes()->where('reff_id_pelanggan', $reffId)
                ->whereIn('ba_type', InputModuleRegistry::detail($module)['signature_types'])->exists()
            || IsometricDrawing::withoutGlobalScopes()->where('reff_id_pelanggan', $reffId)->where('module_name', $module)->exists();
    }

    /**
     * Deletes the record for good with its photo approvals, BA signatures and BA reviews, then
     * the photo folders it used on the public disk. A soft delete kept those rows: the photo
     * approvals hang on the reff id, so the customer stayed in the review queues and a new
     * record for the customer took over the old approvals.
     *
     * @return int folders deleted
     */
    public function delete(Model $record): int
    {
        $old = $record->toArray();
        $reffId = (string) $record->reff_id_pelanggan;
        $baTypes = InputModuleRegistry::detail($record->getModuleName())['signature_types'];
        $folders = $this->photoFolders($record->photoApprovals->pluck('storage_path'));

        DB::transaction(function () use ($record, $reffId, $baTypes) {
            app(BaSignatureService::class)->deleteAllForCustomer($reffId, $baTypes);
            $this->deleteBaData($reffId, $record->getModuleName(), $baTypes);
            app(NotificationService::class)->forgetModulePhotoNotifications($reffId, $record->getModuleName());
            $record->photoApprovals()->delete();
            $record->forceDelete();
        });

        app(CustomerProgressService::class)->recalc($reffId);

        $deleted = $this->deleteFolders($folders);

        $this->audit($record, $old, ['deleted_folders' => $deleted, 'attempted_folders' => $folders->count()]);

        return $deleted;
    }

    /**
     * Super admin "Batalkan Dokumentasi": deletes every photo of the record (photo approvals,
     * file_storages rows and the files), the customer's BA signatures and BA reviews of the
     * module and its isometric drawing, then puts the record back to draft with its tracer /
     * CGP approvals cleared. The record itself stays: the field team can upload again, or a
     * super admin can now delete it.
     *
     * @return int photos deleted
     */
    public function cancelDocumentation(Model $record, string $reason, User $user): int
    {
        $reffId = (string) $record->reff_id_pelanggan;
        $module = $record->getModuleName();
        $baTypes = InputModuleRegistry::detail($module)['signature_types'];
        $photos = $record->photoApprovals()->withoutGlobalScopes()->get(['id', 'photo_field_name', 'photo_status', 'storage_path']);
        $oldStatus = $record->module_status;

        [$signatures, $drawings] = DB::transaction(function () use ($record, $reffId, $module, $baTypes) {
            $signatures = app(BaSignatureService::class)->deleteAllForCustomer($reffId, $baTypes);
            $this->deleteBaData($reffId, $module, $baTypes);
            // Tracers and admins must not keep being pointed at the deleted photos.
            app(NotificationService::class)->forgetModulePhotoNotifications($reffId, $module);
            $record->photoApprovals()->withoutGlobalScopes()->delete();
            $drawings = IsometricDrawing::withoutGlobalScopes()->where('reff_id_pelanggan', $reffId)->where('module_name', $module)->delete();
            $record->clearModuleApprovals(save: false);
            // The old workflow column too (tracer_approved, cgp_approved, completed, ...).
            $record->status = 'draft';
            $record->syncModuleStatusFromPhotos();

            return [$signatures, $drawings];
        });

        app(CustomerProgressService::class)->recalc($reffId);

        // Files last: a failed file delete must not keep the rows (it is only logged). Uploads
        // write field_name / file_path; older rows used photo_field_name.
        $fields = $photos->pluck('photo_field_name')->unique()->values();
        $stored = FileStorage::query()
            ->where('reff_id_pelanggan', $reffId)
            ->where('module_name', $module)
            ->where(fn ($q) => $q->whereIn('field_name', $fields)->orWhereIn('photo_field_name', $fields))
            ->get(['id', 'file_path']);
        $paths = $photos->pluck('storage_path')->merge($stored->pluck('file_path'));
        $this->deletePhotoFiles($paths->merge($paths->map(fn ($path) => PhotoThumbnailService::pathFor($path))));
        FileStorage::whereKey($stored->modelKeys())->delete();

        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'cancel_documentation',
            'model_type' => class_basename($record),
            'model_id' => $record->getKey(),
            'reff_id_pelanggan' => $reffId,
            'old_values' => [
                'module_status' => $oldStatus,
                'photos' => $photos->map(fn ($photo) => ['field' => $photo->photo_field_name, 'status' => $photo->photo_status])->values()->all(),
            ],
            'new_values' => ['module_status' => $record->module_status, 'reason' => $reason, 'deleted_signatures' => $signatures, 'deleted_isometric_drawings' => $drawings],
            'description' => 'Dokumentasi '.InputModuleRegistry::detail($module)['label']." dibatalkan: {$reason}",
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);

        return $photos->count();
    }

    /**
     * The module's Berita Acara reviews and frozen BA PDFs (BaArchive deletes its file), so a
     * cancelled or deleted record leaves no BA to approve or download.
     *
     * @param  list<string>  $baTypes
     */
    private function deleteBaData(string $reffId, string $module, array $baTypes): void
    {
        if (BaReviewService::tableExists()) {
            BaReview::where('reff_id_pelanggan', $reffId)->where('module_name', $module)->delete();
        }
        BaArchive::where('reff_id_pelanggan', $reffId)->whereIn('ba_type', $baTypes)->get()->each->delete();
    }

    /**
     * Folders on the public disk that hold the given photo storage paths.
     *
     * @param  iterable<string|null>  $storagePaths
     * @return Collection<int, string>
     */
    public function photoFolders(iterable $storagePaths): Collection
    {
        return collect($storagePaths)
            ->filter()
            ->map(fn (string $path) => dirname($path))
            ->reject(fn (string $folder) => $folder === '' || $folder === '.')
            ->unique()
            ->values();
    }

    /**
     * Deletes folders on the public disk; a failure is only logged.
     *
     * @param  iterable<string>  $folders
     * @return int folders deleted
     */
    public function deleteFolders(iterable $folders): int
    {
        return collect($folders)->filter(fn (string $folder) => $this->deleteFolder($folder))->count();
    }

    /**
     * Same rules as the old Blade list: a stored path with an extension, a dot or a
     * timestamp counts as a file; a record without one is "corrupted".
     *
     * @param  array<string, array{label?: string}>  $slots
     * @return list<array{field: string, label: string, status: 'missing'|'uploaded'|'corrupted'}>
     */
    private function photoStatuses(Model $record, array $slots): array
    {
        return array_map(function (string $field) use ($record, $slots) {
            $photo = $record->photoApprovals->firstWhere('photo_field_name', $field);
            $path = (string) ($photo->storage_path ?? '');
            $name = basename($path);
            $hasFile = $path !== '' && (pathinfo($path, PATHINFO_EXTENSION) !== '' || str_contains($name, '.') || preg_match('/_\d{8}_\d{6}/', $name));

            return [
                'field' => $field,
                'label' => $slots[$field]['label'] ?? Str::headline($field),
                'status' => ! $photo ? 'missing' : ($hasFile ? 'uploaded' : 'corrupted'),
            ];
        }, $record->getRequiredPhotos());
    }

    /** @return array<string, array{label?: string}> */
    private function slots(string $module): array
    {
        $key = InputModuleRegistry::get($module)['photo_key'];

        return (array) config("aergas_photos.modules.{$key}.slots", []);
    }

    /**
     * Deletes photo files on the public disk, then their folders once empty; a failure is only logged.
     *
     * @param  iterable<string|null>  $paths
     */
    private function deletePhotoFiles(iterable $paths): void
    {
        $disk = Storage::disk('public');

        foreach (collect($paths)->filter() as $path) {
            try {
                if ($disk->exists($path)) {
                    $disk->delete($path);
                }
            } catch (\Throwable $e) {
                Log::warning('Failed to delete photo file', ['path' => $path, 'error' => $e->getMessage()]);
            }
        }

        foreach ($this->photoFolders($paths) as $folder) {
            try {
                if ($disk->directoryExists($folder) && $disk->allFiles($folder) === []) {
                    $disk->deleteDirectory($folder);
                }
            } catch (\Throwable $e) {
                Log::warning('Failed to delete empty photo folder', ['folder_path' => $folder, 'error' => $e->getMessage()]);
            }
        }
    }

    private function deleteFolder(string $folder): bool
    {
        try {
            $disk = Storage::disk('public');

            return $disk->directoryExists($folder) && $disk->deleteDirectory($folder);
        } catch (\Throwable $e) {
            Log::warning('Failed to delete photo folder', ['folder_path' => $folder, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    private function audit(Model $record, array $old, array $new): void
    {
        try {
            // Optional audit service, bound by name when installed (as in the old controllers).
            $service = 'App\\Services\\AergasAuditService';
            if (app()->bound($service)) {
                app($service)->logModel('delete', $record, $old, $new);
            } else {
                Log::info('audit', ['action' => 'delete', 'model' => class_basename($record), 'id' => $record->getKey(), 'new' => $new]);
            }
        } catch (\Throwable $e) {
            Log::error('audit-failed: '.$e->getMessage());
        }
    }
}
