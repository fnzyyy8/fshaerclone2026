<?php

namespace App\Http\Resources\Project;

use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One project with its coverage areas, to fill the app's edit form (GET /api/v1/projects/{project}).
 * Needs `regions` loaded.
 *
 * @mixin Project
 */
class ProjectDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nama_proyek' => $this->nama_proyek,
            'kode_proyek' => $this->kode_proyek,
            'area' => $this->area,
            'nomor_spk' => $this->nomor_spk,
            'tanggal_mulai' => $this->tanggal_mulai?->format('Y-m-d'),
            'tanggal_selesai' => $this->tanggal_selesai?->format('Y-m-d'),
            'has_padukuhan_detail' => (bool) $this->has_padukuhan_detail,
            // The app sends it back as expected_updated_at, to detect an edit made in between.
            'updated_at' => $this->updated_at?->toIso8601String(),
            'regions' => $this->regions->map(fn ($region) => [
                'provinsi' => $region->provinsi,
                'kota_kabupaten' => $region->kota_kabupaten,
                'kecamatan' => $region->kecamatan,
                'kelurahan' => $region->kelurahan,
                'padukuhan' => $region->padukuhan ?? '',
            ])->values()->all(),
        ];
    }
}
