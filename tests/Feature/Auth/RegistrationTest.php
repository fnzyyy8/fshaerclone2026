<?php

namespace Tests\Feature\Auth;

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

        $response = $this->actingAs($admin)->postJson('/admin/api/users', [
            'username' => 'new_officer',
            'email' => 'officer@aergas.local',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'name' => 'Officer',
            'full_name' => 'Field Officer',
            'roles' => ['sk', 'sr'],
            'is_active' => true,
        ]);

        $response->assertCreated()->assertJsonPath('success', true);
        $created = User::where('username', 'new_officer')->firstOrFail();
        $this->assertEqualsCanonicalizing(['sk', 'sr'], $created->getAllActiveRoles());
    }
}
