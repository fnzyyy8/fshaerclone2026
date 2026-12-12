<?php

namespace Tests\Feature\Auth;

use App\Models\CalonPelanggan;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PasswordConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_based_modules_and_notifications_work(): void
    {
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $skUser = User::factory()->create();
        $skUser->assignRole('sk');

        // Super admin can access core modules
        foreach ([
            '/dashboard',
            '/customers',
            '/sk',
            '/sr',
            '/gas-in',
            // '/jalur', // JALUR DINONAKTIFKAN
            // '/jalur/dashboard',
            // '/hse/daily-reports', // HSE DINONAKTIFKAN
            '/reports',
            '/admin/users',
            '/notifications',
        ] as $uri) {
            $this->actingAs($superAdmin)->get($uri)->assertOk();
        }

        // SK user cannot access admin users page (redirects on web, 403 on JSON)
        $this->actingAs($skUser)->getJson('/admin/users')->assertForbidden();

        // Customer registration notification targets admin/super_admin/tracer without array conversion error
        $customer = CalonPelanggan::create([
            'reff_id_pelanggan' => '00999001',
            'nama_pelanggan' => 'Pelanggan Uji',
            'alamat' => 'Jl. Uji No. 1',
            'no_telepon' => '081234567890',
            'status' => 'pending',
            'progress_status' => 'validasi',
            'jenis_pelanggan' => 'pengembangan',
        ]);

        $sent = app(NotificationService::class)->notifyNewCustomerRegistration($customer);
        $this->assertSame(1, $sent);
    }
}
