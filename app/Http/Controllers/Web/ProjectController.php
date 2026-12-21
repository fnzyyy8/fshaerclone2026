<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Project\StoreProjectRequest;
use App\Http\Requests\Project\UpdateProjectRequest;
use App\Http\Resources\Project\ProjectIndexResource;
use App\Jobs\MeasureProjectStorage;
use App\Models\BaSignature;
use App\Models\BaTemplate;
use App\Models\LocationOption;
use App\Models\Project;
use App\Models\ProjectConversionItem;
use App\Models\ProjectSpk;
use App\Services\BaTemplateService;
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

        $projects = $this->projects->paginateForAdmin($filters, $perPage, $request->user())
            ->through(fn (Project $project) => (new ProjectIndexResource($project))->resolve($request));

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
        $project = $this->projects->create($this->formData($request), $request->user());

        return redirect()
            ->route('projects.index')
            ->with('success', "Proyek \"{$project->nama_proyek}\" ({$project->kode_proyek}) berhasil ditambahkan.");
    }

    /**
     * Project detail: info, regions and SPKs, with the BA templates per SPK.
     */
    public function show(Request $request, Project $project, BaTemplateService $baTemplates): Response
    {
        abort_unless($request->user()->canAccessProject($project->id), 403);

        $project->load([
            'regions',
            'spks.baTemplates.uploader:id,full_name,name',
            'conversionItems',
        ])->loadCount(['customers', 'users']);

        return Inertia::render('projects/Show', [
            'project' => [
                'id' => $project->id,
                'nama_proyek' => $project->nama_proyek,
                'kode_proyek' => $project->kode_proyek,
                'area' => $project->area,
                'nomor_spk' => $project->nomor_spk,
                'tanggal_mulai' => $project->tanggal_mulai?->format('Y-m-d'),
                'tanggal_selesai' => $project->tanggal_selesai?->format('Y-m-d'),
                'is_active' => (bool) $project->is_active,
                'customers_count' => $project->customers_count,
                'users_count' => $project->users_count,
            ],
            'regions' => $project->regions->map(fn ($r) => [
                'provinsi' => $r->provinsi,
                'kota_kabupaten' => $r->kota_kabupaten,
                'kecamatan' => $r->kecamatan,
                'kelurahan' => $r->kelurahan,
                'padukuhan' => $r->padukuhan,
            ])->values()->all(),
            'conversionItems' => $project->conversionItems->map(fn (ProjectConversionItem $item) => [
                'kode' => $item->kode,
                'nama' => $item->nama,
                'satuan' => $item->satuan,
                'is_active' => $item->is_active,
            ])->values()->all(),
            'spks' => $project->spks->map(fn (ProjectSpk $spk) => [
                'id' => $spk->id,
                'judul_spk' => $spk->judul_spk,
                'nomor_spk' => $spk->nomor_spk,
                'keterangan' => $spk->keterangan,
                'file_url' => $spk->hasFile() ? route('projects.spk.item', [$project, $spk]) : null,
                // Template per BA type, e.g. ['ba_sk' => [...]].
                'ba_templates' => $spk->baTemplates->mapWithKeys(fn (BaTemplate $t) => [$t->ba_type => [
                    'id' => $t->id,
                    'original_name' => $t->original_name,
                    'size' => $t->size,
                    'placeholders' => $t->placeholders,
                    'uploaded_at' => $t->created_at?->toIso8601String(),
                    'uploaded_by' => $t->uploader?->full_name ?: $t->uploader?->name,
                    'preview_url' => route('projects.ba-templates.preview', [$project, $t]),
                    'download_url' => route('projects.ba-templates.download', [$project, $t]),
                ]])->all(),
            ])->values()->all(),
            // Per BA type: false once work of its module has started in the project.
            'baTemplateDeletable' => collect(BaSignature::allTypes())
                ->mapWithKeys(fn (string $type) => [$type => $baTemplates->canDelete($project, $type)])->all(),
            'baTypes' => collect(BaSignature::registry())
                ->map(fn (array $type, string $key) => [
                    'key' => $key,
                    'label' => $type['label'],
                    'short_label' => $type['short_label'],
                    'module' => $type['module'],
                ])->values()->all(),
        ]);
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

    // FormData leaves out an empty list, so a form whose last conversion item was removed sends none.
    private function formData(StoreProjectRequest $request): array
    {
        return $request->validated() + ['conversion_items' => []];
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
            // Items already counted in an SK keep their kode and can only be deactivated.
            'conversionItems' => $project->exists
                ? $project->conversionItems()->withCount('values')->get()->map(fn (ProjectConversionItem $item) => [
                    'id' => $item->id,
                    'kode' => $item->kode,
                    'nama' => $item->nama,
                    'satuan' => $item->satuan,
                    'is_active' => $item->is_active,
                    'used' => $item->values_count > 0,
                ])->values()->all()
                : [],
            'locationHierarchy' => $locationHierarchy,
        ]);
    }

    public function update(UpdateProjectRequest $request, Project $project): RedirectResponse
    {
        $this->projects->update($project, $this->formData($request), $request->user());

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
