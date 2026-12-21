<?php

namespace Tests\Feature;

use App\Models\BaArchive;
use App\Models\BaSignature;
use App\Models\BaTemplate;
use App\Models\CalonPelanggan;
use App\Models\PhotoApproval;
use App\Models\Project;
use App\Models\ProjectSpk;
use App\Models\SkConversionValue;
use App\Models\SkData;
use App\Models\SrData;
use App\Models\User;
use App\Services\BaSignatureService;
use App\Services\BaTemplateService;
use App\Services\CustomerDocumentService;
use App\Support\BaTemplates\BaPlaceholders;
use App\Support\BaTemplates\DocxImage;
use App\Support\BaTemplates\DocxPlaceholderDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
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
        // Dokumentasi SK taken: a BA is signed only after its photos.
        foreach (['pneumatic_start', 'pneumatic_finish', 'valve'] as $slot) {
            PhotoApproval::create([
                'reff_id_pelanggan' => '330101', 'module_name' => 'sk', 'photo_field_name' => $slot,
                'photo_url' => "https://example.test/{$slot}.jpg", 'photo_status' => 'draft',
            ]);
        }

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
            ->assertHeader('Content-Disposition', 'attachment; filename="BA_SK_Budi_330101.pdf"')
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

    public function test_tugas_anda_shows_the_template_ba_not_the_old_one(): void
    {
        $this->customerWithSk();
        $officer = User::factory()->create();
        $officer->assignRole('sk');
        $this->project->users()->attach($officer);
        BaSignature::create([
            'reff_id_pelanggan' => '330101', 'ba_type' => 'ba_sk', 'signer_role' => BaSignature::ROLE_PELANGGAN,
            'signature_path' => 'signatures/330101/ba_sk.png', 'signed_at' => now(), 'signed_by_user_id' => $officer->id,
        ]);
        // getSignature() ignores a signature whose file is gone.
        @mkdir(storage_path('app/signatures/330101'), 0755, true);
        file_put_contents(storage_path('app/signatures/330101/ba_sk.png'), 'png');

        $this->actingAs($officer)->getJson('/tugas-anda/preview/330101/ba_sk')
            ->assertStatus(409)->assertJson(['missing_template' => true]);

        $this->upload([['Tugas {{calon_pelanggan.nama_pelanggan}}']]);
        $this->actingAs($officer)->get('/tugas-anda/preview/330101/ba_sk')
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('Tugas Budi', strip_tags($this->sentDocumentXml()));
        @unlink(storage_path('app/signatures/330101/ba_sk.png'));
        @rmdir(storage_path('app/signatures/330101'));
    }

    public function test_customer_document_routes_and_bulk_download_use_the_template(): void
    {
        $this->customerWithSk();
        $admin = $this->superAdmin();

        $this->actingAs($admin)->getJson('/customers/330101/ba-sk/preview')->assertStatus(409);
        $this->actingAs($admin)->postJson('/customers/documents/bulk-download', ['ids' => ['330101'], 'doc_types' => ['ba_sk']])
            ->assertStatus(422);

        $this->upload([['Daftar {{calon_pelanggan.nama_pelanggan}}']]);
        $this->actingAs($admin)->get('/customers/330101/ba-sk')
            ->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="BA_SK_Budi_330101.pdf"');

        // Bulk download only once the SK is approved by Tracer then CGP.
        $this->actingAs($admin)->postJson('/customers/documents/bulk-download', ['ids' => ['330101'], 'doc_types' => ['ba_sk']])
            ->assertStatus(422);
        SkData::where('reff_id_pelanggan', '330101')->first()->forceFill(['tracer_approved_at' => now(), 'cgp_approved_at' => now()])->saveQuietly();

        $zip = $this->actingAs($admin)->post('/customers/documents/bulk-download', ['ids' => ['330101'], 'doc_types' => ['ba_sk']]);
        $zip->assertOk();
        $archive = new ZipArchive;
        $archive->open($zip->baseResponse->getFile()->getPathname());
        $this->assertSame('%PDF-1.4 fake', $archive->getFromName('ba_sk/BA_SK_Budi_330101.pdf'));
        $archive->close();
    }

    /** Customer and officer signatures of the test customer's BA SK, with their files. */
    private function signBaSkFully(): void
    {
        @mkdir(storage_path('app/signatures/330101'), 0755, true);
        foreach ([BaSignature::ROLE_PELANGGAN, BaSignature::ROLE_PETUGAS] as $role) {
            $path = "signatures/330101/ba_sk_{$role}.png";
            file_put_contents(storage_path('app/'.$path), 'png');
            BaSignature::create(['reff_id_pelanggan' => '330101', 'ba_type' => 'ba_sk', 'signer_role' => $role, 'signature_path' => $path, 'signed_at' => now()]);
        }
    }

    public function test_a_fully_signed_ba_is_frozen_and_no_longer_follows_the_template(): void
    {
        $this->customerWithSk();
        $this->upload([['Versi satu']]);
        $this->signBaSkFully();

        app(CustomerDocumentService::class)->freezeIfSigned('330101', 'ba_sk');
        $archive = BaArchive::where('reff_id_pelanggan', '330101')->where('ba_type', 'ba_sk')->firstOrFail();
        $this->assertTrue(Storage::disk('local')->exists($archive->path));
        $this->assertStringContainsString('Versi satu', strip_tags($this->sentDocumentXml()));

        // A new template is not rendered: the frozen copy is served.
        $this->upload([['Versi dua']]);
        $rendered = count(Http::recorded());
        $this->actingAs($this->superAdmin())->get('/signatures/330101/ba_sk/preview')
            ->assertOk()
            ->assertHeader('X-Document-Frozen-At');
        $this->assertCount($rendered, Http::recorded());

        // Cancelling a signature unfreezes it.
        app(BaSignatureService::class)->deleteSignature('330101', 'ba_sk', BaSignature::ROLE_PETUGAS);
        $this->assertDatabaseMissing('ba_archives', ['reff_id_pelanggan' => '330101']);
        $this->assertFalse(Storage::disk('local')->exists($archive->path));
        $this->actingAs($this->superAdmin())->get('/signatures/330101/ba_sk/preview')
            ->assertOk()
            ->assertHeaderMissing('X-Document-Frozen-At');
        $this->assertStringContainsString('Versi dua', strip_tags($this->sentDocumentXml()));

        app(BaSignatureService::class)->deleteAllForCustomer('330101');
        @rmdir(storage_path('app/signatures/330101'));
    }

    public function test_a_ba_waiting_for_the_officer_is_not_frozen(): void
    {
        $this->customerWithSk();
        $this->upload([['Isi']]);
        @mkdir(storage_path('app/signatures/330101'), 0755, true);
        file_put_contents(storage_path('app/signatures/330101/ba_sk_pelanggan.png'), 'png');
        BaSignature::create(['reff_id_pelanggan' => '330101', 'ba_type' => 'ba_sk', 'signer_role' => BaSignature::ROLE_PELANGGAN, 'signature_path' => 'signatures/330101/ba_sk_pelanggan.png', 'signed_at' => now()]);

        $this->actingAs($this->superAdmin())->get('/signatures/330101/ba_sk/preview')->assertOk()->assertHeaderMissing('X-Document-Frozen-At');
        $this->assertDatabaseCount('ba_archives', 0);

        app(BaSignatureService::class)->deleteAllForCustomer('330101');
        @rmdir(storage_path('app/signatures/330101'));
    }

    public function test_sr_and_mgrt_take_the_sr_record_and_its_officer(): void
    {
        $customer = $this->customerWithSk();
        $officer = User::factory()->create(['full_name' => 'Petugas SR']);
        SrData::create([
            'reff_id_pelanggan' => '330101', 'status' => 'draft', 'tanggal_pemasangan' => '2026-12-11',
            'no_seri_mgrt' => 'MG-001', 'nama_operator' => 'Slamet', 'created_by' => $officer->id,
        ]);
        $this->project->update(['area' => 'Pekanbaru']);
        $this->upload([['{{sr_data.no_seri_mgrt}} {{sr_data.nama_operator}} {{sr_data.tanggal_pemasangan|hari}} {{users.full_name}} {{projects.area}} {{projects.nomor_spk}}']], 'ba_mgrt');
        Http::fake(['*/forms/libreoffice/convert' => Http::response('%PDF-1.4 fake', 200)]);

        app(BaTemplateService::class)->render(BaTemplate::sole(), $customer->refresh());

        $this->assertStringContainsString('MG-001 Slamet Jumat Petugas SR Pekanbaru 001/SPK', $this->sentDocumentXml());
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
        $oldFiles = [$old->docx_path, $old->pdf_path];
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
            ->assertSessionHasErrors(['file' => 'Penanda tidak dikenal: {{calon_pelanggan.id_reff_pelanggan}}, {{no_telepon}}. Gunakan {{tabel.kolom}} sesuai database, atau {{konversi.kode}} sesuai daftar Alat Konversi proyek.']);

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
        $unassignedAdmin = User::factory()->create();
        $unassignedAdmin->assignRole('admin');

        $this->actingAs($unassignedAdmin)
            ->post("/projects/{$this->project->id}/spks/{$this->spk->id}/ba-templates", ['ba_type' => 'ba_sk', 'file' => $this->docx([['x']])])
            ->assertForbidden();

        $tracer = User::factory()->create();
        $tracer->assignRole('tracer');

        $this->actingAs($tracer)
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

    /**
     * The .docx Gotenberg received in the last request, as the text of word/document.xml. The
     * base PDF of the offline preview (white markers, built after the upload response) is skipped.
     */
    private function sentDocumentXml(): string
    {
        foreach (Http::recorded()->reverse() as [$request]) {
            preg_match('/PK\x03\x04.*\z/s', $request->body(), $zipBytes);
            $docx = tempnam(sys_get_temp_dir(), 'sent');
            file_put_contents($docx, $zipBytes[0]);
            $zip = new ZipArchive;
            $zip->open($docx);
            $xml = $zip->getFromName('word/document.xml');
            $zip->close();
            @unlink($docx);
            if (! preg_match(DocxPlaceholderDocument::MARKER_PATTERN, $xml)) {
                return $xml;
            }
        }

        return '';
    }

    public function test_preview_fills_sample_customer_data_and_the_projects_own_data(): void
    {
        $this->project->update(['area' => 'Pekanbaru', 'nomor_spk' => 'LAMA/SPK']);
        $this->upload([['{{calon_', 'pelanggan.nama_pelanggan}} {{projects.area}} {{projects.nomor_spk}} {{projects.tanggal_mulai}}']]);
        $template = BaTemplate::sole();

        $this->actingAs($this->superAdmin())
            ->get("/projects/{$this->project->id}/ba-templates/{$template->id}/preview")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        // Sample customer, real area, the first SPK's number (not the project's), "-" when empty.
        $this->assertStringContainsString('Budi Santoso Pekanbaru 001/SPK -', strip_tags($this->sentDocumentXml()));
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

    public function test_konversi_placeholders_must_name_an_item_of_the_project(): void
    {
        $this->upload([['Water heater: {{konversi.water_heater}}']])
            ->assertSessionHasErrors(['file' => 'Penanda tidak dikenal: {{konversi.water_heater}}. Gunakan {{tabel.kolom}} sesuai database, atau {{konversi.kode}} sesuai daftar Alat Konversi proyek.']);

        $this->project->conversionItems()->create(['kode' => 'water_heater', 'nama' => 'Water Heater']);
        $this->upload([['Water heater: {{konversi.water_heater}}']])->assertSessionHasNoErrors();
        $this->assertSame(['konversi.water_heater'], BaTemplate::sole()->placeholders);
    }

    public function test_konversi_placeholders_print_the_sk_count_and_a_dash_when_not_filled(): void
    {
        $customer = $this->customerWithSk();
        $kompor = $this->project->conversionItems()->create(['kode' => 'kompor', 'nama' => 'Kompor']);
        $this->project->conversionItems()->create(['kode' => 'water_heater', 'nama' => 'Water Heater']);
        SkConversionValue::create(['sk_data_id' => SkData::sole()->id, 'project_conversion_item_id' => $kompor->id, 'jumlah' => 2]);
        $this->upload([['Kompor {{konversi.kompor}} heater {{konversi.water_heater}} akhir']]);

        $this->actingAs($this->superAdmin())
            ->get('/signatures/330101/ba_sk/preview?download=1')
            ->assertOk()
            // a conversion appliance not filled is no missing data
            ->assertHeader('X-Document-Empty-Fields', rawurlencode(json_encode([])));
        $this->assertStringContainsString('Kompor 2 heater - akhir', strip_tags($this->sentDocumentXml()));

        $this->assertSame(
            ['konversi.kompor' => '2', 'konversi.water_heater' => '-'],
            app(BaTemplateService::class)->rawValues(BaTemplate::sole(), $customer->fresh()),
        );
    }
}
