<?php

namespace App\Http\Resources\Project;

use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A project in the mobile app's list (GET /api/v1/projects) and in create / edit answers.
 *
 * @mixin Project
 */
class ProjectResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nama_proyek' => $this->nama_proyek,
            'kode_proyek' => $this->kode_proyek,
            'area' => $this->area,
            'nomor_spk' => $this->nomor_spk,
            'tanggal_mulai' => $this->tanggal_mulai,
            'tanggal_selesai' => $this->tanggal_selesai,
            'has_padukuhan_detail' => (bool) $this->has_padukuhan_detail,
        ];
    }
}
