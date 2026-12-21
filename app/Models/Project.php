<?php

namespace App\Models;

use App\Events\ProjectsChanged;
use App\Support\Realtime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Project extends Model
{
    use SoftDeletes;

    protected $table = 'projects';

    protected $fillable = [
        'nama_proyek',
        'kode_proyek',
        // Printed on the customers' BA ({{projects.*}} placeholders) and isometric PDFs.
        'area',
        'nomor_spk',
        'spk_file_path',
        'spk_original_name',
        'tanggal_mulai',
        'tanggal_selesai',
        'has_padukuhan_detail',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'tanggal_mulai' => 'date',
        'tanggal_selesai' => 'date',
        'has_padukuhan_detail' => 'boolean',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        // Realtime: open project lists reload (see App\Events\ProjectsChanged).
        static::created(fn (Project $project) => Realtime::send(fn () => ProjectsChanged::dispatch($project->id, 'created')));
        static::updated(fn (Project $project) => Realtime::send(fn () => ProjectsChanged::dispatch($project->id, 'updated')));
        static::deleted(fn (Project $project) => Realtime::send(fn () => ProjectsChanged::dispatch($project->id, 'deleted')));
    }

    public function regions(): HasMany
    {
        return $this->hasMany(ProjectRegion::class, 'project_id')
            ->orderBy('provinsi')
            ->orderBy('kota_kabupaten')
            ->orderBy('kecamatan')
            ->orderBy('kelurahan')
            ->orderBy('padukuhan');
    }

    public function spks(): HasMany
    {
        return $this->hasMany(ProjectSpk::class, 'project_id')
            ->orderBy('urutan')
            ->orderBy('id');
    }

    public function conversionItems(): HasMany
    {
        return $this->hasMany(ProjectConversionItem::class, 'project_id')
            ->orderBy('urutan')
            ->orderBy('id');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_user', 'project_id', 'user_id')
            ->withTimestamps();
    }

    public function customers(): HasMany
    {
        return $this->hasMany(CalonPelanggan::class, 'project_id');
    }

    public function jalurClusters(): HasMany
    {
        return $this->hasMany(JalurCluster::class, 'project_id');
    }

    public function hseDailyReports(): HasMany
    {
        return $this->hasMany(HseDailyReport::class, 'project_id');
    }

    /** Storage measured by projects:measure-storage (null until the first run). */
    public function storageUsage(): HasOne
    {
        return $this->hasOne(ProjectStorageUsage::class, 'project_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function spkAbsolutePath(): ?string
    {
        if (! $this->spk_file_path) {
            return null;
        }

        return storage_path('app/'.ltrim($this->spk_file_path, '/'));
    }

    public function hasSpkFile(): bool
    {
        $path = $this->spkAbsolutePath();

        return $path !== null && is_file($path);
    }

    /**
     * Struktur hierarki wilayah proyek untuk dropdown cascading pada form pelanggan.
     *
     * @return array<string, mixed>
     */
    public function getRegionHierarchy(): array
    {
        $regions = $this->relationLoaded('regions') ? $this->regions : $this->regions()->get();

        $tree = [];
        foreach ($regions as $r) {
            $prov = trim((string) $r->provinsi);
            $kota = trim((string) $r->kota_kabupaten);
            $kec = trim((string) $r->kecamatan);
            $kel = trim((string) $r->kelurahan);
            $pad = trim((string) ($r->padukuhan ?? ''));

            if ($prov === '' || $kota === '' || $kec === '' || $kel === '') {
                continue;
            }

            if (! isset($tree[$prov][$kota][$kec][$kel])) {
                $tree[$prov][$kota][$kec][$kel] = [];
            }

            if ($this->has_padukuhan_detail && $pad !== '' && ! in_array($pad, $tree[$prov][$kota][$kec][$kel], true)) {
                $tree[$prov][$kota][$kec][$kel][] = $pad;
            }
        }

        return [
            'project_id' => $this->id,
            'nama_proyek' => $this->nama_proyek,
            'kode_proyek' => $this->kode_proyek,
            'nomor_spk' => $this->nomor_spk,
            'has_padukuhan_detail' => (bool) $this->has_padukuhan_detail,
            'tree' => $tree,
        ];
    }

    /**
     * Validasi apakah kombinasi wilayah (provinsi, kota_kabupaten, kecamatan, kelurahan, padukuhan)
     * termasuk dalam cakupan wilayah proyek ini.
     */
    /**
     * The coverage row a customer's region falls in (Excel import): kota/kabupaten, kecamatan
     * and kelurahan must match, provinsi only when it is given, padukuhan as in allowsRegion.
     * Null when it is outside the coverage (or the project has none).
     */
    public function regionFor(?string $provinsi, ?string $kotaKabupaten, ?string $kecamatan, ?string $kelurahan, ?string $padukuhan = null): ?ProjectRegion
    {
        $regions = $this->relationLoaded('regions') ? $this->regions : $this->regions()->get();
        $norm = static fn (?string $v) => mb_strtolower(trim((string) $v));

        return $regions->first(fn (ProjectRegion $r) => ($norm($provinsi) === '' || $norm($r->provinsi) === $norm($provinsi))
            && $norm($r->kota_kabupaten) === $norm($kotaKabupaten)
            && $norm($r->kecamatan) === $norm($kecamatan)
            && $norm($r->kelurahan) === $norm($kelurahan)
            && (! $this->has_padukuhan_detail || $norm($r->padukuhan) === '' || $norm($r->padukuhan) === $norm($padukuhan)));
    }

    public function allowsRegion(
        ?string $provinsi,
        ?string $kotaKabupaten,
        ?string $kecamatan,
        ?string $kelurahan,
        ?string $padukuhan = null
    ): bool {
        $regions = $this->relationLoaded('regions') ? $this->regions : $this->regions()->get();
        if ($regions->isEmpty()) {
            return true;
        }

        $norm = static fn (?string $v) => mb_strtolower(trim((string) $v));
        $p = $norm($provinsi);
        $ko = $norm($kotaKabupaten);
        $ke = $norm($kecamatan);
        $kl = $norm($kelurahan);
        $pd = $norm($padukuhan);

        foreach ($regions as $r) {
            if (
                $norm($r->provinsi) === $p
                && $norm($r->kota_kabupaten) === $ko
                && $norm($r->kecamatan) === $ke
                && $norm($r->kelurahan) === $kl
            ) {
                if (! $this->has_padukuhan_detail) {
                    return true;
                }

                // Jika proyek mengaktifkan detail padukuhan/desa, cek kecocokan padukuhan (atau jika baris region tidak membatasi padukuhan)
                $rPd = $norm($r->padukuhan);
                if ($rPd === '' || $rPd === $pd) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Ringkasan wilayah singkat untuk tampilan tabel.
     */
    public function getRegionSummaryAttribute(): array
    {
        $regions = $this->relationLoaded('regions') ? $this->regions : $this->regions()->get();

        return [
            'provinsi' => $regions->pluck('provinsi')->filter()->unique()->values()->all(),
            'kota_kabupaten' => $regions->pluck('kota_kabupaten')->filter()->unique()->values()->all(),
            'kecamatan' => $regions->pluck('kecamatan')->filter()->unique()->values()->all(),
            'kelurahan' => $regions->pluck('kelurahan')->filter()->unique()->values()->all(),
            'padukuhan' => $regions->pluck('padukuhan')->filter()->unique()->values()->all(),
        ];
    }
}
