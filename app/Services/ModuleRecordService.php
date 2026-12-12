<?php

namespace App\Services;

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

    /** Admins and super admins only, as on the routes. */
    public function canDelete(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'super_admin']);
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
            $record->photoApprovals()->delete();
            $record->forceDelete();
        });

        app(CustomerProgressService::class)->recalc($reffId);

        $deleted = $this->deleteFolders($folders);

        $this->audit($record, $old, ['deleted_folders' => $deleted, 'attempted_folders' => $folders->count()]);

        return $deleted;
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
