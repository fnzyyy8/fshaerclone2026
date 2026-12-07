<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\LocationOption;
use App\Models\Project;
use App\Models\ProjectSpk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    public function index(Request $request): Response
    {
        $query = Project::with(['regions', 'spks'])
            ->withCount(['customers', 'users', 'jalurClusters', 'hseDailyReports']);

        if ($request->filled('search')) {
            $s = trim((string) $request->input('search'));
            $query->where(function ($q) use ($s) {
                $q->where('nama_proyek', 'like', "%{$s}%")
                    ->orWhere('kode_proyek', 'like', "%{$s}%")
                    ->orWhere('nomor_spk', 'like', "%{$s}%")
                    ->orWhereHas('spks', function ($sq) use ($s) {
                        $sq->where('judul_spk', 'like', "%{$s}%")
                            ->orWhere('nomor_spk', 'like', "%{$s}%")
                            ->orWhere('keterangan', 'like', "%{$s}%");
                    })
                    ->orWhereHas('regions', function ($rq) use ($s) {
                        $rq->where('provinsi', 'like', "%{$s}%")
                            ->orWhere('kota_kabupaten', 'like', "%{$s}%")
                            ->orWhere('kecamatan', 'like', "%{$s}%")
                            ->orWhere('kelurahan', 'like', "%{$s}%");
                    });
            });
        }

        if ($request->filled('status')) {
            if ($request->input('status') === 'active') {
                $query->where('is_active', true);
            } elseif ($request->input('status') === 'inactive') {
                $query->where('is_active', false);
            }
        }

        $projects = $query->orderByDesc('created_at')->paginate(15)->withQueryString()
            ->through(fn (Project $project) => [
                'id' => $project->id,
                'nama_proyek' => $project->nama_proyek,
                'kode_proyek' => $project->kode_proyek,
                'nomor_spk' => $project->nomor_spk,
                'spk_url' => $project->hasSpkFile() ? route('projects.spk', $project) : null,
                'tanggal_mulai' => $project->tanggal_mulai?->format('d/m/Y'),
                'tanggal_selesai' => $project->tanggal_selesai?->format('d/m/Y'),
                'has_padukuhan_detail' => (bool) $project->has_padukuhan_detail,
                'is_active' => (bool) $project->is_active,
                'region_summary' => $project->region_summary,
                'users_count' => $project->users_count,
                'customers_count' => $project->customers_count,
                'jalur_clusters_count' => $project->jalur_clusters_count,
                'spks' => $project->spks->map(fn (ProjectSpk $spk) => [
                    'id' => $spk->id,
                    'judul_spk' => $spk->judul_spk,
                    'nomor_spk' => $spk->nomor_spk,
                    'keterangan' => $spk->keterangan,
                    'file_url' => $spk->hasFile() ? route('projects.spk.item', [$project, $spk]) : null,
                ])->values(),
            ]);

        return Inertia::render('projects/Index', [
            'projects' => $projects,
            'filters' => [
                'search' => (string) $request->input('search', ''),
                'status' => (string) $request->input('status', ''),
            ],
        ]);
    }

    public function create(): Response
    {
        $project = new Project([
            'is_active' => true,
            'has_padukuhan_detail' => false,
        ]);
        $locationHierarchy = LocationOption::getHierarchyForForms();

        return $this->renderForm($project, [], [], $locationHierarchy);
    }

    public function store(Request $request)
    {
        $validated = $this->validateProject($request);

        DB::beginTransaction();
        try {
            $project = Project::create([
                'nama_proyek' => $validated['nama_proyek'],
                'kode_proyek' => strtoupper(trim($validated['kode_proyek'])),
                'nomor_spk' => $validated['nomor_spk'] ?? null,
                'tanggal_mulai' => $validated['tanggal_mulai'] ?? null,
                'tanggal_selesai' => $validated['tanggal_selesai'] ?? null,
                'has_padukuhan_detail' => (bool) ($validated['has_padukuhan_detail'] ?? false),
                'is_active' => (bool) ($validated['is_active'] ?? true),
                'created_by' => Auth::id(),
                'updated_by' => Auth::id(),
            ]);

            $this->syncSpks($project, $request);
            $this->syncRegions($project, $validated['regions'], (bool) $project->has_padukuhan_detail);

            DB::commit();

            $message = "Proyek \"{$project->nama_proyek}\" ({$project->kode_proyek}) berhasil ditambahkan.";

            // Mobile app (POST /api/v1/projects)
            if ($request->expectsJson() && ! $request->inertia()) {
                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'data' => $project->only(['id', 'nama_proyek', 'kode_proyek', 'nomor_spk', 'tanggal_mulai', 'tanggal_selesai']),
                ], 201);
            }

            return redirect()
                ->route('projects.index')
                ->with('success', $message);
        } catch (\Throwable $e) {
            DB::rollBack();

            if ($request->expectsJson() && ! $request->inertia()) {
                report($e);

                return response()->json(['success' => false, 'message' => 'Gagal menyimpan proyek.'], 500);
            }

            return back()
                ->withInput()
                ->with('error', 'Gagal menyimpan proyek: '.$e->getMessage());
        }
    }

    public function edit(Project $project): Response
    {
        $project->load(['regions', 'spks']);
        $locationHierarchy = LocationOption::getHierarchyForForms();

        $initialRegions = $project->regions->map(fn ($r) => [
            'provinsi' => $r->provinsi,
            'kota_kabupaten' => $r->kota_kabupaten,
            'kecamatan' => $r->kecamatan,
            'kelurahan' => $r->kelurahan,
            'padukuhan' => $r->padukuhan ?? '',
        ])->values()->all();

        $initialSpks = $project->spks->map(fn (ProjectSpk $s) => [
            'id' => $s->id,
            'judul_spk' => $s->judul_spk,
            'nomor_spk' => $s->nomor_spk ?? '',
            'keterangan' => $s->keterangan ?? '',
            'has_file' => $s->hasFile(),
            'original_name' => $s->original_name ?? '',
            'preview_url' => $s->hasFile() ? route('projects.spk.item', [$project, $s]) : null,
            'remove_file' => false,
        ])->values()->all();

        return $this->renderForm($project, $initialRegions, $initialSpks, $locationHierarchy);
    }

    private function renderForm(Project $project, array $regions, array $spks, array $locationHierarchy): Response
    {
        return Inertia::render('projects/Form', [
            'project' => [
                'id' => $project->id,
                'nama_proyek' => $project->nama_proyek ?? '',
                'kode_proyek' => $project->kode_proyek ?? '',
                'nomor_spk' => $project->nomor_spk ?? '',
                'tanggal_mulai' => $project->tanggal_mulai?->format('Y-m-d') ?? '',
                'tanggal_selesai' => $project->tanggal_selesai?->format('Y-m-d') ?? '',
                'is_active' => (bool) ($project->is_active ?? true),
                'has_padukuhan_detail' => (bool) $project->has_padukuhan_detail,
            ],
            'regions' => $regions,
            'spks' => $spks,
            'locationHierarchy' => $locationHierarchy,
        ]);
    }

    public function update(Request $request, Project $project)
    {
        $validated = $this->validateProject($request, $project->id);

        DB::beginTransaction();
        try {
            $updateData = [
                'nama_proyek' => $validated['nama_proyek'],
                'kode_proyek' => strtoupper(trim($validated['kode_proyek'])),
                'nomor_spk' => $validated['nomor_spk'] ?? null,
                'tanggal_mulai' => $validated['tanggal_mulai'] ?? null,
                'tanggal_selesai' => $validated['tanggal_selesai'] ?? null,
                'has_padukuhan_detail' => (bool) ($validated['has_padukuhan_detail'] ?? false),
                'is_active' => (bool) ($validated['is_active'] ?? true),
                'updated_by' => Auth::id(),
            ];

            $project->update($updateData);
            $this->syncSpks($project, $request);
            $this->syncRegions($project, $validated['regions'], (bool) $project->has_padukuhan_detail);

            DB::commit();

            return redirect()
                ->route('projects.index')
                ->with('success', "Proyek \"{$project->nama_proyek}\" berhasil diperbarui.");
        } catch (\Throwable $e) {
            DB::rollBack();

            return back()
                ->withInput()
                ->with('error', 'Gagal memperbarui proyek: '.$e->getMessage());
        }
    }

    public function destroy(Project $project)
    {
        $name = $project->nama_proyek;
        if ($project->spk_file_path) {
            $this->deleteSpkFile($project->spk_file_path);
        }
        $project->delete();

        return redirect()
            ->route('projects.index')
            ->with('success', "Proyek \"{$name}\" berhasil dihapus.");
    }

    /**
     * Mobile app: one project with its coverage areas, to fill the edit form (GET /api/v1/projects/{project}).
     */
    public function apiShow(Project $project): JsonResponse
    {
        $project->load('regions');

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $project->id,
                'nama_proyek' => $project->nama_proyek,
                'kode_proyek' => $project->kode_proyek,
                'nomor_spk' => $project->nomor_spk,
                'tanggal_mulai' => $project->tanggal_mulai?->format('Y-m-d'),
                'tanggal_selesai' => $project->tanggal_selesai?->format('Y-m-d'),
                'has_padukuhan_detail' => (bool) $project->has_padukuhan_detail,
                'updated_at' => $project->updated_at?->toIso8601String(),
                'regions' => $project->regions->map(fn ($r) => [
                    'provinsi' => $r->provinsi,
                    'kota_kabupaten' => $r->kota_kabupaten,
                    'kecamatan' => $r->kecamatan,
                    'kelurahan' => $r->kelurahan,
                    'padukuhan' => $r->padukuhan ?? '',
                ])->values(),
            ],
        ]);
    }

    /**
     * Mobile app: edit a project (PUT /api/v1/projects/{project}).
     * Unlike update(), it only changes what the app's form has: SPK documents, is_active and
     * has_padukuhan_detail stay as they are (update() would delete SPKs missing from the request).
     */
    public function apiUpdate(Request $request, Project $project): JsonResponse
    {
        if ($request->filled('expected_updated_at') && $project->updated_at) {
            try {
                $expected = Carbon::parse((string) $request->input('expected_updated_at'));
                if ($project->updated_at->getTimestamp() > $expected->getTimestamp()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Data proyek telah diubah oleh pengguna lain di server. Muat ulang data sebelum menyimpan perubahan.',
                    ], 409);
                }
            } catch (\Throwable) {
                // Ignore malformed client timestamp
            }
        }

        $validated = $this->validateProject($request, $project->id);

        DB::beginTransaction();
        try {
            $project->update([
                'nama_proyek' => $validated['nama_proyek'],
                'kode_proyek' => strtoupper(trim($validated['kode_proyek'])),
                'nomor_spk' => $validated['nomor_spk'] ?? null,
                'tanggal_mulai' => $validated['tanggal_mulai'] ?? null,
                'tanggal_selesai' => $validated['tanggal_selesai'] ?? null,
                'updated_by' => Auth::id(),
            ]);
            $this->syncRegions($project, $validated['regions'], (bool) $project->has_padukuhan_detail);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);

            return response()->json(['success' => false, 'message' => 'Gagal memperbarui proyek.'], 500);
        }

        return response()->json([
            'success' => true,
            'message' => "Proyek \"{$project->nama_proyek}\" berhasil diperbarui.",
            'data' => $project->only(['id', 'nama_proyek', 'kode_proyek', 'nomor_spk', 'tanggal_mulai', 'tanggal_selesai']),
        ]);
    }

    /**
     * Mobile app: delete a project (DELETE /api/v1/projects/{project}). Same soft delete as destroy().
     */
    public function apiDestroy(Project $project): JsonResponse
    {
        $name = $project->nama_proyek;
        if ($project->spk_file_path) {
            $this->deleteSpkFile($project->spk_file_path);
        }
        $project->delete();

        return response()->json(['success' => true, 'message' => "Proyek \"{$name}\" berhasil dihapus."]);
    }

    /**
     * Preview / download file SPK proyek.
     */
    public function spkFile(Request $request, Project $project)
    {
        $user = $request->user();
        if (! $user || ! $user->canAccessProject($project->id)) {
            abort(403, 'Anda tidak memiliki akses ke dokumen SPK proyek ini.');
        }

        if (! $project->hasSpkFile()) {
            abort(404, 'File SPK belum diupload.');
        }

        $path = $project->spkAbsolutePath();
        $filename = $project->spk_original_name ?: ('SPK_'.$project->kode_proyek.'.'.pathinfo($path, PATHINFO_EXTENSION));

        return response()->file($path, [
            'Content-Disposition' => 'inline; filename="'.str_replace('"', '', $filename).'"',
        ]);
    }

    /**
     * Preview / download file SPK item tertentu (SPK Pertama, Amandemen 1, dst.).
     */
    public function spkItem(Request $request, Project $project, ProjectSpk $spk)
    {
        $user = $request->user();
        if (! $user || ! $user->canAccessProject($project->id)) {
            abort(403, 'Anda tidak memiliki akses ke dokumen SPK proyek ini.');
        }

        if ((int) $spk->project_id !== (int) $project->id) {
            abort(404, 'Dokumen SPK tidak ditemukan pada proyek ini.');
        }

        if (! $spk->hasFile()) {
            abort(404, 'File SPK belum diupload.');
        }

        $path = $spk->absolutePath();
        $filename = $spk->original_name ?: ('SPK_'.$project->kode_proyek.'_'.$spk->id.'.'.pathinfo($path, PATHINFO_EXTENSION));

        return response()->file($path, [
            'Content-Disposition' => 'inline; filename="'.str_replace('"', '', $filename).'"',
        ]);
    }

    /**
     * JSON hierarki wilayah untuk 1 proyek (dipakai form pelanggan & filter dashboard).
     */
    public function regionsJson(Request $request, Project $project): JsonResponse
    {
        $user = $request->user();
        if (! $user || ! $user->canAccessProject($project->id)) {
            return response()->json(['success' => false, 'message' => 'Akses proyek ditolak.'], 403);
        }

        $project->load('regions');

        return response()->json([
            'success' => true,
            'data' => $project->getRegionHierarchy(),
        ]);
    }

    protected function validateProject(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'nama_proyek' => ['required', 'string', 'max:180'],
            'kode_proyek' => [
                'required',
                'string',
                'max:60',
                Rule::unique('projects', 'kode_proyek')->ignore($ignoreId)->whereNull('deleted_at'),
            ],
            'nomor_spk' => ['nullable', 'string', 'max:180'],
            'spk_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'spks' => ['nullable', 'array'],
            'spks.*.id' => ['nullable', 'integer'],
            'spks.*.judul_spk' => ['nullable', 'string', 'max:150'],
            'spks.*.nomor_spk' => ['nullable', 'string', 'max:180'],
            'spks.*.keterangan' => ['nullable', 'string', 'max:1000'],
            'spks.*.file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'spks.*.remove_file' => ['nullable', 'boolean'],
            'tanggal_mulai' => ['nullable', 'date'],
            'tanggal_selesai' => ['nullable', 'date', 'after_or_equal:tanggal_mulai'],
            'has_padukuhan_detail' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'regions' => ['required', 'array', 'min:1'],
            'regions.*.provinsi' => ['required', 'string', 'max:120'],
            'regions.*.kota_kabupaten' => ['required', 'string', 'max:120'],
            'regions.*.kecamatan' => ['required', 'string', 'max:120'],
            'regions.*.kelurahan' => ['required', 'string', 'max:120'],
            'regions.*.padukuhan' => ['nullable', 'string', 'max:120'],
        ], [
            'nama_proyek.required' => 'Nama proyek wajib diisi.',
            'kode_proyek.required' => 'Kode unik proyek wajib diisi.',
            'kode_proyek.unique' => 'Kode unik proyek sudah digunakan.',
            'tanggal_selesai.after_or_equal' => 'Tanggal selesai harus sama atau setelah tanggal mulai.',
            'regions.required' => 'Minimal 1 wilayah cakupan proyek wajib ditambahkan.',
            'regions.min' => 'Minimal 1 wilayah cakupan proyek wajib ditambahkan.',
            'regions.*.provinsi.required' => 'Provinsi pada setiap baris wilayah wajib diisi.',
            'regions.*.kota_kabupaten.required' => 'Kota/Kabupaten pada setiap baris wilayah wajib diisi.',
            'regions.*.kecamatan.required' => 'Kecamatan pada setiap baris wilayah wajib diisi.',
            'regions.*.kelurahan.required' => 'Kelurahan pada setiap baris wilayah wajib diisi.',
        ]);
    }

    protected function syncSpks(Project $project, Request $request): void
    {
        $items = (array) $request->input('spks', []);
        $existingMap = $project->spks()->get()->keyBy('id');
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
            $uploaded = $request->file("spks.{$index}.file");

            // Lewati baris kosong sama sekali
            if ($judul === '' && $nomor === '' && $keterangan === '' && ! $uploaded && ! $id) {
                continue;
            }

            if ($judul === '') {
                $judul = $index === 0 ? 'SPK Pertama' : ('SPK Amandemen '.$index);
            }

            /** @var ProjectSpk|null $spk */
            $spk = ($id && $existingMap->has($id)) ? $existingMap->get($id) : null;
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

            if ($spk) {
                $spk->update([
                    'judul_spk' => $judul,
                    'nomor_spk' => $nomor !== '' ? $nomor : null,
                    'keterangan' => $keterangan !== '' ? $keterangan : null,
                    'file_path' => $filePath,
                    'original_name' => $originalName,
                    'urutan' => $index,
                ]);
            } else {
                $spk = $project->spks()->create([
                    'judul_spk' => $judul,
                    'nomor_spk' => $nomor !== '' ? $nomor : null,
                    'keterangan' => $keterangan !== '' ? $keterangan : null,
                    'file_path' => $filePath,
                    'original_name' => $originalName,
                    'urutan' => $index,
                ]);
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

        // Hapus SPK yang dihapus dari form beserta filenya
        foreach ($existingMap as $oldId => $oldSpk) {
            if (! in_array($oldId, $keptIds, true)) {
                if ($oldSpk->file_path) {
                    $this->deleteSpkFile($oldSpk->file_path);
                }
                $oldSpk->delete();
            }
        }

        // Sinkronkan nomor_spk utama proyek (dipakai pada generate BA)
        $project->update([
            'nomor_spk' => $latestNomorSpk ?: $project->nomor_spk,
            'spk_file_path' => $firstFilePath,
            'spk_original_name' => $firstOriginalName,
        ]);
    }

    protected function syncRegions(Project $project, array $regions, bool $hasPadukuhanDetail): void
    {
        $project->regions()->delete();

        $seen = [];
        $rows = [];
        $now = now();

        foreach ($regions as $r) {
            $prov = trim((string) ($r['provinsi'] ?? ''));
            $kota = trim((string) ($r['kota_kabupaten'] ?? ''));
            $kec = trim((string) ($r['kecamatan'] ?? ''));
            $kel = trim((string) ($r['kelurahan'] ?? ''));
            $pad = $hasPadukuhanDetail ? trim((string) ($r['padukuhan'] ?? '')) : '';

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

            // Pastikan opsi lokasi tersinkronisasi di location_options
            LocationOption::ensureHierarchy($prov, $kota, $kec, $kel);
        }

        if (! empty($rows)) {
            $project->regions()->insert($rows);
        }
    }

    protected function storeSpkFile($file, string $kodeProyek): array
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

    protected function deleteSpkFile(string $relativePath): void
    {
        $abs = storage_path('app/'.ltrim($relativePath, '/'));
        if (is_file($abs)) {
            @unlink($abs);
        }
    }
}
