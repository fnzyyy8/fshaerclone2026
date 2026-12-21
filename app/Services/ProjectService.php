<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\LocationOption;
use App\Models\Project;
use App\Models\ProjectSpk;
use App\Models\User;
use App\Repositories\ProjectRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Projects: create / edit / delete from the web page and the mobile app, SPK documents and coverage areas. */
class ProjectService extends BaseService
{
    public function __construct(private readonly ProjectRepository $projects) {}

    public function paginateForAdmin(array $filters, int $perPage = 5, ?User $user = null): LengthAwarePaginator
    {
        return $this->projects->paginateForAdmin($filters, $perPage, $user);
    }

    /** @return Collection<int, Project> */
    public function accessibleBy(User $user): Collection
    {
        return $this->projects->accessibleBy($user);
    }

    /** New project with its SPK rows (web only) and coverage areas. */
    public function create(array $data, User $by): Project
    {
        return $this->transaction(function () use ($data, $by) {
            $project = $this->projects->create($this->basics($data) + [
                'has_padukuhan_detail' => (bool) ($data['has_padukuhan_detail'] ?? false),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'created_by' => $by->id,
                'updated_by' => $by->id,
            ]);

            $this->syncSpks($project, $data['spks'] ?? []);
            $this->syncRegions($project, $data['regions'], (bool) $project->has_padukuhan_detail);
            if (array_key_exists('conversion_items', $data)) {
                $this->syncConversionItems($project, (array) $data['conversion_items']);
            }

            return $project;
        });
    }

    /** Web form: everything, SPK rows included (rows missing from the form are deleted). */
    public function update(Project $project, array $data, User $by): Project
    {
        return $this->transaction(function () use ($project, $data, $by) {
            $project->update($this->basics($data) + [
                'has_padukuhan_detail' => (bool) ($data['has_padukuhan_detail'] ?? false),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'updated_by' => $by->id,
            ]);

            $this->syncSpks($project, $data['spks'] ?? []);
            $this->syncRegions($project, $data['regions'], (bool) $project->has_padukuhan_detail);
            if (array_key_exists('conversion_items', $data)) {
                $this->syncConversionItems($project, (array) $data['conversion_items']);
            }

            return $project;
        });
    }

    /**
     * Mobile form: only what the app shows. SPK documents, is_active and has_padukuhan_detail stay as they are.
     *
     * @throws BusinessException 409 when the project changed on the server after the app loaded it
     */
    public function updateDetails(Project $project, array $data, User $by): Project
    {
        $this->ensureNotChangedSince($project, $data['expected_updated_at'] ?? null);

        return $this->transaction(function () use ($project, $data, $by) {
            $project->update($this->basics($data) + ['updated_by' => $by->id]);
            $this->syncRegions($project, $data['regions'], (bool) $project->has_padukuhan_detail);

            return $project;
        });
    }

    /** Soft delete; the main SPK file is removed from disk. */
    public function delete(Project $project): void
    {
        if ($project->spk_file_path) {
            $this->deleteSpkFile($project->spk_file_path);
        }

        $this->projects->delete($project);
    }

    /**
     * Province → city → district → village tree of the project's coverage areas.
     *
     * @throws BusinessException 403 when the user is not assigned to the project
     */
    public function regionHierarchy(Project $project, User $user): array
    {
        if (! $user->canAccessProject($project->id)) {
            throw new BusinessException('Akses proyek ditolak.', 403);
        }

        return $project->load('regions')->getRegionHierarchy();
    }

    /** @return array<string, mixed> columns shared by every create / edit */
    private function basics(array $data): array
    {
        $basics = [
            'nama_proyek' => $data['nama_proyek'],
            'kode_proyek' => strtoupper(trim($data['kode_proyek'])),
            'nomor_spk' => $data['nomor_spk'] ?? null,
            'tanggal_mulai' => $data['tanggal_mulai'] ?? null,
            'tanggal_selesai' => $data['tanggal_selesai'] ?? null,
        ];
        // Only when sent: an older app build without the field must not clear it on edit.
        if (array_key_exists('area', $data)) {
            $basics['area'] = filled($data['area']) ? trim($data['area']) : null;
        }

        return $basics;
    }

    private function ensureNotChangedSince(Project $project, ?string $expectedUpdatedAt): void
    {
        if (! $expectedUpdatedAt || ! $project->updated_at) {
            return;
        }

        try {
            $expected = Carbon::parse($expectedUpdatedAt);
        } catch (\Throwable) {
            return; // malformed client timestamp: skip the check, as before
        }

        if ($project->updated_at->getTimestamp() > $expected->getTimestamp()) {
            throw new BusinessException('Data proyek telah diubah oleh pengguna lain di server. Muat ulang data sebelum menyimpan perubahan.', 409);
        }
    }

    /**
     * SPK rows from the web form (first SPK, amendments...). Rows missing from the form are
     * deleted with their files; the project's main nomor_spk / file follow the rows.
     *
     * @param  array<int, array{id?: int|string|null, judul_spk?: ?string, nomor_spk?: ?string, keterangan?: ?string, file?: ?UploadedFile, remove_file?: bool|string|null}>  $items
     */
    private function syncSpks(Project $project, array $items): void
    {
        $existing = $project->spks()->get()->keyBy('id');
        $keptIds = [];
        $latestNomorSpk = null;
        $firstFilePath = null;
        $firstOriginalName = null;

        foreach (array_values($items) as $index => $item) {
            $id = ! empty($item['id']) ? (int) $item['id'] : null;
            $judul = trim((string) ($item['judul_spk'] ?? ''));
            $nomor = trim((string) ($item['nomor_spk'] ?? ''));
            $keterangan = trim((string) ($item['keterangan'] ?? ''));
            $removeFile = ! empty($item['remove_file']);
            $uploaded = ($item['file'] ?? null) instanceof UploadedFile ? $item['file'] : null;

            // Skip completely empty rows
            if ($judul === '' && $nomor === '' && $keterangan === '' && ! $uploaded && ! $id) {
                continue;
            }

            if ($judul === '') {
                $judul = $index === 0 ? 'SPK Pertama' : ('SPK Amandemen '.$index);
            }

            /** @var ProjectSpk|null $spk */
            $spk = ($id && $existing->has($id)) ? $existing->get($id) : null;
            $filePath = $spk?->file_path;
            $originalName = $spk?->original_name;

            if ($removeFile && $filePath) {
                $this->deleteSpkFile($filePath);
                $filePath = null;
                $originalName = null;
            }

            if ($uploaded) {
                if ($filePath) {
                    $this->deleteSpkFile($filePath);
                }
                [$filePath, $originalName] = $this->storeSpkFile($uploaded, $project->kode_proyek.'_spk'.($index + 1));
            }

            $attributes = [
                'judul_spk' => $judul,
                'nomor_spk' => $nomor !== '' ? $nomor : null,
                'keterangan' => $keterangan !== '' ? $keterangan : null,
                'file_path' => $filePath,
                'original_name' => $originalName,
                'urutan' => $index,
            ];

            if ($spk) {
                $spk->update($attributes);
            } else {
                $spk = $project->spks()->create($attributes);
            }

            $keptIds[] = $spk->id;
            if ($nomor !== '') {
                $latestNomorSpk = $nomor;
            }
            if ($firstFilePath === null && $filePath) {
                $firstFilePath = $filePath;
                $firstOriginalName = $originalName;
            }
        }

        foreach ($existing as $oldId => $oldSpk) {
            if (! in_array($oldId, $keptIds, true)) {
                if ($oldSpk->file_path) {
                    $this->deleteSpkFile($oldSpk->file_path);
                }
                $oldSpk->delete();
            }
        }

        // The project's main nomor_spk is used when generating Berita Acara.
        $project->update([
            'nomor_spk' => $latestNomorSpk ?: $project->nomor_spk,
            'spk_file_path' => $firstFilePath,
            'spk_original_name' => $firstOriginalName,
        ]);
    }

    // Conversion appliances from the web form. A row missing from the form is deleted, or only
    // deactivated once an SK holds a count for it; the kode of such an item stays as it is,
    // because BA templates refer to it.
    private function syncConversionItems(Project $project, array $items): void
    {
        $existing = $project->conversionItems()->withCount('values')->get()->keyBy('id');
        $sentIds = collect($items)->pluck('id')->filter()->map(fn ($id) => (int) $id)->all();

        // Removed rows first, so a new row may take over their kode.
        foreach ($existing as $oldId => $old) {
            if (in_array($oldId, $sentIds, true)) {
                continue;
            }
            if ($old->values_count > 0) {
                $old->update(['is_active' => false]);
            } else {
                $old->delete();
                $existing->forget($oldId);
            }
        }

        foreach (array_values($items) as $index => $item) {
            $id = ! empty($item['id']) ? (int) $item['id'] : null;
            $kode = trim($item['kode']);
            // A new row with the kode of a deactivated item brings that item back.
            $current = ($id && $existing->has($id)) ? $existing->get($id) : $existing->firstWhere('kode', $kode);
            $satuan = trim((string) ($item['satuan'] ?? ''));

            $attributes = [
                'kode' => $current && $current->values_count > 0 ? $current->kode : $kode,
                'nama' => trim($item['nama']),
                'satuan' => $satuan !== '' ? $satuan : 'unit',
                'urutan' => $index,
                'is_active' => (bool) ($item['is_active'] ?? true),
            ];

            if ($current) {
                $current->update($attributes);
            } else {
                $project->conversionItems()->create($attributes);
            }
        }
    }

    /** Replaces the coverage areas; blank and duplicate rows are skipped. */
    private function syncRegions(Project $project, array $regions, bool $hasPadukuhanDetail): void
    {
        $project->regions()->delete();

        $seen = [];
        $rows = [];
        $now = now();

        foreach ($regions as $region) {
            $prov = trim((string) ($region['provinsi'] ?? ''));
            $kota = trim((string) ($region['kota_kabupaten'] ?? ''));
            $kec = trim((string) ($region['kecamatan'] ?? ''));
            $kel = trim((string) ($region['kelurahan'] ?? ''));
            $pad = $hasPadukuhanDetail ? trim((string) ($region['padukuhan'] ?? '')) : '';

            if ($prov === '' || $kota === '' || $kec === '' || $kel === '') {
                continue;
            }

            $key = mb_strtolower("{$prov}|{$kota}|{$kec}|{$kel}|{$pad}");
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $rows[] = [
                'project_id' => $project->id,
                'provinsi' => $prov,
                'kota_kabupaten' => $kota,
                'kecamatan' => $kec,
                'kelurahan' => $kel,
                'padukuhan' => $pad !== '' ? $pad : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            // Keep the location pickers (location_options) in sync
            LocationOption::ensureHierarchy($prov, $kota, $kec, $kel);
        }

        if ($rows !== []) {
            $project->regions()->insert($rows);
        }
    }

    /** @return array{0: string, 1: string} relative path under storage/app, original file name */
    private function storeSpkFile(UploadedFile $file, string $kodeProyek): array
    {
        $safeCode = preg_replace('/[^A-Za-z0-9_\-]/', '_', strtoupper(trim($kodeProyek)));
        $ext = strtolower($file->getClientOriginalExtension() ?: 'pdf');
        $relativeDir = 'projects/spk';
        $absoluteDir = storage_path('app/'.$relativeDir);

        if (! is_dir($absoluteDir)) {
            mkdir($absoluteDir, 0755, true);
        }

        $filename = sprintf('SPK_%s_%s_%s.%s', $safeCode, now()->format('Ymd_His'), Str::random(6), $ext);
        $file->move($absoluteDir, $filename);

        return ["{$relativeDir}/{$filename}", $file->getClientOriginalName()];
    }

    private function deleteSpkFile(string $relativePath): void
    {
        $absolute = storage_path('app/'.ltrim($relativePath, '/'));
        if (is_file($absolute)) {
            @unlink($absolute);
        }
    }
}
