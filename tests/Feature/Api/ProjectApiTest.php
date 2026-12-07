<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** /api/v1/projects cases not covered by MobileApiTest: stale edits, region access, response shape. */
class ProjectApiTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    private function project(string $code = 'PRJ-001'): Project
    {
        $project = Project::create(['nama_proyek' => 'Proyek '.$code, 'kode_proyek' => $code]);
        $project->regions()->create([
            'provinsi' => 'DI Yogyakarta', 'kota_kabupaten' => 'Sleman', 'kecamatan' => 'Depok', 'kelurahan' => 'Caturtunggal',
        ]);

        return $project;
    }

    private function editPayload(array $overrides = []): array
    {
        return array_merge([
            'nama_proyek' => 'Nama Baru',
            'kode_proyek' => 'PRJ-001',
            'regions' => [
                ['provinsi' => 'DI Yogyakarta', 'kota_kabupaten' => 'Sleman', 'kecamatan' => 'Depok', 'kelurahan' => 'Caturtunggal'],
            ],
        ], $overrides);
    }

    public function test_edit_with_a_stale_updated_at_is_refused_with_409(): void
    {
        $project = $this->project();
        Sanctum::actingAs($this->userWithRole('super_admin'));

        $this->putJson("/api/v1/projects/{$project->id}", $this->editPayload([
            'expected_updated_at' => $project->updated_at->copy()->subMinute()->toIso8601String(),
        ]))
            ->assertStatus(409)
            ->assertJsonPath('success', false);
        $this->assertSame('Proyek PRJ-001', $project->fresh()->nama_proyek);

        $this->putJson("/api/v1/projects/{$project->id}", $this->editPayload([
            'expected_updated_at' => $project->updated_at->toIso8601String(),
        ]))
            ->assertOk()
            ->assertJsonPath('message', 'Proyek "Nama Baru" berhasil diperbarui.')
            ->assertJsonPath('data.nama_proyek', 'Nama Baru');
    }

    public function test_region_tree_only_for_users_of_the_project(): void
    {
        $project = $this->project();
        $member = $this->userWithRole('sk');
        $member->projects()->attach($project->id);

        Sanctum::actingAs($member);
        $this->getJson("/api/v1/projects/{$project->id}/regions")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data']);

        Sanctum::actingAs($this->userWithRole('sr'));
        $this->getJson("/api/v1/projects/{$project->id}/regions")
            ->assertForbidden()
            ->assertExactJson(['success' => false, 'message' => 'Akses proyek ditolak.']);
    }

    public function test_list_shows_only_accessible_projects_in_the_standard_shape(): void
    {
        $mine = $this->project('PRJ-001');
        $this->project('PRJ-002');
        $user = $this->userWithRole('customer_inputer');
        $user->projects()->attach($mine->id);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/projects')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.kode_proyek', 'PRJ-001')
            ->assertJsonPath('data.0.has_padukuhan_detail', false);
    }

    public function test_logout_answers_in_the_standard_shape(): void
    {
        $user = $this->userWithRole('sk');
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertExactJson(['success' => true, 'message' => 'Logout berhasil', 'data' => null]);
    }
}
