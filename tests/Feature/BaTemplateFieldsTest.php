<?php

namespace Tests\Feature;

use App\Models\BaTemplate;
use App\Models\Project;
use App\Models\ProjectSpk;
use App\Models\User;
use App\Services\BaTemplateService;
use App\Support\BaTemplates\DocxPlaceholderDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Base PDF + placeholder positions of a BA template, for the offline preview on the phone.
 * tests/Fixtures/ba/markers.pdf is what Gotenberg made of the markers copy of template.docx.
 */
class BaTemplateFieldsTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private ProjectSpk $spk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::create(['nama_proyek' => 'Proyek A', 'kode_proyek' => 'A-01']);
        $this->spk = $this->project->spks()->create(['judul_spk' => 'SPK Pertama', 'nomor_spk' => '001/SPK', 'urutan' => 1]);
    }

    protected function tearDown(): void
    {
        BaTemplate::all()->each->delete();
        parent::tearDown();
    }

    /**
     * First call: the template PDF; second call: the markers PDF (or a failure); a third call
     * (the command building again) gets the markers PDF.
     */
    private function fakeGotenberg(bool $markersFail = false): void
    {
        $markers = file_get_contents(base_path('tests/Fixtures/ba/markers.pdf'));
        Http::fake(['*/forms/libreoffice/convert' => Http::sequence()
            ->push('%PDF-1.4 fake', 200)
            ->push($markersFail ? 'error' : $markers, $markersFail ? 500 : 200)
            ->push($markers, 200)]);
    }

    private function upload(): void
    {
        $user = User::factory()->create();
        $user->assignRole('super_admin');
        $copy = tempnam(sys_get_temp_dir(), 'ba').'.docx';
        copy(base_path('tests/Fixtures/ba/template.docx'), $copy);

        $this->actingAs($user)
            ->post("/projects/{$this->project->id}/spks/{$this->spk->id}/ba-templates", [
                'ba_type' => 'ba_sk',
                'file' => new UploadedFile($copy, 'BA_SK.docx', null, null, true),
            ])
            ->assertSessionHasNoErrors();
    }

    /** @return array<int, array<string, mixed>> */
    private function fieldsOf(string $placeholder): array
    {
        return array_values(array_filter(BaTemplate::sole()->fields, fn ($f) => $f['placeholder'] === $placeholder));
    }

    public function test_upload_records_every_placeholder_position(): void
    {
        $this->fakeGotenberg();
        $this->upload();

        $template = BaTemplate::sole();
        $this->assertCount(4, $template->fields);
        $names = $this->fieldsOf('calon_pelanggan.nama_pelanggan');
        $this->assertCount(2, $names);
        $this->assertNotEquals($names[0]['y'], $names[1]['y']);
        $this->assertSame(0, $names[0]['page']);
        $this->assertEquals(11, $names[0]['font_size']);
        $this->assertStringStartsWith('%PDF', file_get_contents(storage_path('app/'.$template->base_pdf_path)));
    }

    public function test_width_stops_at_next_text_on_the_same_line(): void
    {
        $this->fakeGotenberg();
        $this->upload();

        [$day] = $this->fieldsOf('sk_data.tanggal_instalasi|hari');
        [$name] = $this->fieldsOf('calon_pelanggan.nama_pelanggan');
        // " telah dipasang ..." follows the day on its line; the name runs to the margin.
        $this->assertLessThan(60, $day['width']);
        $this->assertGreaterThan(300, $name['width']);
        [$address] = $this->fieldsOf('calon_pelanggan.alamat');
        $this->assertLessThan(160, $address['width']); // stops before the next table cell
    }

    public function test_upload_succeeds_when_fields_cannot_be_built(): void
    {
        $this->fakeGotenberg(markersFail: true);
        $this->upload();

        $template = BaTemplate::sole();
        $this->assertNull($template->fields);
        $this->assertNull($template->base_pdf_path);
    }

    public function test_command_builds_missing_fields(): void
    {
        $this->fakeGotenberg(markersFail: true);
        $this->upload();
        $this->assertNull(BaTemplate::sole()->fields);

        $this->artisan('ba-templates:build-fields', ['--missing' => true])
            ->expectsOutputToContain('Selesai: 1 berhasil, 0 gagal.')
            ->assertSuccessful();

        $this->assertCount(4, BaTemplate::sole()->fields);
    }

    public function test_markers_keep_the_text_that_follows_in_the_same_run(): void
    {
        $docx = tempnam(sys_get_temp_dir(), 'ba').'.docx';
        $zip = new \ZipArchive;
        $zip->open($docx, \ZipArchive::CREATE);
        $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            .'<w:p><w:r><w:t>Nama {{calon_pelanggan.nama_pelanggan}}</w:t><w:tab/><w:t>RT</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();
        $target = tempnam(sys_get_temp_dir(), 'ba').'.docx';

        DocxPlaceholderDocument::fillMarkers($docx, $target);

        $zip->open($target);
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        // Reading order stays: "Nama ", the marker, then the tab and "RT".
        $this->assertMatchesRegularExpression('/Nama .*QZ0001QZ.*<w:tab\/>.*RT/s', $xml);
    }

    public function test_the_version_changes_when_the_fields_are_built_again(): void
    {
        $this->fakeGotenberg();
        $this->upload();
        $user = User::factory()->create();
        $user->assignRole('super_admin');
        $before = $this->actingAs($user)->getJson('/api/v1/ba-templates')->json('data.0.version');

        $this->travel(1)->minutes();
        app(BaTemplateService::class)->buildFields(BaTemplate::sole());

        $this->assertNotNull($before);
        $this->assertNotSame($before, $this->actingAs($user)->getJson('/api/v1/ba-templates')->json('data.0.version'));
    }
}
