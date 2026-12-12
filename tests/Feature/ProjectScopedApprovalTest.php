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
 * Tracer and CGP accounts approve the customers of the projects assigned to them,
 * and cannot see or approve customers of other projects.
 */
class ProjectScopedApprovalTest extends TestCase
{
    use RefreshDatabase;

    private const OWN = '930001';

    private const OTHER = '930002';

    private const SLOTS = ['pneumatic_start', 'pneumatic_finish', 'valve', 'isometrik_scan'];

    private Project $ownProject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ownProject = Project::create(['nama_proyek' => 'Proyek Sendiri', 'kode_proyek' => 'OWN-001']);
        $otherProject = Project::create(['nama_proyek' => 'Proyek Lain', 'kode_proyek' => 'OTH-001']);

        $this->skWithPhotos(self::OWN, $this->ownProject, 'tracer_pending');
        $this->skWithPhotos(self::OTHER, $otherProject, 'tracer_pending');
    }

    private function skWithPhotos(string $reff, Project $project, string $photoStatus): void
    {
        CalonPelanggan::create([
            'project_id' => $project->id,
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

        SkData::create([
            'reff_id_pelanggan' => $reff,
            'tanggal_instalasi' => now()->toDateString(),
            'status' => SkData::STATUS_DRAFT,
        ]);

        foreach (self::SLOTS as $slot) {
            PhotoApproval::create([
                'reff_id_pelanggan' => $reff,
                'module_name' => 'sk',
                'photo_field_name' => $slot,
                'photo_url' => "https://example.test/{$reff}/{$slot}.jpg",
                'photo_status' => $photoStatus,
                'uploaded_at' => now(),
            ]);
        }
    }

    private function account(string $role): User
    {
        $user = User::factory()->create(['username' => "user_{$role}", 'is_active' => true]);
        $user->assignRole($role);
        $user->projects()->attach($this->ownProject->id);

        return $user;
    }

    private function photoId(string $reff, string $slot = 'valve'): int
    {
        return PhotoApproval::withoutGlobalScopes()
            ->where('reff_id_pelanggan', $reff)
            ->where('photo_field_name', $slot)
            ->value('id');
    }

    private function photoStatus(string $reff, string $slot = 'valve'): string
    {
        return PhotoApproval::withoutGlobalScopes()
            ->where('reff_id_pelanggan', $reff)
            ->where('photo_field_name', $slot)
            ->value('photo_status');
    }

    private function moveOwnAndOtherPhotosTo(string $status): void
    {
        PhotoApproval::withoutGlobalScopes()->update([
            'photo_status' => $status,
            'tracer_approved_at' => now(),
        ]);
    }

    // ---------------- Tracer ----------------

    public function test_tracer_lists_only_customers_of_own_project(): void
    {
        $reffs = collect($this->actingAs($this->account('tracer'))
            ->withSession(['signature_setup_skipped' => true])
            ->get(route('approvals.tracer.customers'))
            ->assertOk()
            ->viewData('page')['props']['customers']['data'])->pluck('reff_id_pelanggan');

        $this->assertContains(self::OWN, $reffs);
        $this->assertNotContains(self::OTHER, $reffs);
    }

    public function test_tracer_opens_photos_of_own_project_only(): void
    {
        $tracer = $this->account('tracer');

        $this->actingAs($tracer)
            ->get(route('approvals.tracer.photos', self::OWN))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('approvals/PhotoReview', false)
                ->where('customer.reff_id_pelanggan', self::OWN));

        $this->actingAs($tracer)
            ->get(route('approvals.tracer.photos', self::OTHER))
            ->assertRedirect();
    }

    public function test_tracer_approves_photo_of_own_project(): void
    {
        $this->actingAs($this->account('tracer'))
            ->postJson(route('approvals.tracer.approve-photo'), [
                'photo_id' => $this->photoId(self::OWN),
                'action' => 'approve',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        // One photo stays tracer_approved until every required photo is approved.
        $this->assertSame('tracer_approved', $this->photoStatus(self::OWN));
    }

    public function test_tracer_rejects_photo_of_own_project(): void
    {
        $this->actingAs($this->account('tracer'))
            ->postJson(route('approvals.tracer.approve-photo'), [
                'photo_id' => $this->photoId(self::OWN),
                'action' => 'reject',
                'notes' => 'Foto buram',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame('tracer_rejected', $this->photoStatus(self::OWN));
    }

    public function test_tracer_cannot_approve_photo_of_other_project(): void
    {
        $this->actingAs($this->account('tracer'))
            ->postJson(route('approvals.tracer.approve-photo'), [
                'photo_id' => $this->photoId(self::OTHER),
                'action' => 'approve',
            ])
            ->assertJsonPath('success', false);

        $this->assertSame('tracer_pending', $this->photoStatus(self::OTHER));
    }

    public function test_tracer_approves_module_of_own_project_only(): void
    {
        $tracer = $this->account('tracer');

        $this->actingAs($tracer)
            ->postJson(route('approvals.tracer.approve-module'), ['reff_id' => self::OWN, 'module' => 'sk'])
            ->assertOk()
            ->assertJsonPath('success', true);

        foreach (self::SLOTS as $slot) {
            $this->assertSame('cgp_pending', $this->photoStatus(self::OWN, $slot));
        }

        $this->actingAs($tracer)
            ->postJson(route('approvals.tracer.approve-module'), ['reff_id' => self::OTHER, 'module' => 'sk'])
            ->assertJsonPath('success', false);

        $this->assertSame('tracer_pending', $this->photoStatus(self::OTHER));
    }

    // ---------------- CGP ----------------

    public function test_cgp_lists_only_customers_of_own_project(): void
    {
        $this->moveOwnAndOtherPhotosTo('cgp_pending');

        $reffs = collect($this->actingAs($this->account('cgp'))
            ->withSession(['signature_setup_skipped' => true])
            ->get(route('approvals.cgp.customers'))
            ->assertOk()
            ->viewData('page')['props']['customers']['data'])->pluck('reff_id_pelanggan');

        $this->assertContains(self::OWN, $reffs);
        $this->assertNotContains(self::OTHER, $reffs);
    }

    public function test_cgp_opens_photos_of_own_project_only(): void
    {
        $this->moveOwnAndOtherPhotosTo('cgp_pending');
        $cgp = $this->account('cgp');

        $this->actingAs($cgp)
            ->get(route('approvals.cgp.customer-photos', self::OWN))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('approvals/PhotoReview', false)
                ->where('customer.reff_id_pelanggan', self::OWN));

        $this->actingAs($cgp)
            ->get(route('approvals.cgp.customer-photos', self::OTHER))
            ->assertRedirect();
    }

    public function test_cgp_approves_photo_of_own_project(): void
    {
        $this->moveOwnAndOtherPhotosTo('cgp_pending');

        $this->actingAs($this->account('cgp'))
            ->postJson(route('approvals.cgp.approve-photo'), [
                'photo_id' => $this->photoId(self::OWN),
                'action' => 'approve',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame('cgp_approved', $this->photoStatus(self::OWN));
    }

    public function test_cgp_cannot_approve_photo_of_other_project(): void
    {
        $this->moveOwnAndOtherPhotosTo('cgp_pending');

        $this->actingAs($this->account('cgp'))
            ->postJson(route('approvals.cgp.approve-photo'), [
                'photo_id' => $this->photoId(self::OTHER),
                'action' => 'approve',
            ])
            ->assertJsonPath('success', false);

        $this->assertSame('cgp_pending', $this->photoStatus(self::OTHER));
    }

    public function test_cgp_approves_module_of_own_project_only(): void
    {
        $this->moveOwnAndOtherPhotosTo('cgp_pending');
        $cgp = $this->account('cgp');

        $this->actingAs($cgp)
            ->postJson(route('approvals.cgp.approve-module'), ['reff_id' => self::OWN, 'module' => 'sk'])
            ->assertOk()
            ->assertJsonPath('success', true);

        foreach (self::SLOTS as $slot) {
            $this->assertSame('cgp_approved', $this->photoStatus(self::OWN, $slot));
        }

        $this->actingAs($cgp)
            ->postJson(route('approvals.cgp.approve-module'), ['reff_id' => self::OTHER, 'module' => 'sk'])
            ->assertJsonPath('success', false);

        $this->assertSame('cgp_pending', $this->photoStatus(self::OTHER));
    }

    public function test_tracer_validates_pending_customer_of_own_project_only(): void
    {
        CalonPelanggan::withoutGlobalScopes()->whereIn('reff_id_pelanggan', [self::OWN, self::OTHER])
            ->update(['status' => 'pending', 'progress_status' => 'validasi']);
        $token = $this->account('tracer')->createToken('test-device')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/customers/'.self::OWN.'/validate')
            ->assertOk()->assertJsonPath('success', true);

        $this->withToken($token)->postJson('/api/v1/customers/'.self::OTHER.'/validate')
            ->assertJsonPath('success', false);

        $statuses = CalonPelanggan::withoutGlobalScopes()->pluck('status', 'reff_id_pelanggan');
        $this->assertSame('lanjut', $statuses[self::OWN]);
        $this->assertSame('pending', $statuses[self::OTHER]);
    }

    public function test_account_without_projects_sees_nothing(): void
    {
        $tracer = User::factory()->create(['username' => 'tracer_no_project', 'is_active' => true]);
        $tracer->assignRole('tracer');

        $reffs = collect($this->actingAs($tracer)
            ->withSession(['signature_setup_skipped' => true])
            ->get(route('approvals.tracer.customers'))
            ->assertOk()
            ->viewData('page')['props']['customers']['data'])->pluck('reff_id_pelanggan');

        $this->assertEmpty($reffs);
    }
}
