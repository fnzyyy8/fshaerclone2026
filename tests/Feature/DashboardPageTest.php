<?php

namespace Tests\Feature;

use App\Models\CalonPelanggan;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardPageTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, Project ...$projects): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        foreach ($projects as $project) {
            $user->projects()->attach($project->id);
        }

        return $user;
    }

    private function customer(Project $project, string $reffId, array $overrides = []): CalonPelanggan
    {
        return CalonPelanggan::create(array_merge([
            'project_id' => $project->id,
            'reff_id_pelanggan' => $reffId,
            'nama_pelanggan' => 'Pelanggan '.$reffId,
            'alamat' => 'Jl. Uji',
            'no_telepon' => '081234567890',
            'status' => 'lanjut',
            'progress_status' => 'sk',
            'tanggal_registrasi' => now(),
        ], $overrides));
    }

    public function test_page_renders_the_vue_component_with_the_users_projects(): void
    {
        $a = Project::create(['nama_proyek' => 'Proyek A', 'kode_proyek' => 'A-01']);
        $b = Project::create(['nama_proyek' => 'Proyek B', 'kode_proyek' => 'B-01']);
        Project::create(['nama_proyek' => 'Proyek Lain', 'kode_proyek' => 'C-01']);

        $this->actingAs($this->user('admin', $a, $b))
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard/Index', false)
                ->where('showProjectFilter', true)
                ->has('projects', 2)
                ->where('projects.0.value', (string) $a->id)
                ->where('projects.0.label', 'Proyek A (A-01)')
            );
    }

    public function test_super_admin_also_gets_the_unassigned_option(): void
    {
        Project::create(['nama_proyek' => 'Proyek A', 'kode_proyek' => 'A-01']);

        $this->actingAs($this->user('super_admin'))
            ->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->where('showProjectFilter', true)
                ->has('projects', 2)
                ->where('projects.1.value', 'unassigned')
            );
    }

    public function test_single_project_user_gets_no_project_filter(): void
    {
        $a = Project::create(['nama_proyek' => 'Proyek A', 'kode_proyek' => 'A-01']);

        $this->actingAs($this->user('admin', $a))
            ->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page->where('showProjectFilter', false));
    }

    public function test_data_endpoint_returns_map_points_and_filter_options(): void
    {
        $project = Project::create(['nama_proyek' => 'Proyek A', 'kode_proyek' => 'A-01']);
        $this->customer($project, '00100001', ['latitude' => -7.8, 'longitude' => 110.36, 'kelurahan' => 'Sinduadi']);
        $this->customer($project, '00100002'); // no coordinates: counted, not on the map

        $this->actingAs($this->user('admin', $project))
            ->getJson('/dashboard/data?include_coordinates=1')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.totals.total_customers', 2)
            ->assertJsonCount(1, 'data.customers')
            ->assertJsonPath('data.customers.0.reff_id', '00100001')
            ->assertJsonPath('data.maps_stats.customers_without_coordinates', 1)
            ->assertJsonPath('data.filter_options.kelurahan', ['Sinduadi']);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));
    }
}
