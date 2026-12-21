<?php

namespace Tests\Feature\Modules;

use App\Models\BaSignature;
use App\Models\CalonPelanggan;
use App\Models\PhotoApproval;
use App\Models\Project;
use App\Models\SkData;
use App\Models\SrData;
use App\Models\User;
use App\Services\BaSignatureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Source of the SK / SR isometric (HasIsometricSource): aplikasi (editor), gambar or scan
 * (upload in the isometrik_scan slot). Only the chosen source is required, and uploads
 * need no digital signature.
 */
class IsometricSourceTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::create(['nama_proyek' => 'Proyek Iso', 'kode_proyek' => 'ISO-001']);
    }

    private function customer(string $reff): void
    {
        CalonPelanggan::create([
            'project_id' => $this->project->id,
            'reff_id_pelanggan' => $reff,
            'nama_pelanggan' => "Pelanggan {$reff}",
            'alamat' => 'Jl. Uji No. 1',
            'no_telepon' => '081200000000',
            'kelurahan' => 'Uji',
            'kecamatan' => 'Uji',
            'status' => 'lanjut',
            'progress_status' => 'sk',
            'tanggal_registrasi' => now(),
        ]);
    }

    private function sk(string $reff, ?string $source): SkData
    {
        $this->customer($reff);

        return SkData::create([
            'reff_id_pelanggan' => $reff,
            'tanggal_instalasi' => '2026-12-01',
            'status' => 'draft',
            'isometric_source' => $source,
        ]);
    }

    private function scan(string $reff, string $module = 'sk'): void
    {
        PhotoApproval::create([
            'reff_id_pelanggan' => $reff,
            'module_name' => $module,
            'photo_field_name' => 'isometrik_scan',
            'photo_url' => "https://example.test/{$reff}/isometrik_scan.jpg",
            'photo_status' => 'tracer_pending',
            'uploaded_at' => now(),
        ]);
    }

    private function admin(): User
    {
        $user = User::factory()->create(['username' => 'iso_admin', 'is_active' => true]);
        $user->assignRole('admin');
        $user->projects()->attach($this->project->id);

        return $user;
    }

    /** @return array<string, int|string> */
    private function skMaterials(): array
    {
        return [
            'panjang_pipa_gl_medium_m' => 5,
            'qty_elbow_1_2_galvanis' => 1,
            'qty_sockdraft_galvanis_1_2' => 1,
            'qty_ball_valve_1_2' => 1,
            'qty_nipel_selang_1_2' => 1,
            'qty_elbow_reduce_3_4_1_2' => 1,
            'qty_long_elbow_3_4_male_female' => 1,
            'qty_klem_pipa_1_2' => 1,
            'qty_double_nipple_1_2' => 1,
            'qty_seal_tape' => 1,
            'tekanan_uji' => 2.5,
            'holding_time' => 15,
        ];
    }

    public function test_store_and_update_save_the_source_and_refuse_unknown_values(): void
    {
        $this->customer('950001');
        $admin = $this->admin();
        $base = ['reff_id_pelanggan' => '950001', 'tanggal_instalasi' => now()->toDateString(), ...$this->skMaterials()];

        $this->actingAs($admin)->postJson(route('sk.store'), [...$base, 'isometric_source' => 'pdf'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('isometric_source', 'errors');

        $id = $this->actingAs($admin)->postJson(route('sk.store'), [...$base, 'isometric_source' => 'gambar'])
            ->assertCreated()
            ->json('data.id');
        $this->assertSame('gambar', SkData::find($id)->isometric_source);

        $this->actingAs($admin)->putJson(route('sk.update', $id), [...$base, 'isometric_source' => 'aplikasi'])->assertOk();
        $this->assertSame('aplikasi', SkData::find($id)->isometric_source);

        // Not sent (mobile app): the saved source stays.
        $this->actingAs($admin)->putJson(route('sk.update', $id), $base)->assertOk();
        $this->assertSame('aplikasi', SkData::find($id)->isometric_source);
    }

    public function test_only_the_chosen_source_is_required(): void
    {
        $this->assertNotContains('isometrik_scan', $this->sk('950011', 'aplikasi')->getRequiredPhotos());
        $this->assertNotContains('isometrik_scan', $this->sk('950012', 'aplikasi')->getMissingRequiredSlots());
        $this->assertContains('isometrik_scan', $this->sk('950013', 'gambar')->getRequiredPhotos());
        $this->assertContains('isometrik_scan', $this->sk('950014', 'scan')->getMissingRequiredSlots());
        // Before the choice existed (and the mobile app): the scan stays required.
        $this->assertContains('isometrik_scan', $this->sk('950015', null)->getRequiredPhotos());

        $sr = new SrData(['isometric_source' => 'aplikasi']);
        $this->assertNotContains('isometrik_scan', $sr->getRequiredPhotos());
    }

    public function test_the_digital_signature_follows_the_source(): void
    {
        $service = app(BaSignatureService::class);
        $types = [BaSignature::BA_SK, BaSignature::ISO_SK];

        // aplikasi: signed digitally, even with a scan uploaded.
        $this->sk('950021', 'aplikasi');
        $this->scan('950021');
        $this->assertSame($types, $service->withoutScannedIsometrics('950021', $types));

        // gambar / scan: no digital signature, even before the upload.
        $this->sk('950022', 'gambar');
        $this->assertSame([BaSignature::BA_SK], $service->withoutScannedIsometrics('950022', $types));
        $this->sk('950023', 'scan');
        $this->assertSame([BaSignature::BA_SK], $service->withoutScannedIsometrics('950023', $types));

        // No choice: as before, the scan replaces the signature once uploaded.
        $this->sk('950024', null);
        $this->assertSame($types, $service->withoutScannedIsometrics('950024', $types));
        $this->scan('950024');
        $this->assertSame([BaSignature::BA_SK], $service->withoutScannedIsometrics('950024', $types));
    }

    public function test_an_uploaded_source_is_never_ready_for_the_isometric_signature(): void
    {
        $sk = $this->sk('950031', 'gambar');
        $sk->update($this->skMaterials());
        foreach (['pneumatic_start', 'pneumatic_finish', 'valve'] as $slot) {
            PhotoApproval::create(['reff_id_pelanggan' => '950031', 'module_name' => 'sk', 'photo_field_name' => $slot, 'photo_url' => "https://example.test/{$slot}.jpg", 'photo_status' => 'tracer_pending', 'uploaded_at' => now()]);
        }

        $readiness = app(BaSignatureService::class)->checkReadiness('950031', BaSignature::ISO_SK);

        $this->assertFalse($readiness['ready']);
        $this->assertStringContainsString('tidak perlu tanda tangan digital', (string) $readiness['reason']);
    }

    public function test_gambar_takes_images_only_in_the_isometric_slot(): void
    {
        $sk = $this->sk('950041', 'gambar');
        $pdf = UploadedFile::fake()->create('iso.pdf', 10, 'application/pdf');

        $this->actingAs($this->admin())
            ->postJson("/sk/{$sk->id}/photos/draft", ['file' => $pdf, 'slot_type' => 'isometrik_scan'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file', 'errors');

        $this->assertSame('jpg,jpeg,png,webp', $sk->uploadMimes('valve'));
        $this->assertSame('jpg,jpeg,png,webp', $sk->uploadMimes('isometrik_scan'));
        $this->assertSame('pdf', $this->sk('950042', 'scan')->uploadMimes('isometrik_scan'));
        $this->assertSame('pdf', $this->sk('950043', null)->uploadMimes('isometrik_scan'));
    }

    public function test_the_app_reads_and_saves_the_source(): void
    {
        $sk = $this->sk('950061', 'gambar');
        Sanctum::actingAs($this->admin());

        $this->getJson("/api/v1/sk/{$sk->id}/detail")
            ->assertOk()
            ->assertJsonPath('data.isometric_source', 'gambar');

        $this->putJson("/api/v1/sk/{$sk->id}", ['tanggal_instalasi' => now()->toDateString(), ...$this->skMaterials(), 'isometric_source' => 'aplikasi'])
            ->assertOk();
        $this->assertSame('aplikasi', $sk->fresh()->isometric_source);
    }

    public function test_the_pages_show_the_choice_and_the_detail_shows_the_source(): void
    {
        $admin = $this->admin();
        $this->customer('950051');

        $this->actingAs($admin)->withSession(['signature_setup_skipped' => true])->get('/sk/create?reff_id=950051')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('modules/RecordCreate', false)
                ->has('isometric_sources', 3)
                ->where('isometric_sources.0.value', 'aplikasi'));

        $sk = $this->sk('950052', 'scan');

        $this->actingAs($admin)->withSession(['signature_setup_skipped' => true])->get("/sk/{$sk->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('record.values.isometric_source', 'scan')
                ->has('isometric_sources', 3));

        $this->actingAs($admin)->withSession(['signature_setup_skipped' => true])->get("/sk/{$sk->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('record.info.extra', fn ($extra) => collect($extra)->contains(
                    fn ($item) => $item['label'] === 'Sumber Isometrik' && $item['value'] === SkData::ISO_SOURCES['scan'],
                ))
                // The upload replaces the generated isometric PDF.
                ->where('record.documents', fn ($docs) => collect($docs)->doesntContain('ba_type', BaSignature::ISO_SK)));
    }
}
