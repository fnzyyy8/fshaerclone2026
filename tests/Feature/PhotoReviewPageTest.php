<?php

namespace Tests\Feature;

use App\Models\CalonPelanggan;
use App\Models\PhotoApproval;
use App\Models\Project;
use App\Models\SkData;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Photo review of one customer (approvals/PhotoReview) and the review dashboards
 * (approvals/ReviewDashboard) of the tracer and the CGP.
 */
class PhotoReviewPageTest extends TestCase
{
    use RefreshDatabase;

    private const REFF = '960001';

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::create(['nama_proyek' => 'Proyek Uji', 'kode_proyek' => 'PRV-001']);

        CalonPelanggan::create([
            'project_id' => $this->project->id,
            'reff_id_pelanggan' => self::REFF,
            'nama_pelanggan' => 'Pelanggan Review',
            'alamat' => 'Jl. Review No. 1',
            'no_telepon' => '081200000000',
            'kelurahan' => 'Uji',
            'kecamatan' => 'Uji',
            'status' => 'lanjut',
            'progress_status' => 'sk',
            'tanggal_registrasi' => now(),
        ]);
        SkData::create(['reff_id_pelanggan' => self::REFF, 'tanggal_instalasi' => '2026-12-01', 'status' => SkData::STATUS_DRAFT]);
    }

    /** @param array<string, mixed> $extra */
    private function photo(string $slot, string $status, array $extra = []): PhotoApproval
    {
        return PhotoApproval::create([
            'reff_id_pelanggan' => self::REFF,
            'module_name' => 'sk',
            'photo_field_name' => $slot,
            'photo_url' => "https://example.test/{$slot}.jpg",
            'photo_status' => $status,
            'uploaded_at' => now(),
            ...$extra,
        ]);
    }

    private function account(string $role): User
    {
        $user = User::factory()->create(['username' => "user_{$role}", 'name' => "User {$role}", 'is_active' => true]);
        $user->assignRole($role);
        $user->projects()->attach($this->project->id);

        return $user;
    }

    private function visit(User $user, string $url)
    {
        return $this->actingAs($user)->withSession(['signature_setup_skipped' => true])->get($url);
    }

    public function test_the_tracer_reviews_uploaded_photos_and_sees_missing_required_slots(): void
    {
        $this->photo('pneumatic_start', 'tracer_pending');
        $this->photo('valve', 'tracer_rejected', ['tracer_rejected_at' => now()->addMinute(), 'tracer_notes' => 'Buram']);

        $this->visit($this->account('tracer'), route('approvals.tracer.photos', self::REFF))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('approvals/PhotoReview', false)
                ->where('review.reviewer', 'tracer')
                ->where('review.urls.replace_photo', null)
                ->where('customer.nama_pelanggan', 'Pelanggan Review')
                ->has('progress', 3)
                ->has('modules', 3)
                ->where('modules.0.key', 'sk')
                ->where('modules.0.can_approve_all', true)
                // 4 required SK slots: 2 uploaded + 2 placeholders.
                ->has('modules.0.photos', 4)
                ->where('modules.0.photos.0.field', 'pneumatic_start')
                ->where('modules.0.photos.0.can_review', true)
                ->where('modules.0.photos.0.can_replace', false)
                ->where('modules.0.photos.1.field', 'pneumatic_finish')
                ->where('modules.0.photos.1.placeholder', true)
                ->where('modules.0.photos.1.can_reject_module', true)
                ->where('modules.0.photos.2.field', 'valve')
                ->where('modules.0.photos.2.can_review', false)
                ->where('modules.0.photos.2.waiting_reupload', true)
                ->where('modules.0.photos.2.tracer.notes', 'Buram')
                // SR and Gas In without data: no photos.
                ->has('modules.1.photos', 0)
            );
    }

    public function test_draft_photos_of_a_module_not_submitted_cannot_be_reviewed(): void
    {
        $this->photo('pneumatic_start', 'draft');
        $this->photo('valve', 'draft');

        $this->visit($this->account('tracer'), route('approvals.tracer.photos', self::REFF))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('modules.0.badge.text', '📝 Draft - belum disubmit petugas')
                ->where('modules.0.can_approve_all', false)
                ->has('modules.0.photos', 0)
                ->where('modules.0.empty_text', 'Petugas belum submit modul ini; foto muncul setelah disubmit.')
            );
    }

    public function test_an_admin_tracer_can_replace_photos(): void
    {
        $this->photo('pneumatic_start', 'tracer_pending');

        $this->visit($this->account('admin'), route('approvals.tracer.photos', self::REFF))
            ->assertInertia(fn (Assert $page) => $page
                ->where('review.urls.replace_photo', route('approvals.tracer.replace-photo'))
                ->where('modules.0.photos.0.can_replace', true)
                ->where('modules.0.photos.1.can_replace', false)
            );
    }

    public function test_the_cgp_reviews_tracer_approved_photos_and_reverts_approved_ones(): void
    {
        $this->photo('pneumatic_start', 'cgp_pending', ['tracer_approved_at' => now()]);
        $this->photo('valve', 'cgp_approved', ['tracer_approved_at' => now(), 'cgp_approved_at' => now()]);
        $this->photo('pneumatic_finish', 'tracer_pending');

        $this->visit($this->account('cgp'), route('approvals.cgp.customer-photos', self::REFF))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('approvals/PhotoReview', false)
                ->where('review.reviewer', 'cgp')
                ->where('review.urls.revert_photo', route('approvals.cgp.revert-approval'))
                // Only SK has data.
                ->has('modules', 1)
                ->has('completion', 1)
                ->where('completion.0.uploaded_slots', 3)
                ->where('progress.0.state', 'ready')
                ->where('modules.0.can_approve_all', true)
                ->where('modules.0.info.status', SkData::STATUS_DRAFT)
                ->has('modules.0.materials.items', 0)
                // Ordered isometrik_scan, pneumatic_start, pneumatic_finish, valve.
                ->where('modules.0.photos.0.field', 'isometrik_scan')
                ->where('modules.0.photos.0.placeholder', true)
                ->where('modules.0.photos.1.can_review', true)
                ->where('modules.0.photos.1.can_revert', false)
                // Still waiting for the tracer: not shown to the CGP yet.
                ->where('modules.0.photos.2.placeholder', true)
                ->where('modules.0.photos.3.can_review', false)
                ->where('modules.0.photos.3.can_revert', true)
            );
    }

    public function test_the_review_dashboards_are_vue_pages(): void
    {
        $this->photo('pneumatic_start', 'tracer_pending');

        $this->visit($this->account('tracer'), route('approvals.tracer.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('approvals/ReviewDashboard', false)
                ->where('review.reviewer', 'tracer')
                ->where('stats.1.label', 'SK Pending')
                ->where('stats.1.value', 1)
                ->has('shortcuts', 3)
            );

        $this->visit($this->account('cgp'), route('approvals.cgp.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('approvals/ReviewDashboard', false)
                ->where('review.reviewer', 'cgp')
                ->where('stats.1.label', 'SK Ready')
            );
    }

    public function test_the_tracer_rejects_a_module_with_a_missing_photo(): void
    {
        $this->photo('pneumatic_start', 'tracer_pending');

        $this->actingAs($this->account('tracer'))
            ->postJson(route('approvals.tracer.reject-module'), [
                'reff_id' => self::REFF,
                'module' => 'sk',
                'notes' => 'Foto Valve belum diupload.',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);
    }
}
