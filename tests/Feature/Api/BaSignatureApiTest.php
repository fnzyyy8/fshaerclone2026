<?php

namespace Tests\Feature\Api;

use App\Models\BaSignature;
use App\Models\CalonPelanggan;
use App\Models\PhotoApproval;
use App\Models\Project;
use App\Models\SkData;
use App\Models\User;
use App\Support\Signature\SvgSignatureRasterizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** /api/v1/signatures: the app signs a customer's BA with an SVG pad, also later from the offline queue. */
class BaSignatureApiTest extends TestCase
{
    use RefreshDatabase;

    private const SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 300 150" width="300" height="150">'
        .'<path d="M 20 100 L 60 40 L 100 110 L 140 30" fill="none" stroke="#111827" stroke-width="3"/>'
        .'<path d="M 180 80 L 260 80" fill="none" stroke="#111827" stroke-width="3"/></svg>';

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();

        $project = Project::create(['nama_proyek' => 'Proyek A', 'kode_proyek' => 'A-01']);
        CalonPelanggan::create([
            'project_id' => $project->id,
            'reff_id_pelanggan' => '330101',
            'nama_pelanggan' => 'Budi',
            'alamat' => 'Jl. Uji',
            'no_telepon' => '081234567890',
            'status' => 'lanjut',
            'progress_status' => 'sk',
            'tanggal_registrasi' => now(),
        ]);
        SkData::create(['reff_id_pelanggan' => '330101', 'status' => 'draft', 'panjang_pipa_gl_medium_m' => 12]);
        // Dokumentasi SK taken (a draft counts): the BA can be signed.
        foreach (['pneumatic_start', 'pneumatic_finish', 'valve'] as $slot) {
            PhotoApproval::create([
                'reff_id_pelanggan' => '330101', 'module_name' => 'sk', 'photo_field_name' => $slot,
                'photo_url' => "https://example.test/{$slot}.jpg", 'photo_status' => 'draft',
            ]);
        }

        $this->officer = User::factory()->create(['is_active' => true]);
        $this->officer->assignRole('sk');
        $project->users()->attach($this->officer);
    }

    protected function tearDown(): void
    {
        @unlink(storage_path('app/signatures/330101/ba_sk_pelanggan.png'));
        @rmdir(storage_path('app/signatures/330101'));
        parent::tearDown();
    }

    private function svgDataUrl(string $svg = self::SVG): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    public function test_index_lists_the_statuses_the_user_may_sign(): void
    {
        Sanctum::actingAs($this->officer);

        $this->getJson('/api/v1/signatures/330101')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('signatures.ba_sk.signed', false)
            ->assertJsonPath('signatures.ba_sk.can_preview_and_sign', true);
    }

    public function test_store_turns_the_svg_into_a_png_and_keeps_the_offline_time(): void
    {
        Sanctum::actingAs($this->officer);
        $signedAt = now()->subHours(5)->startOfSecond();

        $this->postJson('/api/v1/signatures/330101/ba_sk', [
            'signature' => $this->svgDataUrl(),
            'signer_name' => 'Ibu Budi',
            'signer_role' => 'pelanggan',
            'signed_at' => $signedAt->toIso8601String(),
        ])->assertOk()->assertJsonPath('success', true);

        $signature = BaSignature::where('reff_id_pelanggan', '330101')->where('ba_type', 'ba_sk')->firstOrFail();
        $this->assertSame('Ibu Budi', $signature->signer_name);
        $this->assertSame($this->officer->id, (int) $signature->signed_by_user_id);
        $this->assertTrue($signature->signed_at->equalTo($signedAt));
        $this->assertStringStartsWith("\x89PNG", file_get_contents($signature->getAbsolutePath()));
    }

    public function test_store_ignores_a_signed_at_in_the_future(): void
    {
        Sanctum::actingAs($this->officer);

        $this->postJson('/api/v1/signatures/330101/ba_sk', [
            'signature' => $this->svgDataUrl(),
            'signed_at' => now()->addDays(2)->toIso8601String(),
        ])->assertOk();

        $signature = BaSignature::where('reff_id_pelanggan', '330101')->firstOrFail();
        $this->assertTrue($signature->signed_at->lessThanOrEqualTo(now()));
    }

    public function test_store_rejects_an_empty_svg_pad(): void
    {
        Sanctum::actingAs($this->officer);

        $this->postJson('/api/v1/signatures/330101/ba_sk', [
            'signature' => $this->svgDataUrl('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 300 150"></svg>'),
        ])->assertStatus(422)->assertJsonPath('success', false);

        $this->assertDatabaseCount('ba_signatures', 0);
    }

    public function test_store_refuses_a_ba_that_is_not_ready(): void
    {
        SkData::where('reff_id_pelanggan', '330101')->update(['panjang_pipa_gl_medium_m' => 0]);
        Sanctum::actingAs($this->officer);

        $this->postJson('/api/v1/signatures/330101/ba_sk', ['signature' => $this->svgDataUrl()])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_rasterizer_ignores_everything_but_the_strokes(): void
    {
        $png = SvgSignatureRasterizer::toPng(
            '<svg viewBox="0 0 300 150"><script>alert(1)</script><image href="http://x/y.png"/>'
            .'<path d="M 10 10 L 290 140" stroke-width="4"/></svg>'
        );

        $image = imagecreatefromstring($png);
        $this->assertSame(600, imagesx($image));
        $this->assertSame(300, imagesy($image));
    }

    public function test_rasterizer_rejects_an_svg_without_a_view_box(): void
    {
        $this->expectException(ValidationException::class);

        SvgSignatureRasterizer::toPng('<svg><path d="M 10 10 L 20 20"/></svg>');
    }

    public function test_store_records_signed_on_preview(): void
    {
        Sanctum::actingAs($this->officer);

        $this->postJson('/api/v1/signatures/330101/ba_sk', [
            'signature' => $this->svgDataUrl(),
            'signer_name' => 'Budi',
            'signer_role' => 'pelanggan',
            'signed_on_preview' => '1',
        ])->assertOk();

        $this->assertTrue(BaSignature::sole()->signed_on_preview);
        $this->getJson('/api/v1/signatures/330101')->assertJsonPath('signatures.ba_sk.signed_on_preview', true);
    }

    public function test_signed_on_preview_defaults_false(): void
    {
        Sanctum::actingAs($this->officer);

        $this->postJson('/api/v1/signatures/330101/ba_sk', [
            'signature' => $this->svgDataUrl(),
            'signer_role' => 'pelanggan',
        ])->assertOk();

        $this->assertFalse(BaSignature::sole()->signed_on_preview);
        $this->getJson('/api/v1/signatures/330101')->assertJsonPath('signatures.ba_sk.signed_on_preview', false);
    }

    public function test_a_scanned_isometric_is_not_listed_for_signing(): void
    {
        $this->officer->syncRoles(['super_admin']);
        Sanctum::actingAs($this->officer);
        $this->getJson('/api/v1/signatures/330101')->assertJsonPath('signatures.iso_sk.ba_type', 'iso_sk');

        PhotoApproval::create([
            'reff_id_pelanggan' => '330101',
            'module_name' => 'sk',
            'photo_field_name' => 'isometrik_scan',
            'photo_url' => 'https://example.test/iso.pdf',
            'photo_status' => 'tracer_pending',
        ]);

        $this->getJson('/api/v1/signatures/330101')
            ->assertJsonMissingPath('signatures.iso_sk')
            ->assertJsonPath('signatures.ba_sk.ba_type', 'ba_sk');
    }

    public function test_a_rejected_isometric_scan_still_needs_the_signature(): void
    {
        $this->officer->syncRoles(['super_admin']);
        Sanctum::actingAs($this->officer);
        PhotoApproval::create([
            'reff_id_pelanggan' => '330101',
            'module_name' => 'sk',
            'photo_field_name' => 'isometrik_scan',
            'photo_url' => 'https://example.test/iso.pdf',
            'photo_status' => 'tracer_rejected',
        ]);

        $this->getJson('/api/v1/signatures/330101')->assertJsonPath('signatures.iso_sk.ba_type', 'iso_sk');
    }

    public function test_a_ba_cannot_be_signed_before_its_photos_are_taken(): void
    {
        PhotoApproval::where('photo_field_name', 'valve')->delete();
        Sanctum::actingAs($this->officer);

        $this->getJson('/api/v1/signatures/330101')
            ->assertJsonPath('signatures.ba_sk.can_preview_and_sign', false)
            ->assertJsonPath('signatures.ba_sk.blocked_reason', 'Foto Valve SK belum diambil. Lengkapi Dokumentasi SK terlebih dahulu.');
        $this->postJson('/api/v1/signatures/330101/ba_sk', [
            'signature' => $this->svgDataUrl(),
            'signer_role' => 'pelanggan',
        ])->assertStatus(422);
    }

    public function test_a_rejected_photo_does_not_count(): void
    {
        PhotoApproval::where('photo_field_name', 'valve')->update(['photo_status' => 'cgp_rejected']);
        Sanctum::actingAs($this->officer);

        $this->getJson('/api/v1/signatures/330101')->assertJsonPath('signatures.ba_sk.can_preview_and_sign', false);
    }
}
