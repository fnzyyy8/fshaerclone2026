<?php

namespace App\Repositories;

use App\Models\Project;
use App\Models\ProjectStorageUsage;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** @extends BaseRepository<Project> */
class ProjectRepository extends BaseRepository
{
    public function __construct(Project $model)
    {
        parent::__construct($model);
    }

    /** Projects page: SPK rows, regions and counters, newest first, $perPage per page. */
    public function paginateForAdmin(array $filters, int $perPage = 5, ?User $user = null): LengthAwarePaginator
    {
        $query = $this->query()
            ->select('projects.*')
            ->addSelect(['storage_total_bytes' => ProjectStorageUsage::query()
                ->select('total_bytes')
                ->whereColumn('project_id', 'projects.id')])
            ->with(['spks', 'storageUsage'])
            ->withCount(['customers', 'users', 'jalurClusters', 'hseDailyReports']);

        if ($user && ! $user->isSuperAdmin()) {
            $query->whereIn('projects.id', $user->getProjectIds());
        }

        $this->applySort($query, $filters);

        return $this->applyFilters($query, $filters)->paginate($perPage)->withQueryString();
    }

    /** sort_by: nama_proyek | customers_count | storage (bytes used); newest first by default. */
    private function applySort(Builder $query, array $filters): void
    {
        $column = match ($filters['sort_by'] ?? '') {
            'nama_proyek' => 'nama_proyek',
            'customers_count' => 'customers_count',
            'storage' => 'storage_total_bytes',
            default => null,
        };

        if ($column === null) {
            $query->orderByDesc('created_at');

            return;
        }

        $query->orderBy($column, strtolower($filters['sort_direction'] ?? '') === 'asc' ? 'asc' : 'desc')
            ->orderByDesc('created_at');
    }

    /** @return Collection<int, Project> projects the user may work in (all of them for a super admin), by name */
    public function accessibleBy(User $user): Collection
    {
        return $user->accessibleProjects();
    }

    /** search: name, code, SPK or region text; status: 'active' | 'inactive'. */
    protected function applyFilters(Builder $query, array $filters): Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $query->where(function (Builder $q) use ($search) {
                $q->where('nama_proyek', 'like', "%{$search}%")
                    ->orWhere('kode_proyek', 'like', "%{$search}%")
                    ->orWhere('nomor_spk', 'like', "%{$search}%")
                    ->orWhereHas('spks', fn (Builder $sq) => $sq
                        ->where('judul_spk', 'like', "%{$search}%")
                        ->orWhere('nomor_spk', 'like', "%{$search}%")
                        ->orWhere('keterangan', 'like', "%{$search}%"))
                    ->orWhereHas('regions', fn (Builder $rq) => $rq
                        ->where('provinsi', 'like', "%{$search}%")
                        ->orWhere('kota_kabupaten', 'like', "%{$search}%")
                        ->orWhere('kecamatan', 'like', "%{$search}%")
                        ->orWhere('kelurahan', 'like', "%{$search}%"));
            });
        }

        match ($filters['status'] ?? null) {
            'active' => $query->where('is_active', true),
            'inactive' => $query->where('is_active', false),
            default => null,
        };

        return $query;
    }
}
