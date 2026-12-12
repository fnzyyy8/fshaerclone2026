<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Project\StoreProjectRequest;
use App\Http\Requests\Project\UpdateProjectRequest;
use App\Http\Resources\Project\ProjectIndexResource;
use App\Jobs\MeasureProjectStorage;
use App\Models\LocationOption;
use App\Models\Project;
use App\Models\ProjectSpk;
use App\Services\ProjectService;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Projects pages (super admin) and SPK documents. The mobile app uses Api\V1\ProjectController. */
class ProjectController extends Controller
{
    public function __construct(private readonly ProjectService $projects) {}

    public function index(Request $request): Response
    {
        $filters = [
            'search' => (string) $request->input('search', ''),
            'status' => (string) $request->input('status', ''),
            'per_page' => (string) $request->input('per_page', ''),
            'sort_by' => (string) $request->input('sort_by', ''),
            'sort_direction' => (string) $request->input('sort_direction', ''),
        ];

        // 5 rows by default, like every list table; at most 50.
        $perPage = min(max((int) $request->input('per_page', 5), 5), 50);

        $projects = $this->projects->paginateForAdmin($filters, $perPage)
            ->through(fn (Project $project) => (new ProjectIndexResource($project))->resolve());

        return Inertia::render('projects/Index', [
            'projects' => $projects,
            'filters' => $filters,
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

    public function store(StoreProjectRequest $request): RedirectResponse
    {
        $project = $this->projects->create($request->validated(), $request->user());

        return redirect()
            ->route('projects.index')
            ->with('success', "Proyek \"{$project->nama_proyek}\" ({$project->kode_proyek}) berhasil ditambahkan.");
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
                'area' => $project->area ?? '',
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

    public function update(UpdateProjectRequest $request, Project $project): RedirectResponse
    {
        $this->projects->update($project, $request->validated(), $request->user());

        return redirect()
            ->route('projects.index')
            ->with('success', "Proyek \"{$project->nama_proyek}\" berhasil diperbarui.");
    }

    /** "Hitung ulang" on the Projects page: re-measure every project's storage in the queue. */
    public function refreshStorage(): RedirectResponse
    {
        MeasureProjectStorage::dispatch();

        return redirect()
            ->route('projects.index')
            ->with('success', 'Penghitungan memori dimulai. Muat ulang halaman ini dalam beberapa menit.');
    }

    public function destroy(Project $project): RedirectResponse
    {
        $name = $project->nama_proyek;
        $this->projects->delete($project);

        return redirect()
            ->route('projects.index')
            ->with('success', "Proyek \"{$name}\" berhasil dihapus.");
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

    /** Region tree of one project as JSON (customer form, dashboard filters). */
    public function regionsJson(Request $request, Project $project): JsonResponse
    {
        return ApiResponse::success($this->projects->regionHierarchy($project, $request->user()));
    }
}
