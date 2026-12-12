<?php

namespace App\Repositories;

use App\Support\Modules\InputModuleRegistry;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Queries of an input module's records (SK now; SR / Gas In later), chosen by module key.
 * Project scoping comes from the models' global scope, as on the old Blade pages.
 */
class ModuleRecordRepository
{
    /**
     * Newest first, with the customer, creator and photos the list needs.
     *
     * @param  array{search?: string, module_status?: string, tanggal_dari?: string, tanggal_sampai?: string}  $filters
     */
    public function paginate(string $module, array $filters, int $perPage): LengthAwarePaginator
    {
        $definition = InputModuleRegistry::get($module);

        $query = $this->query($module)
            ->with(['calonPelanggan:reff_id_pelanggan,nama_pelanggan', 'createdBy:id,name,full_name', 'photoApprovals'])
            ->withCount(['photoApprovals as rejected_photos_count' => fn (Builder $photo) => $photo
                ->where(fn (Builder $q) => $q->whereNotNull('tracer_rejected_at')->orWhereNotNull('cgp_rejected_at'))])
            ->latest('id');

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $query->where(fn (Builder $q) => $q
                ->where('reff_id_pelanggan', 'like', "%{$search}%")
                ->orWhere('module_status', 'like', "%{$search}%")
                ->orWhereHas('calonPelanggan', fn (Builder $c) => $c->where('nama_pelanggan', 'like', "%{$search}%")));
        }

        if (! empty($filters['module_status'])) {
            $query->where('module_status', $filters['module_status']);
        }
        if (! empty($filters['tanggal_dari'])) {
            $query->whereDate($definition['date_column'], '>=', $filters['tanggal_dari']);
        }
        if (! empty($filters['tanggal_sampai'])) {
            $query->whereDate($definition['date_column'], '<=', $filters['tanggal_sampai']);
        }

        return $query->paginate($perPage)->withQueryString();
    }

    /** @return Collection<string, int> records per module_status */
    public function countByStatus(string $module): Collection
    {
        return $this->query($module)
            ->selectRaw('module_status, count(*) as total')
            ->groupBy('module_status')
            ->pluck('total', 'module_status')
            ->map(fn ($total) => (int) $total);
    }

    private function query(string $module): Builder
    {
        $model = InputModuleRegistry::get($module)['model'];

        return $model::query();
    }
}
