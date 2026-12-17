<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\BaTemplate\StoreBaTemplateRequest;
use App\Models\BaSignature;
use App\Models\BaTemplate;
use App\Models\Project;
use App\Models\ProjectSpk;
use App\Services\BaTemplateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/** BA templates on the project detail page (super admin). */
class BaTemplateController extends Controller
{
    public function __construct(private readonly BaTemplateService $templates) {}

    public function store(StoreBaTemplateRequest $request, Project $project, ProjectSpk $spk): RedirectResponse
    {
        abort_unless($request->user()->canAccessProject($project->id), 403);
        abort_if((int) $spk->project_id !== (int) $project->id, 404);
        $template = $this->templates->upload($spk, $request->validated('ba_type'), $request->file('file'), $request->user());

        return back()->with('success', sprintf(
            'Template %s untuk %s tersimpan.',
            BaSignature::shortLabelFor($template->ba_type),
            $spk->judul_spk,
        ));
    }

    /** The uploaded Word file, as it was uploaded. */
    public function download(Project $project, BaTemplate $template): BinaryFileResponse
    {
        $this->assertBelongs($project, $template);

        return response()->download(storage_path('app/'.$template->docx_path), $template->original_name);
    }

    /** The template filled with sample data, as PDF in the browser. */
    public function preview(Project $project, BaTemplate $template): Response|RedirectResponse
    {

        $this->assertBelongs($project, $template);

        try {
            $pdf = $this->templates->previewPdf($template);
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Pratinjau gagal dibuat. Coba lagi beberapa saat lagi.');
        }

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Contoh '.$template->original_name.'.pdf"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        ]);
    }

    public function destroy(Project $project, BaTemplate $template): RedirectResponse
    {
        $this->assertBelongs($project, $template);

        $label = BaSignature::shortLabelFor($template->ba_type);
        if (! $this->templates->canDelete($project, $template->ba_type)) {
            return back()->with('error', "Template {$label} tidak bisa dihapus: pekerjaan modul ini sudah dimulai di proyek ini.");
        }

        $this->templates->delete($template);

        return back()->with('success', "Template {$label} dihapus.");
    }

    private function assertBelongs(Project $project, BaTemplate $template): void
    {
        abort_unless(Auth::user()->canAccessProject($project->id), 403);
        abort_unless($template->spk?->project_id === $project->id, 404);
    }
}
