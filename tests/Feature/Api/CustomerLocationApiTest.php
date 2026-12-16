<?php

namespace Tests\Feature\Api;

use App\Models\CalonPelanggan;
use App\Models\Notification;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** PUT /api/v1/customers/{reff}/location: the SK / SR / Gas In officer saves the GPS position. */
class CustomerLocationApiTest extends TestCase
{
    use RefreshDatabase;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();

        $project = Project::create(['nama_proyek' => 'Proyek A', 'kode_proyek' => 'A-01']);
        CalonPelanggan::create([
            'project_id' => $project->id,
            'reff_id_pelanggan' => '330101',
            'nama_pelanggan' => 'Budi',
            'alamat' => 'Jl. Uji',
            'no_telepon' => '081234567890',
            'status' => 'lanjut',
            'progress_status' => 'sk',
            'tanggal_registrasi' => now(),
        ]);

        $this->officer = User::factory()->create(['is_active' => true]);
        $this->officer->assignRole('sk');
        $project->users()->attach($this->officer);
    }

    public function test_an_officer_saves_the_gps_position(): void
    {
        Sanctum::actingAs($this->officer);

        $this->putJson('/api/v1/customers/330101/location', ['latitude' => -7.7956, 'longitude' => 110.3695])
            ->assertOk()
            ->assertJsonPath('data.coordinate_source', 'gps');

        $customer = CalonPelanggan::withoutGlobalScopes()->find('330101');
        $this->assertEqualsWithDelta(-7.7956, (float) $customer->latitude, 1e-6);
        $this->assertEqualsWithDelta(110.3695, (float) $customer->longitude, 1e-6);
        $this->assertNotNull($customer->coordinate_updated_at);
    }

    public function test_an_invalid_position_is_refused(): void
    {
        Sanctum::actingAs($this->officer);

        $this->putJson('/api/v1/customers/330101/location', ['latitude' => 120, 'longitude' => 110])
            ->assertStatus(422);
    }

    public function test_a_customer_of_another_project_is_not_found(): void
    {
        $other = Project::create(['nama_proyek' => 'Proyek B', 'kode_proyek' => 'B-01']);
        CalonPelanggan::withoutGlobalScopes()->where('reff_id_pelanggan', '330101')->update(['project_id' => $other->id]);
        Sanctum::actingAs($this->officer);

        $this->putJson('/api/v1/customers/330101/location', ['latitude' => -7.7, 'longitude' => 110.3])
            ->assertNotFound();
    }

    public function test_any_account_of_the_project_may_move_it_and_admins_are_notified(): void
    {
        CalonPelanggan::withoutGlobalScopes()->where('reff_id_pelanggan', '330101')
            ->update(['latitude' => -7.7956, 'longitude' => 110.3695]);
        // Admins are notified for the customers of their own projects (NotificationService::getUsersByRoles).
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $admin->projects()->attach(Project::where('kode_proyek', 'A-01')->value('id'));
        $this->officer->syncRoles(['customer_inputer']);
        Sanctum::actingAs($this->officer);

        // ~2.2 km north.
        $this->putJson('/api/v1/customers/330101/location', ['latitude' => -7.7756, 'longitude' => 110.3695])
            ->assertOk();

        $note = Notification::where('user_id', $admin->id)->where('type', 'customer_location_updated')->first();
        $this->assertNotNull($note);
        $this->assertSame('high', $note->priority);
        $this->assertStringContainsString('2,2 km', $note->message);
        $this->assertFalse(Notification::where('user_id', $this->officer->id)->exists());
    }
}
