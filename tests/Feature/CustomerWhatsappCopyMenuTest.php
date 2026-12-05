<?php

namespace Tests\Feature;

use App\Models\CalonPelanggan;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CustomerWhatsappCopyMenuTest extends TestCase
{
    use RefreshDatabase;

    private ?Project $project = null;

    /** Customers are scoped to the user's projects, so both share one. */
    private function project(): Project
    {
        return $this->project ??= Project::create([
            'nama_proyek' => 'Proyek Uji',
            'kode_proyek' => 'WA-001',
        ]);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        $user->projects()->attach($this->project()->id);

        return $user;
    }

    private function createSampleCustomer(): CalonPelanggan
    {
        return CalonPelanggan::create([
            'project_id' => $this->project()->id,
            'reff_id_pelanggan' => '495839',
            'nama_pelanggan' => 'Bonggal Budi Mangasi S',
            'alamat' => 'Menteng Bintaro Jl. Palem Blok FB1 No. 4',
            'no_telepon' => '0816103310',
            'rt' => '2',
            'rw' => '12',
            'kelurahan' => 'Bintaro',
            'kecamatan' => 'Pondok Aren',
            'status' => 'lanjut',
            'progress_status' => 'sk',
            'latitude' => -6.275790,
            'longitude' => 106.728512,
            'tanggal_registrasi' => now(),
        ]);
    }

    public function test_customer_inputer_sees_whatsapp_copy_menu_on_index_and_show(): void
    {
        $user = $this->userWithRole('customer_inputer');

        $customer = $this->createSampleCustomer();

        $this->actingAs($user)
            ->get(route('customers.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('customers/Index', false)->where('can.copyWhatsapp', true));

        // The detail page sends what the WhatsApp message needs.
        $this->actingAs($user)
            ->get(route('customers.show', $customer->reff_id_pelanggan))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('customers/Show', false)
                ->where('can.copyWhatsapp', true)
                ->where('customer.nama_pelanggan', 'Bonggal Budi Mangasi S')
                ->where('customer.kecamatan', 'Pondok Aren')
            );
    }

    public function test_non_customer_inputer_does_not_see_whatsapp_copy_menu(): void
    {
        $user = $this->userWithRole('sk');

        $customer = $this->createSampleCustomer();

        $this->actingAs($user)
            ->get(route('customers.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('can.copyWhatsapp', false));

        $this->actingAs($user)
            ->get(route('customers.show', $customer->reff_id_pelanggan))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('can.copyWhatsapp', false));
    }
}
