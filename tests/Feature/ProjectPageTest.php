<?php

namespace Tests\Feature;

use App\Models\BaSignature;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProjectPageTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('super_admin');

        return $user;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'nama_proyek' => 'Jargas Uji',
            'kode_proyek' => 'uji-01',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-12-31',
            'is_active' => '1',
            'has_padukuhan_detail' => '0',
            'spks' => [
                ['id' => '', 'judul_spk' => 'SPK Pertama', 'nomor_spk' => '001/SPK', 'keterangan' => '', 'remove_file' => '0'],
                ['id' => '', 'judul_spk' => '', 'nomor_spk' => '002/SPK', 'keterangan' => 'Tambah volume', 'remove_file' => '0'],
            ],
            'regions' => [
                ['provinsi' => 'DIY', 'kota_kabupaten' => 'Sleman', 'kecamatan' => 'Depok', 'kelurahan' => 'Caturtunggal', 'padukuhan' => ''],
            ],
        ], $overrides);
    }

    public function test_index_renders_the_vue_page_with_filters(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin)->post('/projects', $this->payload());
        $this->actingAs($admin)->post('/projects', $this->payload(['nama_proyek' => 'Lain', 'kode_proyek' => 'LAIN', 'is_active' => '0']));

        $this->actingAs($admin)
            ->get('/projects?status=active')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('projects/Index', false)
                ->has('projects.data', 1)
                ->where('projects.data.0.kode_proyek', 'UJI-01')
                // Region search still works; the table no longer lists the regions.
                ->where('projects.data.0.customers_count', 0)
                ->where('projects.data.0.storage', null)
                ->has('projects.data.0.spks', 2)
                ->where('filters.status', 'active')
            );
    }

    public function test_store_saves_spks_and_regions_sent_as_indexed_form_data(): void
    {
        $this->actingAs($this->superAdmin())
            ->post('/projects', $this->payload())
            ->assertRedirect('/projects');

        $project = Project::with(['spks', 'regions'])->firstOrFail();
        $this->assertSame('UJI-01', $project->kode_proyek);
        $this->assertSame('002/SPK', $project->nomor_spk);
        $this->assertSame(['SPK Pertama', 'SPK Amandemen 1'], $project->spks->sortBy('urutan')->pluck('judul_spk')->all());
        $this->assertCount(1, $project->regions);
    }

    public function test_edit_renders_the_form_with_existing_rows(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin)->post('/projects', $this->payload());
        $project = Project::firstOrFail();

        $this->actingAs($admin)
            ->get("/projects/{$project->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('projects/Form', false)
                ->where('project.id', $project->id)
                ->where('project.tanggal_mulai', '2026-01-01')
                ->has('spks', 2)
                ->has('regions', 1)
                ->has('locationHierarchy.provinsi')
            );

        $this->actingAs($admin)
            ->put("/projects/{$project->id}", $this->payload(['nama_proyek' => 'Diubah']))
            ->assertRedirect('/projects');
        $this->assertSame('Diubah', $project->fresh()->nama_proyek);
    }

    public function test_show_renders_the_detail_page_with_spks_and_ba_types(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin)->post('/projects', $this->payload());
        $project = Project::firstOrFail();

        $this->actingAs($admin)
            ->get("/projects/{$project->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('projects/Show', false)
                ->where('project.kode_proyek', 'UJI-01')
                ->where('project.customers_count', 0)
                ->has('spks', 2)
                ->where('spks.0.judul_spk', 'SPK Pertama')
                ->has('regions', 1)
                ->has('baTypes', count(BaSignature::registry()))
                ->where('baTypes.0.key', 'ba_sk')
            );
    }

    public function test_show_is_restricted_to_super_admin_and_assigned_admin(): void
    {
        $this->actingAs($this->superAdmin())->post('/projects', $this->payload());
        $project = Project::firstOrFail();

        $unassignedAdmin = User::factory()->create();
        $unassignedAdmin->assignRole('admin');
        $this->actingAs($unassignedAdmin)->get("/projects/{$project->id}")->assertForbidden();

        $assignedAdmin = User::factory()->create();
        $assignedAdmin->assignRole('admin');
        $assignedAdmin->projects()->attach($project->id);
        $this->actingAs($assignedAdmin)->get("/projects/{$project->id}")->assertOk();

        $tracer = User::factory()->create();
        $tracer->assignRole('tracer');
        // The role middleware sends other roles away instead of showing the page.
        $this->actingAs($tracer)->get("/projects/{$project->id}")->assertRedirect();
    }

    public function test_validation_errors_come_back_to_the_form(): void
    {
        $this->actingAs($this->superAdmin())
            ->from('/projects/create')
            ->post('/projects', $this->payload(['regions' => []]))
            ->assertRedirect('/projects/create')
            ->assertSessionHasErrors('regions');
    }
}
