<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Project\StoreProjectRequest;
use App\Http\Requests\Project\UpdateProjectRequest;
use App\Http\Resources\Project\ProjectDetailResource;
use App\Http\Resources\Project\ProjectResource;
use App\Models\Project;
use App\Services\ProjectService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Projects for the mobile app: list and region tree for everyone, create / edit / delete for super admins. */
class ProjectController extends ApiController
{
    public function __construct(private readonly ProjectService $projects) {}

    /** Projects the user may work in (all of them for a super admin). */
    public function index(Request $request): JsonResponse
    {
        return $this->ok(ProjectResource::collection($this->projects->accessibleBy($request->user())));
    }

    public function store(StoreProjectRequest $request): JsonResponse
    {
        $project = $this->projects->create($request->validated(), $request->user());

        return $this->created(
            new ProjectResource($project),
            "Proyek \"{$project->nama_proyek}\" ({$project->kode_proyek}) berhasil ditambahkan.",
        );
    }

    public function show(Project $project): JsonResponse
    {
        return $this->ok(new ProjectDetailResource($project->load('regions')));
    }

    /** Only the fields of the app's form; SPK documents and web-only settings stay as they are. */
    public function update(UpdateProjectRequest $request, Project $project): JsonResponse
    {
        $project = $this->projects->updateDetails($project, $request->validated(), $request->user());

        return $this->ok(new ProjectResource($project), "Proyek \"{$project->nama_proyek}\" berhasil diperbarui.");
    }

    public function destroy(Project $project): JsonResponse
    {
        $name = $project->nama_proyek;
        $this->projects->delete($project);

        return $this->noContent("Proyek \"{$name}\" berhasil dihapus.");
    }

    public function regions(Request $request, Project $project): JsonResponse
    {
        return $this->ok($this->projects->regionHierarchy($project, $request->user()));
    }
}
