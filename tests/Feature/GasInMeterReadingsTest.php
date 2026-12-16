<?php

namespace Tests\Feature;

use App\Models\CalonPelanggan;
use App\Models\GasInData;
use App\Models\Project;
use App\Models\User;
use App\Support\BaTemplates\BaPlaceholders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Gas In in the app: the edit endpoints work with the {gasIn} route binding, and the optional
 * meter readings (awal kalibrasi, stand meter awal, tekanan, suhu) are saved and read back.
 */
class GasInMeterReadingsTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::create(['nama_proyek' => 'Proyek Uji', 'kode_proyek' => 'GIM-001']);
    }

    private function customer(string $reff): void
    {
        CalonPelanggan::create([
            'project_id' => $this->project->id,
            'reff_id_pelanggan' => $reff,
            'nama_pelanggan' => 'Pelanggan Uji',
            'alamat' => 'Jl. Uji No. 1',
            'no_telepon' => '081200000000',
            'status' => 'lanjut',
            'progress_status' => 'gas_in',
            'tanggal_registrasi' => now(),
            'validated_at' => now(),
        ]);
    }

    private function officer(): User
    {
        $user = User::factory()->create(['username' => 'gas_in_officer', 'is_active' => true]);
        $user->assignRole('gas_in');
        $user->projects()->attach($this->project->id);

        return $user;
    }

    public function test_the_app_reads_and_updates_a_gas_in_with_its_meter_readings(): void
    {
        $this->customer('990001');
        $officer = $this->officer();
        $gasIn = GasInData::create(['reff_id_pelanggan' => '990001', 'tanggal_gas_in' => '2026-12-01', 'status' => 'draft', 'created_by' => $officer->id]);
        Sanctum::actingAs($officer);

        // {gasIn} arrives as a bound GasInData model: the detail used to fail with "could not be converted to int".
        $this->getJson("/api/v1/gas-in/{$gasIn->id}/detail")
            ->assertOk()
            ->assertJsonPath('data.id', $gasIn->id)
            ->assertJsonPath('data.materials.awal_kalibrasi', null);

        $this->putJson("/api/v1/gas-in/{$gasIn->id}", [
            'tanggal_gas_in' => '2026-12-02',
            'awal_kalibrasi' => '2026-11',
            'stand_meter_awal' => '12.345',
            'tekanan' => '21.5',
            'suhu' => '28',
        ])->assertOk()->assertJsonPath('success', true);

        $this->getJson("/api/v1/gas-in/{$gasIn->id}/detail")
            ->assertOk()
            ->assertJsonPath('data.materials.awal_kalibrasi', '2026-11')
            ->assertJsonPath('data.materials.stand_meter_awal', '12.345')
            ->assertJsonPath('data.materials.tekanan', '21.50')
            ->assertJsonPath('data.materials.suhu', '28.00');

        // Empty values clear them again (all optional).
        $this->putJson("/api/v1/gas-in/{$gasIn->id}", ['tanggal_gas_in' => '2026-12-02', 'awal_kalibrasi' => '', 'suhu' => ''])->assertOk();
        $this->assertNull($gasIn->fresh()->awal_kalibrasi);
        $this->assertNull($gasIn->fresh()->suhu);
    }

    public function test_store_saves_the_readings_and_refuses_bad_values(): void
    {
        $this->customer('990002');
        $this->customer('990003');
        Sanctum::actingAs($this->officer());

        $this->postJson('/api/v1/gas-in', [
            'reff_id_pelanggan' => '990002',
            'tanggal_gas_in' => '2026-12-01',
            'awal_kalibrasi' => '12/2026',
            'tekanan' => 'abc',
        ])->assertStatus(422)->assertJsonValidationErrors(['awal_kalibrasi', 'tekanan'], 'errors');

        $this->postJson('/api/v1/gas-in', ['reff_id_pelanggan' => '990003', 'tanggal_gas_in' => '2026-12-01', 'awal_kalibrasi' => '2026-12', 'stand_meter_awal' => '5'])
            ->assertCreated();

        $gasIn = GasInData::where('reff_id_pelanggan', '990003')->sole();
        $this->assertSame('2026-12', $gasIn->awal_kalibrasi);
        $this->assertSame('Desember 2026', $gasIn->awal_kalibrasi_label);
        $this->assertSame('Desember 2026', BaPlaceholders::format('2026-12'));
        $this->assertSame('Desember', BaPlaceholders::format('2026-12', 'bulan'));
    }
}
