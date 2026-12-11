<?php

namespace App\Repositories;

use App\Models\Project;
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
    public function paginateForAdmin(array $filters, int $perPage = 5): LengthAwarePaginator
    {
        $query = $this->query()
            ->with(['regions', 'spks'])
            ->withCount(['customers', 'users', 'jalurClusters', 'hseDailyReports'])
            ->orderByDesc('created_at');

        return $this->applyFilters($query, $filters)->paginate($perPage)->withQueryString();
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
