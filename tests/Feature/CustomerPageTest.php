<?php

namespace Tests\Feature;

use App\Models\CalonPelanggan;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CustomerPageTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::create(['nama_proyek' => 'Proyek Uji', 'kode_proyek' => 'CP-001']);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('admin');
        $user->projects()->attach($this->project->id);

        return $user;
    }

    private function customer(array $overrides = []): CalonPelanggan
    {
        return CalonPelanggan::create(array_merge([
            'project_id' => $this->project->id,
            'reff_id_pelanggan' => '00777001',
            'nama_pelanggan' => 'Pelanggan Uji',
            'alamat' => 'Jl. Uji No. 1',
            'no_telepon' => '081234567890',
            'status' => 'pending',
            'progress_status' => 'validasi',
            'tanggal_registrasi' => now(),
        ], $overrides));
    }

    private function inertiaHeaders(): array
    {
        return ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'];
    }

    public function test_show_page_renders_detail_signatures_and_permissions(): void
    {
        $customer = $this->customer();

        $this->actingAs($this->admin())
            ->get("/customers/{$customer->reff_id_pelanggan}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('customers/Show', false)
                ->where('customer.reff_id_pelanggan', '00777001')
                ->where('customer.progress_percentage', 0)
                ->where('modules.sk', null)
                ->has('signatures.ba_gas_in')
                ->where('signatures.ba_gas_in.signed', false)
                ->where('can.manage', true)
                ->where('can.delete', true)
                ->where('can.cancelSignature', true)
            );
    }

    public function test_show_returns_404_for_unknown_customer(): void
    {
        $this->actingAs($this->admin())->get('/customers/NOPE0001')->assertNotFound();
    }

    public function test_create_and_edit_render_the_form(): void
    {
        $customer = $this->customer(['kelurahan' => 'Bintaro']);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get('/customers/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('customers/Form', false)
                ->where('customer', null)
                ->where('defaultProjectId', (string) $this->project->id)
                ->where('projectLocked', true)
                ->has("projectRegions.{$this->project->id}.tree")
            );

        $this->actingAs($admin)
            ->get("/customers/{$customer->reff_id_pelanggan}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('customers/Form', false)
                ->where('customer.reff_id_pelanggan', '00777001')
                ->where('customer.kelurahan', 'Bintaro')
                ->where('canManageStatus', true)
                ->has('locationOptions.kelurahan')
            );
    }

    public function test_inertia_store_redirects_to_detail_and_reports_validation_errors(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->withHeaders($this->inertiaHeaders())
            ->post('/customers', ['project_id' => $this->project->id, 'reff_id_pelanggan' => '777002'])
            ->assertRedirect()
            ->assertSessionHasErrors(['nama_pelanggan', 'alamat', 'no_telepon']);

        $this->actingAs($admin)
            ->withHeaders($this->inertiaHeaders())
            ->post('/customers', [
                'project_id' => $this->project->id,
                'reff_id_pelanggan' => '777002',
                'nama_pelanggan' => 'Pelanggan Baru',
                'alamat' => 'Jl. Baru',
                'no_telepon' => '081200000000',
            ])
            ->assertRedirect('/customers/00777002');

        $this->assertDatabaseHas('calon_pelanggan', ['reff_id_pelanggan' => '00777002', 'nama_pelanggan' => 'Pelanggan Baru']);
    }

    public function test_inertia_update_redirects_instead_of_returning_json(): void
    {
        $customer = $this->customer();

        $this->actingAs($this->admin())
            ->withHeaders($this->inertiaHeaders())
            ->put("/customers/{$customer->reff_id_pelanggan}", [
                'project_id' => $this->project->id,
                'reff_id_pelanggan' => $customer->reff_id_pelanggan,
                'nama_pelanggan' => 'Nama Diubah',
                'alamat' => 'Jl. Uji No. 1',
                'no_telepon' => '081234567890',
            ])
            ->assertRedirect("/customers/{$customer->reff_id_pelanggan}");

        $this->assertSame('Nama Diubah', $customer->fresh()->nama_pelanggan);
    }
}
