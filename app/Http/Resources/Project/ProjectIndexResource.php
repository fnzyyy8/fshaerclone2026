<?php

namespace App\Http\Resources\Project;

use App\Models\Project;
use App\Models\ProjectSpk;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the web Projects page (projects/Index.vue).
 * Needs `spks`, `storageUsage` and the users / customers / jalurClusters counts loaded.
 *
 * @mixin Project
 */
class ProjectIndexResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nama_proyek' => $this->nama_proyek,
            'kode_proyek' => $this->kode_proyek,
            'area' => $this->area,
            'nomor_spk' => $this->nomor_spk,
            'spk_url' => $this->hasSpkFile() ? route('projects.spk', $this->resource) : null,
            'tanggal_mulai' => $this->tanggal_mulai?->format('d/m/Y'),
            'tanggal_selesai' => $this->tanggal_selesai?->format('d/m/Y'),
            'has_padukuhan_detail' => (bool) $this->has_padukuhan_detail,
            'is_active' => (bool) $this->is_active,
            'users_count' => $this->users_count,
            'customers_count' => $this->customers_count,
            'jalur_clusters_count' => $this->jalur_clusters_count,
            // First SPK document (the icon under the SPK number); falls back to the old single file.
            'first_spk_url' => $this->firstSpkUrl(),
            'storage' => $this->storageUsage ? [
                'total_bytes' => $this->storageUsage->total_bytes,
                'file_count' => $this->storageUsage->file_count,
                'breakdown' => $this->storageUsage->breakdown ?? [],
                'measured_at' => $this->storageUsage->measured_at->copy()->setTimezone('Asia/Jakarta')->translatedFormat('d M Y H:i'),
            ] : null,
            'spks' => $this->spks->map(fn (ProjectSpk $spk) => [
                'id' => $spk->id,
                'judul_spk' => $spk->judul_spk,
                'nomor_spk' => $spk->nomor_spk,
                'keterangan' => $spk->keterangan,
                'file_url' => $spk->hasFile() ? route('projects.spk.item', [$this->resource, $spk]) : null,
            ])->values()->all(),
        ];
    }

    private function firstSpkUrl(): ?string
    {
        $first = $this->spks->first(fn (ProjectSpk $spk) => $spk->hasFile());

        if ($first) {
            return route('projects.spk.item', [$this->resource, $first]);
        }

        return $this->hasSpkFile() ? route('projects.spk', $this->resource) : null;
    }
}
