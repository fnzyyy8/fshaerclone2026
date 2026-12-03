<?php

namespace Tests\Feature\Auth;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_registration_is_disabled(): void
    {
        $this->get('/register')->assertNotFound();
    }

    public function test_admin_can_create_user_with_roles(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $project = Project::create([
            'nama_proyek' => 'Proyek Uji',
            'kode_proyek' => 'TEST-001',
        ]);

        $response = $this->actingAs($admin)->postJson('/admin/api/users', [
            'username' => 'new_officer',
            'email' => 'officer@aergas.local',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'name' => 'Officer',
            'full_name' => 'Field Officer',
            'roles' => ['sk', 'sr'],
            'project_ids' => [$project->id],
            'is_active' => true,
        ]);

        $response->assertCreated()->assertJsonPath('success', true);
        $created = User::where('username', 'new_officer')->firstOrFail();
        $this->assertEqualsCanonicalizing(['sk', 'sr'], $created->getAllActiveRoles());
        $this->assertEquals([$project->id], $created->projects()->pluck('projects.id')->all());
    }

    public function test_admin_cannot_create_non_super_admin_user_without_project(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $this->actingAs($admin)->postJson('/admin/api/users', [
            'username' => 'no_project',
            'email' => 'noproject@aergas.local',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'name' => 'No Project',
            'full_name' => 'No Project Officer',
            'roles' => ['sk'],
            'is_active' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('project_ids');

        $this->assertDatabaseMissing('users', ['username' => 'no_project']);
    }
}
