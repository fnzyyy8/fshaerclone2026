<?php

namespace Tests\Feature;

use App\Models\BaReview;
use App\Models\BaSignature;
use App\Models\CalonPelanggan;
use App\Models\Project;
use App\Models\User;
use App\Services\BaReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * The tracer approves or rejects a Berita Acara only once the customer and the field officer have signed it
 * (Gas In included); a batch module approval leaves an unsigned BA waiting.
 */
class BaTracerSignatureGateTest extends TestCase
{
    use RefreshDatabase;

    private const REFF = '980001';

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::create(['nama_proyek' => 'Proyek Uji', 'kode_proyek' => 'BAG-001']);
        CalonPelanggan::create([
            'project_id' => $this->project->id,
            'reff_id_pelanggan' => self::REFF,
            'nama_pelanggan' => 'Pelanggan Uji',
            'alamat' => 'Jl. Uji No. 1',
            'no_telepon' => '081200000000',
            'status' => 'lanjut',
            'progress_status' => 'sk',
            'tanggal_registrasi' => now(),
            'validated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app/signatures/'.self::REFF));

        parent::tearDown();
    }

    private function tracer(): User
    {
        $user = User::factory()->create(['username' => 'tracer_gate', 'is_active' => true]);
        $user->assignRole('tracer');
        $user->projects()->attach($this->project->id);

        return $user;
    }

    private function sign(string $baType, string $role): void
    {
        $path = 'signatures/'.self::REFF."/{$baType}_{$role}.png";
        File::ensureDirectoryExists(dirname(storage_path("app/{$path}")));
        file_put_contents(storage_path("app/{$path}"), 'png');

        BaSignature::create([
            'reff_id_pelanggan' => self::REFF,
            'ba_type' => $baType,
            'signer_role' => $role,
            'signature_path' => $path,
            'signed_at' => now(),
        ]);
    }

    private function review(string $baType, string $module): BaReview
    {
        return BaReview::create([
            'reff_id_pelanggan' => self::REFF,
            'module_name' => $module,
            'ba_type' => $baType,
            'review_status' => BaReview::STATUS_TRACER_PENDING,
        ]);
    }

    private function approve(User $tracer, BaReview $review)
    {
        return $this->actingAs($tracer)->postJson(route('approvals.tracer.approve-ba'), ['ba_review_id' => $review->id, 'action' => 'approve']);
    }

    public function test_the_tracer_waits_for_the_field_officer_signature(): void
    {
        $tracer = $this->tracer();
        $this->sign('ba_sk', BaSignature::ROLE_PELANGGAN);
        $review = $this->review('ba_sk', 'sk');

        $this->approve($tracer, $review)
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonFragment(['message' => 'Terjadi kesalahan: '.app(BaReviewService::class)->signatureBlockReason(self::REFF, 'ba_sk')]);
        $this->assertSame(BaReview::STATUS_TRACER_PENDING, $review->fresh()->review_status);

        $this->sign('ba_sk', BaSignature::ROLE_PETUGAS);

        $this->approve($tracer, $review)->assertOk()->assertJsonPath('success', true);
        $this->assertSame(BaReview::STATUS_CGP_PENDING, $review->fresh()->review_status);
    }

    public function test_the_tracer_cannot_reject_before_both_signatures(): void
    {
        $tracer = $this->tracer();
        $this->sign('ba_sk', BaSignature::ROLE_PELANGGAN);
        $review = $this->review('ba_sk', 'sk');
        $reject = fn () => $this->actingAs($tracer)->postJson(route('approvals.tracer.approve-ba'), ['ba_review_id' => $review->id, 'action' => 'reject', 'notes' => 'Salah isi']);

        $reject()->assertStatus(422)->assertJsonPath('success', false);
        $this->assertSame(BaReview::STATUS_TRACER_PENDING, $review->fresh()->review_status);

        $this->sign('ba_sk', BaSignature::ROLE_PETUGAS);

        $reject()->assertOk()->assertJsonPath('success', true);
        $this->assertSame(BaReview::STATUS_TRACER_REJECTED, $review->fresh()->review_status);
    }

    public function test_gas_in_needs_the_customer_and_the_field_officer_too(): void
    {
        $this->assertTrue(BaSignature::isOfficerSignable('ba_gas_in'));
        $service = app(BaReviewService::class);

        $this->assertStringContainsString('pelanggan dan petugas lapangan', (string) $service->signatureBlockReason(self::REFF, 'ba_gas_in'));

        $this->sign('ba_gas_in', BaSignature::ROLE_PELANGGAN);
        $reason = (string) $service->signatureBlockReason(self::REFF, 'ba_gas_in');
        $this->assertStringContainsString('petugas lapangan', $reason);
        $this->assertStringNotContainsString('pelanggan dan', $reason);

        $this->sign('ba_gas_in', BaSignature::ROLE_PETUGAS);
        $this->assertNull($service->signatureBlockReason(self::REFF, 'ba_gas_in'));

        $this->approve($this->tracer(), $this->review('ba_gas_in', 'gas_in'))->assertOk();
    }

    public function test_a_module_approval_leaves_an_unsigned_ba_waiting(): void
    {
        $tracer = $this->tracer();
        $this->sign('ba_sk', BaSignature::ROLE_PELANGGAN);
        $this->sign('ba_sk', BaSignature::ROLE_PETUGAS);
        $this->sign('iso_sk', BaSignature::ROLE_PELANGGAN);
        $signed = $this->review('ba_sk', 'sk');
        $unsigned = $this->review('iso_sk', 'sk');

        $approved = app(BaReviewService::class)->approveModulePendingByTracer(self::REFF, 'sk', $tracer->id);

        $this->assertSame([$signed->id], $approved);
        $this->assertSame(BaReview::STATUS_CGP_PENDING, $signed->fresh()->review_status);
        $this->assertSame(BaReview::STATUS_TRACER_PENDING, $unsigned->fresh()->review_status);
    }
}
