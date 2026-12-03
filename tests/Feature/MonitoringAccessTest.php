<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * /pulse, /log-viewer and /health expose server metrics, raw logs and
 * health results, so only super admins may open them.
 */
class MonitoringAccessTest extends TestCase
{
    use RefreshDatabase;

    public static function dashboards(): array
    {
        return [
            'pulse' => ['/pulse'],
            'log viewer' => ['/log-viewer'],
            'health' => ['/health'],
        ];
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    #[DataProvider('dashboards')]
    public function test_guest_is_redirected_to_login(string $path): void
    {
        $this->get($path)->assertRedirect(route('login'));
    }

    #[DataProvider('dashboards')]
    public function test_admin_without_super_admin_role_is_forbidden(string $path): void
    {
        $this->actingAs($this->userWithRole('admin'))->get($path)->assertForbidden();
    }

    #[DataProvider('dashboards')]
    public function test_super_admin_can_open_dashboard(string $path): void
    {
        $this->actingAs($this->userWithRole('super_admin'))->get($path)->assertOk();
    }
}
