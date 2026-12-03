<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModuleSelectorRedirectTest extends TestCase
{
    use RefreshDatabase;

    private array $createdSignatureFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->createdSignatureFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }

        parent::tearDown();
    }

    private function attachDummySignature(User $user): void
    {
        $relativePath = "user_signatures/test_sig_{$user->id}_" . uniqid() . '.png';
        $absolutePath = storage_path('app/' . $relativePath);

        if (!is_dir(dirname($absolutePath))) {
            mkdir(dirname($absolutePath), 0775, true);
        }

        file_put_contents($absolutePath, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
        $this->createdSignatureFiles[] = $absolutePath;

        $user->forceFill([
            'signature_path'       => $relativePath,
            'signature_updated_at' => now(),
        ])->save();
    }

    public function test_capel_to_gas_in_roles_without_signature_redirect_to_signature_setup(): void
    {
        foreach (['customer_inputer', 'sk', 'sr', 'gas_in'] as $role) {
            $user = User::factory()->create();
            $user->assignRole($role);

            $response = $this->postJson('/login', [
                'username' => $user->username,
                'password' => 'password',
            ]);

            $response
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('redirect', '/setup-tanda-tangan');

            $this->actingAs($user)
                ->get('/pilih-modul')
                ->assertRedirect('/setup-tanda-tangan');

            $this->actingAs($user)
                ->get('/setup-tanda-tangan')
                ->assertOk()
                ->assertSee('Tambahkan Tanda Tangan Anda')
                ->assertSee('Nanti dulu');

            // Clicking "Nanti dulu" skips signature setup for current session
            $this->actingAs($user)
                ->post('/setup-tanda-tangan/skip')
                ->assertRedirect('/pilih-modul');

            $this->actingAs($user)
                ->get('/pilih-modul')
                ->assertOk();

            $this->post('/logout');
        }
    }

    public function test_jalur_role_without_signature_goes_directly_to_module_selector(): void
    {
        $user = User::factory()->create();
        $user->assignRole('jalur');

        $this->postJson('/login', [
            'username' => $user->username,
            'password' => 'password',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('redirect', '/pilih-modul');

        $this->actingAs($user)
            ->get('/pilih-modul')
            ->assertOk();

        $this->actingAs($user)
            ->get('/setup-tanda-tangan')
            ->assertRedirect('/pilih-modul');
    }

    public function test_field_module_roles_with_signature_redirect_to_module_selector_on_login(): void
    {
        foreach (['customer_inputer', 'sk', 'sr', 'gas_in', 'jalur'] as $role) {
            $user = User::factory()->create();
            $user->assignRole($role);
            $this->attachDummySignature($user);

            $response = $this->postJson('/login', [
                'username' => $user->username,
                'password' => 'password',
            ]);

            $response
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('redirect', '/pilih-modul');

            $this->actingAs($user)
                ->get('/setup-tanda-tangan')
                ->assertRedirect('/pilih-modul');

            $this->post('/logout');
        }
    }

    public function test_customer_inputer_sees_only_calon_pelanggan_create_button(): void
    {
        $user = User::factory()->create();
        $user->assignRole('customer_inputer');
        $this->attachDummySignature($user);

        $response = $this->actingAs($user)->get('/pilih-modul');

        $response
            ->assertOk()
            ->assertSee(route('customers.create'), false)
            ->assertSee('Buat Data Calon Pelanggan')
            ->assertDontSee(route('sk.create'), false)
            ->assertDontSee(route('sr.create'), false)
            ->assertDontSee(route('gas-in.create'), false)
            ->assertDontSee(route('jalur.lowering.create'), false)
            ->assertDontSee(route('jalur.joint.create'), false);
    }

    public function test_multi_role_sr_and_gas_in_sees_only_sr_and_gas_in_create_buttons(): void
    {
        $user = User::factory()->create();
        $user->syncRoles(['sr', 'gas_in']);
        $this->attachDummySignature($user);

        $response = $this->actingAs($user)->get('/pilih-modul');

        $response
            ->assertOk()
            ->assertSee(route('sr.create'), false)
            ->assertSee(route('gas-in.create'), false)
            ->assertDontSee(route('customers.create'), false)
            ->assertDontSee(route('sk.create'), false)
            ->assertDontSee(route('jalur.lowering.create'), false)
            ->assertDontSee(route('jalur.joint.create'), false);
    }

    public function test_jalur_role_sees_only_jalur_create_buttons(): void
    {
        $user = User::factory()->create();
        $user->assignRole('jalur');
        $this->attachDummySignature($user);

        $response = $this->actingAs($user)->get('/pilih-modul');

        $response
            ->assertOk()
            ->assertSee(route('jalur.lowering.create'), false)
            ->assertSee(route('jalur.joint.create'), false)
            ->assertSee(route('jalur.clusters.create'), false)
            ->assertSee(route('jalur.line-numbers.create'), false)
            ->assertSee(route('jalur.joint-numbers.create'), false)
            ->assertDontSee(route('customers.create'), false)
            ->assertDontSee(route('sk.create'), false)
            ->assertDontSee(route('sr.create'), false)
            ->assertDontSee(route('gas-in.create'), false);
    }

    public function test_admin_and_cgp_keep_existing_login_redirects(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->postJson('/login', [
            'username' => $admin->username,
            'password' => 'password',
        ])->assertOk()->assertJsonPath('redirect', '/dashboard');

        $this->post('/logout');

        $cgp = User::factory()->create();
        $cgp->assignRole('cgp');

        $this->postJson('/login', [
            'username' => $cgp->username,
            'password' => 'password',
        ])->assertOk()->assertJsonPath('redirect', '/approvals/cgp');
    }
}
