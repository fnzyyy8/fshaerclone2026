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

/** Customer lists of the tracer and CGP review as the Vue page approvals/ReviewCustomers. */
class ReviewCustomersPageTest extends TestCase
{
    use RefreshDatabase;

    private const SK_SLOTS = ['pneumatic_start', 'pneumatic_finish', 'valve', 'isometrik_scan'];

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::create(['nama_proyek' => 'Proyek Uji', 'kode_proyek' => 'UJI-001']);
    }

    /** A customer with SK data and all SK photos in one status. */
    private function customerWithSk(string $reff, string $photoStatus, array $extra = []): void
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
        SkData::create(['reff_id_pelanggan' => $reff, 'tanggal_instalasi' => '2026-12-01', 'status' => SkData::STATUS_DRAFT]);

        foreach (self::SK_SLOTS as $slot) {
            PhotoApproval::create([
                'reff_id_pelanggan' => $reff,
                'module_name' => 'sk',
                'photo_field_name' => $slot,
                'photo_url' => "https://example.test/{$reff}/{$slot}.jpg",
                'photo_status' => $photoStatus,
                'uploaded_at' => now(),
                ...($slot === 'valve' ? $extra : []),
            ]);
        }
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

    public function test_the_tracer_list_shows_each_module_state(): void
    {
        $this->customerWithSk('950001', 'tracer_pending');

        $this->visit($this->account('tracer'), '/approvals/tracer/customers')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('approvals/ReviewCustomers', false)
                ->where('review.reviewer', 'tracer')
                ->where('review.date_filter', true)
                ->has('stats.customers_ready')
                ->where('customers.data.0.reff_id_pelanggan', '950001')
                ->where('customers.data.0.review_url', route('approvals.tracer.photos', '950001'))
                ->where('customers.data.0.modules.0.key', 'sk')
                ->where('customers.data.0.modules.0.state', 'ready')
                ->where('customers.data.0.modules.1.state', 'none')
                ->where('customers.data.0.modules.2.state', 'none'));
    }

    public function test_the_tracer_filters_rejected_customers_and_by_field_date(): void
    {
        $this->customerWithSk('950011', 'tracer_pending');
        $this->customerWithSk('950012', 'tracer_rejected');
        $tracer = $this->account('tracer');

        $this->visit($tracer, '/approvals/tracer/customers?status=rejected')
            ->assertInertia(fn (Assert $page) => $page
                ->has('customers.data', 1)
                ->where('customers.data.0.reff_id_pelanggan', '950012')
                ->where('customers.data.0.modules.0.state', 'rejected')
                ->where('customers.data.0.modules.0.rejected_count', 4));

        $this->visit($tracer, '/approvals/tracer/customers?date_from=2026-11-01&date_to=2026-11-30&date_module=sk')
            ->assertInertia(fn (Assert $page) => $page->has('customers.data', 0)->where('filters.date_module', 'sk'));

        // Unknown values are dropped, not a validation error.
        $this->visit($tracer, '/approvals/tracer/customers?status=bogus&date_module=x&date_from=kemarin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('customers.data', 2)
                ->where('filters.status', '')
                ->where('filters.date_module', '')
                ->where('filters.date_from', ''));
    }

    public function test_the_cgp_list_puts_ready_customers_first_with_rejections(): void
    {
        $cgp = $this->account('cgp');
        $this->customerWithSk('950021', 'cgp_approved', ['photo_status' => 'cgp_rejected', 'cgp_user_id' => $cgp->id, 'cgp_notes' => 'Buram', 'cgp_rejected_at' => now()]);
        $this->customerWithSk('950022', 'tracer_approved');

        $this->visit($cgp, '/approvals/cgp/customers')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('approvals/ReviewCustomers', false)
                ->where('review.reviewer', 'cgp')
                ->where('review.date_filter', false)
                ->has('customers.data', 2)
                ->where('customers.data.0.reff_id_pelanggan', '950022')
                ->where('customers.data.0.modules.0.state', 'ready')
                ->where('customers.data.0.review_url', route('approvals.cgp.customer-photos', '950022'))
                ->where('customers.data.1.reff_id_pelanggan', '950021')
                ->where('customers.data.1.modules.0.state', 'in_progress')
                ->where('customers.data.1.modules.0.rejected_count', 1)
                ->where('customers.data.1.modules.0.rejections.0.notes', 'Buram')
                ->where('customers.data.1.modules.0.rejections.0.user_name', 'User cgp'));

        // Only the customer waiting for the CGP: 950021 is approved apart from a photo the CGP
        // rejected, which goes back to the officer.
        $this->visit($cgp, '/approvals/cgp/customers?status=sk_ready')
            ->assertInertia(fn (Assert $page) => $page
                ->has('customers.data', 1)
                ->where('customers.data.0.reff_id_pelanggan', '950022')
                ->where('filters.status', 'sk_ready'));
    }

    public function test_the_review_links_open_the_photo_review_page(): void
    {
        $this->customerWithSk('950031', 'tracer_approved');

        $this->visit($this->account('tracer'), route('approvals.tracer.photos', '950031'))
            ->assertInertia(fn (Assert $page) => $page->component('approvals/PhotoReview', false));
        $this->visit($this->account('cgp'), route('approvals.cgp.customer-photos', '950031'))
            ->assertInertia(fn (Assert $page) => $page->component('approvals/PhotoReview', false));
    }

    public function test_an_admin_cannot_open_the_cgp_list(): void
    {
        $this->visit($this->account('admin'), '/approvals/cgp/customers')->assertRedirect();
    }
}
