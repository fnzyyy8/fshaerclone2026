<?php

namespace Tests\Feature;

use App\Models\BaSignature;
use App\Models\BaTemplate;
use App\Models\CalonPelanggan;
use App\Models\Project;
use App\Models\ProjectSpk;
use App\Models\SkData;
use App\Models\User;
use App\Services\BaTemplateService;
use App\Support\BaTemplates\BaPlaceholders;
use App\Support\BaTemplates\DocxImage;
use App\Support\BaTemplates\DocxPlaceholderDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use ZipArchive;

class BaTemplateTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private bool $gotenbergFails = false;

    private ProjectSpk $spk;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*/forms/libreoffice/convert' => fn () => $this->gotenbergFails
            ? Http::response('error', 500)
            : Http::response('%PDF-1.4 fake', 200)]);
        $this->project = Project::create(['nama_proyek' => 'Proyek A', 'kode_proyek' => 'A-01']);
        $this->spk = $this->project->spks()->create(['judul_spk' => 'SPK Pertama', 'nomor_spk' => '001/SPK', 'urutan' => 1]);
    }

    protected function tearDown(): void
    {
        BaTemplate::all()->each->delete(); // removes the stored files
        parent::tearDown();
    }

    private function superAdmin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('super_admin');

        return $user;
    }

    /**
     * A minimal .docx whose paragraphs are given as lists of runs, so a placeholder can be
     * split over runs like Word does.
     *
     * @param  array<int, array<int, string>>  $paragraphs
     */
    private function docx(array $paragraphs, string $name = 'BA_SK.docx'): UploadedFile
    {
        $body = '';
        foreach ($paragraphs as $runs) {
            $body .= '<w:p>'.implode('', array_map(fn ($r) => '<w:r><w:t xml:space="preserve">'.htmlspecialchars($r).'</w:t></w:r>', $runs)).'</w:p>';
        }
        $path = tempnam(sys_get_temp_dir(), 'ba').'.docx';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$body.'</w:body></w:document>');
        $zip->close();

        return new UploadedFile($path, $name, null, null, true);
    }

    private function upload(array $paragraphs, string $baType = 'ba_sk')
    {
        return $this->actingAs($this->superAdmin())
            ->from("/projects/{$this->project->id}")
            ->post("/projects/{$this->project->id}/spks/{$this->spk->id}/ba-templates", [
                'ba_type' => $baType,
                'file' => $this->docx($paragraphs),
            ]);
    }

    private function customerWithSk(): CalonPelanggan
    {
        $customer = CalonPelanggan::create([
            'project_id' => $this->project->id,
            'reff_id_pelanggan' => '330101',
            'nama_pelanggan' => 'Budi',
            'alamat' => 'Jl. Uji',
            'no_telepon' => '081234567890',
            'status' => 'lanjut',
            'progress_status' => 'sk',
            'tanggal_registrasi' => now(),
        ]);
        SkData::create(['reff_id_pelanggan' => '330101', 'status' => 'draft', 'panjang_pipa_gl_medium_m' => 12]);

        return $customer;
    }

    public function test_opening_a_ba_without_template_warns(): void
    {
        $this->customerWithSk();

        $this->actingAs($this->superAdmin())
            ->getJson('/signatures/330101/ba_sk/preview')
            ->assertStatus(409)
            ->assertJson(['missing_template' => true, 'message' => 'Template BA SK untuk proyek Proyek A belum diupload. Minta Super Admin mengupload template Word di halaman detail proyek.']);
    }

    public function test_opening_a_ba_renders_the_first_spk_template_with_the_customers_data(): void
    {
        $this->customerWithSk();
        $this->upload([['Nama: {{calon_pelanggan.nama_pelanggan}}, pipa {{sk_data.panjang_pipa_gl_medium_m}} m, {{projects.nama_proyek}}'], ['Email: {{calon_pelanggan.email}} {{ttd.pelanggan}}']]);
        // A template on a later SPK is not used.
        $second = $this->project->spks()->create(['judul_spk' => 'SPK Kedua', 'nomor_spk' => '002/SPK', 'urutan' => 2]);
        $this->actingAs($this->superAdmin())->post("/projects/{$this->project->id}/spks/{$second->id}/ba-templates", [
            'ba_type' => 'ba_sk', 'file' => $this->docx([['SALAH']]),
        ]);

        $this->actingAs($this->superAdmin())
            ->get('/signatures/330101/ba_sk/preview?download=1')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="BA_SK_330101.pdf"')
            // the test customer has no email; an unsigned signature is not listed
            ->assertHeader('X-Document-Empty-Fields', rawurlencode(json_encode(['calon_pelanggan.email'])));

        $sent = Http::recorded()->last()[0]->body();
        $docx = tempnam(sys_get_temp_dir(), 'sent');
        preg_match('/PK\x03\x04.*\z/s', $sent, $zipBytes);
        file_put_contents($docx, $zipBytes[0]);
        $zip = new ZipArchive;
        $zip->open($docx);
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($docx);
        $this->assertStringContainsString('Nama: Budi, pipa 12', $xml);
        $this->assertStringContainsString('Proyek A', $xml);
        $this->assertStringContainsString('Email: - ', $xml); // no data prints "-"
        $this->assertStringNotContainsString('SALAH', $xml);
    }

    public function test_signature_placeholders_become_pictures(): void
    {
        $png = tempnam(sys_get_temp_dir(), 'sig').'.png';
        $image = imagecreatetruecolor(200, 100);
        imagepng($image, $png);
        $source = $this->docx([['Tanda tangan: {{ttd.', 'pelanggan}} selesai']])->getPathname();
        $target = tempnam(sys_get_temp_dir(), 'out').'.docx';

        DocxPlaceholderDocument::fill($source, $target, fn (string $p) => $p === 'ttd.pelanggan' ? new DocxImage($png) : '');

        $zip = new ZipArchive;
        $zip->open($target);
        $xml = $zip->getFromName('word/document.xml');
        $rels = $zip->getFromName('word/_rels/document.xml.rels');
        $types = $zip->getFromName('[Content_Types].xml');
        preg_match('/r:embed="([^"]+)"/', $xml, $embed);
        preg_match('/Id="'.preg_quote($embed[1] ?? '-', '/').'"[^>]*Target="([^"]+)"/', $rels, $target2);
        $media = $zip->getFromName('word/'.($target2[1] ?? ''));
        $zip->close();
        @unlink($png);
        @unlink($target);

        $this->assertStringContainsString('<w:t xml:space="preserve">Tanda tangan: </w:t>', $xml);
        $this->assertStringContainsString('<wp:extent cx="1440000" cy="720000"/>', $xml); // 200x100 px fitted in 4.5 x 2 cm: 4 x 2 cm
        $this->assertStringContainsString(' selesai</w:t>', $xml);
        $this->assertNotFalse($media);
        $this->assertStringContainsString('Extension="png"', $types);
    }

    public function test_template_for_uses_the_first_spk(): void
    {
        $customer = $this->customerWithSk();
        $this->assertNull(app(BaTemplateService::class)->templateFor($customer, 'ba_sk'));

        $this->upload([['{{calon_pelanggan.nama_pelanggan}}']]);

        $this->assertSame($this->spk->id, app(BaTemplateService::class)->templateFor($customer, 'ba_sk')->project_spk_id);
        $this->assertNull(app(BaTemplateService::class)->templateFor($customer, BaSignature::BA_GAS_IN));
    }

    public function test_upload_stores_the_docx_and_its_pdf(): void
    {
        $this->upload([['Nama: {{calon_', 'pelanggan.nama_pelanggan}}'], ['Hari {{ sk_data.tanggal_instalasi | hari }}']])
            ->assertRedirect("/projects/{$this->project->id}")
            ->assertSessionHas('success');

        $template = BaTemplate::sole();
        $this->assertSame(['calon_pelanggan.nama_pelanggan', 'sk_data.tanggal_instalasi|hari'], $template->placeholders);
        $this->assertFileExists(storage_path('app/'.$template->docx_path));
        $this->assertStringStartsWith('%PDF', file_get_contents(storage_path('app/'.$template->pdf_path)));
    }

    public function test_uploading_again_replaces_the_template_and_deletes_the_old_files(): void
    {
        $this->upload([['{{calon_pelanggan.nama_pelanggan}}']]);
        $old = BaTemplate::sole();
        $this->actingAs($this->superAdmin())->get("/projects/{$this->project->id}/ba-templates/{$old->id}/preview");
        $oldFiles = [$old->docx_path, $old->pdf_path, $old->previewPath()];
        foreach ($oldFiles as $file) {
            $this->assertFileExists(storage_path('app/'.$file));
        }

        $this->upload([['{{calon_pelanggan.alamat}}']]);

        $new = BaTemplate::sole();
        $this->assertNotSame($old->id, $new->id);
        $this->assertSame(['calon_pelanggan.alamat'], $new->placeholders);
        foreach ($oldFiles as $file) {
            $this->assertFileDoesNotExist(storage_path('app/'.$file));
        }
        $this->assertFileExists(storage_path('app/'.$new->docx_path));
    }

    public function test_a_failed_replacement_keeps_the_old_template(): void
    {
        $this->upload([['{{calon_pelanggan.nama_pelanggan}}']]);
        $old = BaTemplate::sole();
        $this->gotenbergFails = true;

        $this->upload([['{{calon_pelanggan.alamat}}']])->assertSessionHasErrors('file');

        $this->assertSame($old->id, BaTemplate::sole()->id);
        $this->assertFileExists(storage_path('app/'.$old->docx_path));
    }

    public function test_unknown_placeholders_are_rejected(): void
    {
        $this->upload([['{{calon_pelanggan.id_reff_pelanggan}} {{no_telepon}}']])
            ->assertSessionHasErrors(['file' => 'Penanda tidak dikenal: {{calon_pelanggan.id_reff_pelanggan}}, {{no_telepon}}. Gunakan {{tabel.kolom}} sesuai database.']);

        $this->assertSame(0, BaTemplate::count());
    }

    public function test_only_docx_files_are_accepted(): void
    {
        $this->actingAs($this->superAdmin())
            ->post("/projects/{$this->project->id}/spks/{$this->spk->id}/ba-templates", [
                'ba_type' => 'ba_sk',
                'file' => UploadedFile::fake()->create('BA_SK.pdf', 10, 'application/pdf'),
            ])
            ->assertSessionHasErrors('file');
    }

    public function test_a_failed_conversion_stores_nothing(): void
    {
        $this->gotenbergFails = true;

        $this->upload([['{{calon_pelanggan.nama_pelanggan}}']])->assertSessionHasErrors('file');

        $this->assertSame(0, BaTemplate::count());
    }

    public function test_spk_of_another_project_is_not_found(): void
    {
        $other = Project::create(['nama_proyek' => 'Proyek B', 'kode_proyek' => 'B-01']);

        $this->actingAs($this->superAdmin())
            ->post("/projects/{$other->id}/spks/{$this->spk->id}/ba-templates", ['ba_type' => 'ba_sk', 'file' => $this->docx([['x']])])
            ->assertNotFound();
    }

    public function test_other_roles_cannot_upload(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)
            ->post("/projects/{$this->project->id}/spks/{$this->spk->id}/ba-templates", ['ba_type' => 'ba_sk', 'file' => $this->docx([['x']])])
            ->assertRedirect();

        $this->assertSame(0, BaTemplate::count());
    }

    public function test_download_returns_the_uploaded_docx(): void
    {
        $this->upload([['{{calon_pelanggan.nama_pelanggan}}']]);
        $template = BaTemplate::sole();

        $this->actingAs($this->superAdmin())
            ->get("/projects/{$this->project->id}/ba-templates/{$template->id}/download")
            ->assertOk()
            ->assertDownload('BA_SK.docx');
    }

    public function test_preview_fills_sample_data_and_returns_a_pdf(): void
    {
        $this->upload([['{{calon_', 'pelanggan.nama_pelanggan}}']]);
        $template = BaTemplate::sole();

        $this->actingAs($this->superAdmin())
            ->get("/projects/{$this->project->id}/ba-templates/{$template->id}/preview")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->assertFileExists(storage_path('app/'.$template->previewPath()));
    }

    public function test_delete_removes_the_template_and_its_files_while_no_work_has_started(): void
    {
        $this->upload([['{{calon_pelanggan.nama_pelanggan}}']]);
        $files = BaTemplate::get()->flatMap(fn ($t) => [$t->docx_path, $t->pdf_path])->all();

        $this->actingAs($this->superAdmin())
            ->delete("/projects/{$this->project->id}/ba-templates/".BaTemplate::sole()->id)
            ->assertSessionHas('success');

        $this->assertSame(0, BaTemplate::count());
        foreach ($files as $file) {
            $this->assertFileDoesNotExist(storage_path('app/'.$file));
        }
    }

    public function test_delete_is_refused_once_work_of_the_module_has_started(): void
    {
        $this->upload([['{{calon_pelanggan.nama_pelanggan}}']]);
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
        SkData::create(['reff_id_pelanggan' => '330101', 'status' => 'draft']);

        $this->actingAs($this->superAdmin())
            ->delete("/projects/{$this->project->id}/ba-templates/".BaTemplate::sole()->id)
            ->assertSessionHas('error');

        $this->assertSame(1, BaTemplate::count());
    }

    public function test_detail_page_lists_the_active_template(): void
    {
        $this->upload([['{{calon_pelanggan.nama_pelanggan}}']]);

        $this->actingAs($this->superAdmin())
            ->get("/projects/{$this->project->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->component('projects/Show', false)
                ->where('spks.0.ba_templates.ba_sk.original_name', 'BA_SK.docx')
                ->where('baTemplateDeletable.ba_sk', true)
            );
    }

    public function test_placeholders_split_over_runs_are_filled(): void
    {
        $source = $this->docx([['Nama {{calon_', 'pelanggan.nama', '_pelanggan}} dan {{projects.area}}.']])->getRealPath();
        $target = tempnam(sys_get_temp_dir(), 'filled').'.docx';

        DocxPlaceholderDocument::fill($source, $target, fn (string $p) => strtoupper($p));

        $zip = new ZipArchive;
        $zip->open($target);
        $text = strip_tags($zip->getFromName('word/document.xml'));
        $zip->close();
        $this->assertSame('Nama CALON_PELANGGAN.NAMA_PELANGGAN dan PROJECTS.AREA.', trim($text));
    }

    public function test_date_formats_in_words(): void
    {
        $this->assertSame('Selasa', BaPlaceholders::format('2026-12-15', 'hari'));
        $this->assertSame('Lima Belas', BaPlaceholders::format('2026-12-15', 'tanggal'));
        $this->assertSame('Desember', BaPlaceholders::format('2026-12-15', 'bulan'));
        $this->assertSame('Dua Ribu Dua Puluh Enam', BaPlaceholders::format('2026-12-15', 'tahun'));
        $this->assertSame('15/12/2026', BaPlaceholders::format('2026-12-15'));
        $this->assertSame('Seratus Sebelas', BaPlaceholders::words(111));
    }
}
