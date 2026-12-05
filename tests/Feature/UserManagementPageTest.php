<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UserManagementPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_page_renders_filtered_users_with_roles(): void
    {
        $superAdmin = User::factory()->create(['full_name' => 'Aaa Super']);
        $superAdmin->assignRole('super_admin');

        $sk = User::factory()->create(['full_name' => 'Budi Lapangan', 'username' => 'budi_sk']);
        $sk->assignRole('sk');
        User::factory()->create(['full_name' => 'Citra Lain'])->assignRole('sr');

        $this->actingAs($superAdmin)
            ->get('/admin/users?role=sk')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/Users', false)
                ->has('users.data', 1)
                ->where('users.data.0.username', 'budi_sk')
                ->where('users.data.0.roles', ['sk'])
                ->where('stats.total', 3)
                ->where('filters.role', 'sk')
                ->has('roles')
                ->has('projects')
            );
    }

    public function test_json_endpoint_still_lists_users(): void
    {
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $this->actingAs($superAdmin)
            ->getJson('/admin/api/users-with-roles?search=' . $superAdmin->username)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total', 1);
    }
}
