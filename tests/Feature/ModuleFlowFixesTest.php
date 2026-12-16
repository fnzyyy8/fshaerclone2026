<?php

namespace Tests\Feature;

use App\Models\CalonPelanggan;
use App\Models\Notification;
use App\Models\PhotoApproval;
use App\Models\Project;
use App\Models\SkData;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Fixes from walking the SK flow with a worker, a tracer and a CGP account: who is told at each
 * step (only accounts of the customer's project), the tracer / CGP review filters, the customer
 * progress after validation, the early warnings (missing BA template, missing signature) and the
 * Indonesian validation messages.
 */
class ModuleFlowFixesTest extends TestCase
{
    use RefreshDatabase;

    private const OWN = '940001';

    private const SLOTS = ['pneumatic_start', 'pneumatic_finish', 'valve', 'isometrik_scan'];

    private Project $ownProject;

    private Project $otherProject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ownProject = Project::create(['nama_proyek' => 'Proyek Sendiri', 'kode_proyek' => 'OWN-940']);
        $this->otherProject = Project::create(['nama_proyek' => 'Proyek Lain', 'kode_proyek' => 'OTH-940']);
    }

    private function customer(string $reff, string $status = 'lanjut'): CalonPelanggan
    {
        return CalonPelanggan::create([
            'project_id' => $this->ownProject->id,
            'reff_id_pelanggan' => $reff,
            'nama_pelanggan' => "Pelanggan {$reff}",
            'alamat' => 'Jl. Uji No. 1',
            'no_telepon' => '081200000000',
            'kelurahan' => 'Uji',
            'kecamatan' => 'Uji',
            'status' => $status,
            'progress_status' => $status === 'pending' ? 'validasi' : 'sk',
            'tanggal_registrasi' => now(),
        ]);
    }

    private function skWithPhotos(string $reff, string $photoStatus): void
    {
        $this->customer($reff);
        SkData::create(['reff_id_pelanggan' => $reff, 'tanggal_instalasi' => now()->toDateString(), 'status' => SkData::STATUS_DRAFT]);

        foreach (self::SLOTS as $slot) {
            PhotoApproval::create([
                'reff_id_pelanggan' => $reff,
                'module_name' => 'sk',
                'photo_field_name' => $slot,
                'photo_url' => "https://example.test/{$reff}/{$slot}.jpg",
                'photo_status' => $photoStatus,
                'uploaded_at' => now(),
                'tracer_approved_at' => $photoStatus === 'cgp_pending' ? now() : null,
            ]);
        }
    }

    private function account(string $role, ?Project $project = null): User
    {
        static $n = 0;
        $n++;
        $user = User::factory()->create(['username' => "{$role}_{$n}", 'is_active' => true]);
        $user->assignRole($role);
        $user->projects()->attach(($project ?? $this->ownProject)->id);

        return $user;
    }

    /** @return list<string> notification types of the user */
    private function notified(User $user): array
    {
        return Notification::where('user_id', $user->id)->pluck('type')->all();
    }

    // ---------------- Notifications ----------------

    public function test_validating_a_customer_tells_the_sk_workers_of_its_project_and_moves_it_to_sk(): void
    {
        $this->customer(self::OWN, 'pending');
        $worker = $this->account('sk');
        $otherWorker = $this->account('sk', $this->otherProject);

        $this->actingAs($this->account('tracer'))
            ->postJson(route('customers.validate', self::OWN))
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame(['customer_validated'], $this->notified($worker));
        $this->assertSame([], $this->notified($otherWorker));
        $this->assertSame('sk', CalonPelanggan::withoutGlobalScopes()->find(self::OWN)->progress_status);
    }

    public function test_tracer_module_approval_tells_the_cgp_of_the_project_once(): void
    {
        $this->skWithPhotos(self::OWN, 'tracer_pending');
        $cgp = $this->account('cgp');
        $otherCgp = $this->account('cgp', $this->otherProject);

        $this->actingAs($this->account('tracer'))
            ->postJson(route('approvals.tracer.approve-module'), ['reff_id' => self::OWN, 'module' => 'sk'])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame(['photo_cgp_pending'], $this->notified($cgp));
        $this->assertSame([], $this->notified($otherCgp));
    }

    public function test_cgp_module_approval_tells_the_sr_workers_of_the_project(): void
    {
        $this->skWithPhotos(self::OWN, 'cgp_pending');
        $srWorker = $this->account('sr');
        $skWorker = $this->account('sk');

        $this->actingAs($this->account('cgp'))
            ->postJson(route('approvals.cgp.approve-module'), ['reff_id' => self::OWN, 'module' => 'sk'])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame('completed', SkData::withoutGlobalScopes()->where('reff_id_pelanggan', self::OWN)->value('module_status'));
        $this->assertSame(['module_completed'], $this->notified($srWorker));
        $this->assertSame([], $this->notified($skWorker));
    }

    public function test_photo_rejection_tells_the_workers_of_the_module(): void
    {
        $this->skWithPhotos(self::OWN, 'tracer_pending');
        $worker = $this->account('sk');
        $photoId = PhotoApproval::where('reff_id_pelanggan', self::OWN)->where('photo_field_name', 'valve')->value('id');

        $this->actingAs($this->account('tracer'))
            ->postJson(route('approvals.tracer.approve-photo'), ['photo_id' => $photoId, 'action' => 'reject', 'notes' => 'Foto buram'])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertContains('photo_rejected', $this->notified($worker));
    }

    // ---------------- Review filters ----------------

    public function test_sk_pending_filter_lists_only_customers_waiting_for_the_tracer(): void
    {
        $this->skWithPhotos(self::OWN, 'tracer_pending');
        $this->skWithPhotos('940002', 'cgp_pending');

        $reffs = collect($this->actingAs($this->account('tracer'))
            ->withSession(['signature_setup_skipped' => true])
            ->get(route('approvals.tracer.customers', ['status' => 'sk_pending']))
            ->assertOk()
            ->viewData('page')['props']['customers']['data'])->pluck('reff_id_pelanggan');

        $this->assertSame([self::OWN], $reffs->all());
    }

    public function test_sk_ready_filter_lists_only_customers_waiting_for_the_cgp(): void
    {
        $this->skWithPhotos(self::OWN, 'cgp_pending');
        $this->skWithPhotos('940002', 'tracer_pending');

        $reffs = collect($this->actingAs($this->account('cgp'))
            ->get(route('approvals.cgp.customers', ['status' => 'sk_ready']))
            ->assertOk()
            ->viewData('page')['props']['customers']['data'])->pluck('reff_id_pelanggan');

        $this->assertSame([self::OWN], $reffs->all());
    }

    // ---------------- Early warnings ----------------

    public function test_customer_lookup_lists_the_ba_templates_the_project_lacks(): void
    {
        $this->customer(self::OWN);

        $missing = $this->actingAs($this->account('gas_in'))
            ->getJson(route('customers.validate-reff', self::OWN))
            ->assertOk()
            ->json('data.missing_ba_templates');

        $this->assertNotEmpty($missing['gas_in'] ?? []);
        $this->assertStringContainsString('Proyek Sendiri', $missing['gas_in'][0]);
    }

    public function test_signer_without_signature_is_flagged_on_every_page(): void
    {
        $this->actingAs($this->account('cgp'))
            ->get(route('approvals.cgp.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.needs_signature', true));

        $this->actingAs($this->account('tracer'))
            ->withSession(['signature_setup_skipped' => true])
            ->get(route('approvals.tracer.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.needs_signature', false));
    }

    // ---------------- Messages ----------------

    public function test_validation_messages_are_in_indonesian(): void
    {
        $errors = Validator::make(['tanggal_instalasi' => '2999-01-01'], ['tanggal_instalasi' => 'before_or_equal:2026-12-16'])->errors();

        $this->assertSame('Tanggal instalasi tidak boleh melewati tanggal 2026-12-16.', $errors->first('tanggal_instalasi'));
    }
}
