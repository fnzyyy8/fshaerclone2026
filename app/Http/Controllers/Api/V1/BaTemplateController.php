<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Models\BaSignature;
use App\Models\BaTemplate;
use App\Models\CalonPelanggan;
use App\Models\ProjectSpk;
use App\Services\BaTemplateService;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * BA templates kept on the phone for the offline preview: the base PDF and the positions of its
 * placeholders (BaTemplateService::buildFields), plus a customer's values to fill them. The
 * official BA is still made on the server from the Word template.
 */
class BaTemplateController extends ApiController
{
    public function __construct(private readonly BaTemplateService $templates) {}

    /** The templates in use (first SPK) of the user's projects; id + version name what the phone keeps. */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $registry = BaSignature::registry();

        $templates = $this->templatesInUse($user->isSuperAdmin() ? null : $user->getProjectIds())
            ->map(fn (BaTemplate $t) => [
                'id' => $t->id,
                'project_id' => $t->spk->project_id,
                'ba_type' => $t->ba_type,
                'module' => $registry[$t->ba_type]['module'] ?? null,
                'sha256' => $t->sha256,
                // Changes with the docx and whenever the base PDF / positions are built again.
                'version' => substr(hash('sha256', $t->sha256.'|'.$t->updated_at?->getTimestamp().'|'.json_encode($t->fields)), 0, 16),
                'has_fields' => $t->base_pdf_path !== null && $t->fields !== null,
            ])
            ->values();

        return $this->ok($templates);
    }

    /** The base PDF: the template with its placeholders blanked, layout kept. */
    public function base(Request $request, BaTemplate $template): BinaryFileResponse|JsonResponse
    {
        if ($denied = $this->deny($request, $template)) {
            return $denied;
        }
        $path = $template->base_pdf_path ? storage_path('app/'.$template->base_pdf_path) : null;
        if (! $path || ! is_file($path)) {
            return ApiResponse::error('PDF dasar template belum tersedia.', 404);
        }

        return response()->file($path, ['Content-Type' => 'application/pdf']);
    }

    /** Where each placeholder sits in the base PDF. */
    public function fields(Request $request, BaTemplate $template): JsonResponse
    {
        if ($denied = $this->deny($request, $template)) {
            return $denied;
        }
        if ($template->fields === null) {
            return ApiResponse::error('Posisi penanda template belum tersedia.', 404);
        }

        return $this->ok($template->fields);
    }

    /**
     * The customer's values for the placeholders of every template of its project, unformatted,
     * and the template id per BA type, saved on the phone with the customer for offline use.
     */
    public function customerData(CalonPelanggan $customer): JsonResponse
    {
        $values = [];
        $ids = [];
        foreach ($this->templatesInUse([(int) $customer->project_id]) as $template) {
            $values += $this->templates->rawValues($template, $customer);
            $ids[$template->ba_type] = $template->id;
        }

        return $this->ok(['values' => (object) $values, 'templates' => (object) $ids]);
    }

    /**
     * Templates of the first SPK of each project (the ones BaTemplateService::templateFor uses).
     *
     * @param  list<int>|null  $projectIds  null for every project
     * @return Collection<int, BaTemplate>
     */
    private function templatesInUse(?array $projectIds)
    {
        $firstSpks = ProjectSpk::query()
            ->when($projectIds !== null, fn ($q) => $q->whereIn('project_id', $projectIds))
            ->orderBy('urutan')->orderBy('id')
            ->get()
            ->unique('project_id')
            ->pluck('id');

        return BaTemplate::with('spk')->whereIn('project_spk_id', $firstSpks)->orderBy('id')->get();
    }

    private function deny(Request $request, BaTemplate $template): ?JsonResponse
    {
        $template->loadMissing('spk');

        return $request->user()->canAccessProject($template->spk?->project_id)
            ? null
            : ApiResponse::error('Anda tidak memiliki akses ke template ini.', 403);
    }
}
