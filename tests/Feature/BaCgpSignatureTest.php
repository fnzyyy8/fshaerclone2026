<?php

namespace Tests\Feature;

use App\Models\BaReview;
use App\Models\BaSignature;
use App\Models\BaTemplate;
use App\Models\CalonPelanggan;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * A BA template with {{ttd.cgp}} gets the CGP reviewer's profile signature when the CGP
 * approves the BA; without a signature in My Profile the approval is refused.
 */
class BaCgpSignatureTest extends TestCase
{
    use RefreshDatabase;

    private const REFF = '980101';

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::create(['nama_proyek' => 'Proyek Uji', 'kode_proyek' => 'CGP-001']);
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
        @unlink(storage_path('app/user-signatures/test_cgp.png'));

        parent::tearDown();
    }

    /** The first SPK's BA SK template, with or without {{ttd.cgp}}. */
    private function template(bool $withCgp): void
    {
        $spk = $this->project->spks()->create(['judul_spk' => 'SPK Pertama', 'nomor_spk' => '001/SPK', 'urutan' => 1]);
        BaTemplate::create([
            'project_spk_id' => $spk->id,
            'ba_type' => 'ba_sk',
            'docx_path' => 'ba-templates/test.docx',
            'pdf_path' => 'ba-templates/test.pdf',
            'original_name' => 'ba_sk.docx',
            'size' => 1,
            'sha256' => str_repeat('a', 64),
            'placeholders' => $withCgp ? ['ttd.pelanggan', 'ttd.cgp', 'ttd.nama_cgp'] : ['ttd.pelanggan'],
        ]);
    }

    private function cgp(bool $withSignature): User
    {
        $user = User::factory()->create(['full_name' => 'Rina CGP', 'is_active' => true]);
        $user->assignRole('cgp');
        $user->projects()->attach($this->project->id);
        if ($withSignature) {
            File::ensureDirectoryExists(storage_path('app/user-signatures'));
            file_put_contents(storage_path('app/user-signatures/test_cgp.png'), str_repeat('C', 200));
            $user->update(['signature_path' => 'user-signatures/test_cgp.png']);
        }

        return $user;
    }

    private function review(): BaReview
    {
        return BaReview::create([
            'reff_id_pelanggan' => self::REFF,
            'module_name' => 'sk',
            'ba_type' => 'ba_sk',
            'review_status' => BaReview::STATUS_CGP_PENDING,
        ]);
    }

    private function approve(User $cgp, BaReview $review)
    {
        return $this->actingAs($cgp)->postJson(route('approvals.cgp.approve-ba'), ['ba_review_id' => $review->id, 'action' => 'approve']);
    }

    private function cgpSignature(): ?BaSignature
    {
        return BaSignature::where('reff_id_pelanggan', self::REFF)->where('signer_role', BaSignature::ROLE_CGP)->first();
    }

    public function test_the_cgp_signature_is_put_on_the_ba_at_the_approval(): void
    {
        $this->template(true);
        $cgp = $this->cgp(true);
        $review = $this->review();

        $this->approve($cgp, $review)->assertOk()->assertJsonPath('success', true);

        $signature = $this->cgpSignature();
        $this->assertNotNull($signature);
        $this->assertSame($cgp->id, $signature->signed_by_user_id);
        $this->assertSame('Rina CGP', $signature->signer_name);
        $this->assertSame(str_repeat('C', 200), file_get_contents(storage_path('app/'.$signature->signature_path)));
        $this->assertSame(BaReview::STATUS_CGP_APPROVED, $review->fresh()->review_status);
    }

    public function test_a_cgp_without_a_signature_cannot_approve_a_ba_that_needs_it(): void
    {
        $this->template(true);
        $review = $this->review();

        $this->approve($this->cgp(false), $review)
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', fn (string $m) => str_contains($m, 'membutuhkan tanda tangan CGP'));

        $this->assertSame(BaReview::STATUS_CGP_PENDING, $review->fresh()->review_status);
        $this->assertNull($this->cgpSignature());
    }

    public function test_a_template_without_ttd_cgp_needs_no_cgp_signature(): void
    {
        $this->template(false);
        $review = $this->review();

        $this->approve($this->cgp(false), $review)->assertOk();

        $this->assertNull($this->cgpSignature());
    }

    public function test_reverting_the_cgp_approval_takes_the_signature_off(): void
    {
        $this->template(true);
        $cgp = $this->cgp(true);
        $review = $this->review();
        $this->approve($cgp, $review)->assertOk();

        $this->actingAs($cgp)->postJson(route('approvals.cgp.revert-ba'), ['ba_review_id' => $review->id, 'reason' => 'Salah approve'])
            ->assertOk();

        $this->assertNull($this->cgpSignature());
    }
}
