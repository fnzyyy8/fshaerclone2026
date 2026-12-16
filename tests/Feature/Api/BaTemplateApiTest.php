<?php

namespace Tests\Feature\Api;

use App\Models\BaTemplate;
use App\Models\CalonPelanggan;
use App\Models\Project;
use App\Models\SkData;
use App\Models\User;
use App\Services\BaTemplateService;
use App\Support\BaTemplates\BaPlaceholders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** /api/v1/ba-templates and /signatures/{customer}/ba-data: the offline BA preview on the phone. */
class BaTemplateApiTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private BaTemplate $template;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::create(['nama_proyek' => 'Proyek A', 'kode_proyek' => 'A-01']);
        $this->template = $this->templateFor($this->project, withFields: true);

        $this->officer = User::factory()->create(['is_active' => true]);
        $this->officer->assignRole('sk');
        $this->project->users()->attach($this->officer);

        CalonPelanggan::create([
            'project_id' => $this->project->id,
            'reff_id_pelanggan' => '330101',
            'nama_pelanggan' => 'Budi',
            'alamat' => 'Jl. Uji',
            'no_telepon' => '081234567890',
            'status' => 'lanjut',
            'progress_status' => 'sk',
            'tanggal_registrasi' => now(),
        ]);
        SkData::create(['reff_id_pelanggan' => '330101', 'status' => 'draft', 'tanggal_instalasi' => '2026-12-15']);
    }

    protected function tearDown(): void
    {
        BaTemplate::all()->each->delete();
        parent::tearDown();
    }

    private function templateFor(Project $project, bool $withFields): BaTemplate
    {
        $spk = $project->spks()->create(['judul_spk' => 'SPK', 'nomor_spk' => '001/SPK', 'urutan' => 1]);
        $base = "ba-templates/{$project->id}/{$spk->id}/ba_sk_test";
        @mkdir(dirname(storage_path("app/{$base}.pdf")), 0755, true);
        file_put_contents(storage_path("app/{$base}_base.pdf"), '%PDF-1.4 base');

        return $spk->baTemplates()->create([
            'ba_type' => 'ba_sk',
            'docx_path' => "{$base}.docx",
            'pdf_path' => "{$base}.pdf",
            'base_pdf_path' => $withFields ? "{$base}_base.pdf" : null,
            'original_name' => 'BA_SK.docx',
            'size' => 10,
            'sha256' => str_repeat('a', 64),
            'placeholders' => [
                'calon_pelanggan.nama_pelanggan', 'calon_pelanggan.email', 'sk_data.tanggal_instalasi|hari',
                'ttd.pelanggan', 'ttd.nama_pelanggan',
            ],
            'fields' => $withFields ? [['placeholder' => 'calon_pelanggan.nama_pelanggan', 'page' => 0, 'x' => 72, 'y' => 700, 'font_size' => 11, 'width' => 300]] : null,
        ]);
    }

    public function test_index_lists_only_the_templates_of_the_users_projects(): void
    {
        $this->templateFor(Project::create(['nama_proyek' => 'Proyek B', 'kode_proyek' => 'B-01']), withFields: false);
        Sanctum::actingAs($this->officer);

        $this->getJson('/api/v1/ba-templates')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->template->id)
            ->assertJsonPath('data.0.module', 'sk')
            ->assertJsonPath('data.0.has_fields', true);
    }

    public function test_base_and_fields_are_served_to_the_project(): void
    {
        Sanctum::actingAs($this->officer);

        $this->get("/api/v1/ba-templates/{$this->template->id}/base")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->getJson("/api/v1/ba-templates/{$this->template->id}/fields")
            ->assertOk()
            ->assertJsonPath('data.0.placeholder', 'calon_pelanggan.nama_pelanggan');
    }

    public function test_another_projects_template_is_refused(): void
    {
        $other = $this->templateFor(Project::create(['nama_proyek' => 'Proyek B', 'kode_proyek' => 'B-01']), withFields: true);
        Sanctum::actingAs($this->officer);

        $this->get("/api/v1/ba-templates/{$other->id}/base")->assertForbidden();
        $this->getJson("/api/v1/ba-templates/{$other->id}/fields")->assertForbidden();
    }

    public function test_a_template_without_fields_is_not_found(): void
    {
        $this->template->update(['base_pdf_path' => null, 'fields' => null]);
        Sanctum::actingAs($this->officer);

        $this->get("/api/v1/ba-templates/{$this->template->id}/base")->assertNotFound();
        $this->getJson("/api/v1/ba-templates/{$this->template->id}/fields")->assertNotFound();
    }

    public function test_ba_data_holds_the_raw_values_and_the_template_ids(): void
    {
        Sanctum::actingAs($this->officer);

        $this->getJson('/api/v1/signatures/330101/ba-data')
            ->assertOk()
            ->assertJsonPath('data.values', [
                'calon_pelanggan.nama_pelanggan' => 'Budi',
                'calon_pelanggan.email' => '',
                'sk_data.tanggal_instalasi' => '2026-12-15',
                'ttd.nama_pelanggan' => 'Budi',
            ])
            ->assertJsonPath('data.templates.ba_sk', $this->template->id);
    }

    public function test_raw_values_formatted_match_the_official_ba(): void
    {
        $values = app(BaTemplateService::class)->rawValues($this->template, CalonPelanggan::find('330101'));

        $this->assertSame('Selasa', BaPlaceholders::format($values['sk_data.tanggal_instalasi'], 'hari'));
        $this->assertArrayNotHasKey('ttd.pelanggan', $values);
    }
}
