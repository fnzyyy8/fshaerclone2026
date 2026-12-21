<?php

namespace Tests\Feature;

use App\Models\CalonPelanggan;
use App\Models\Project;
use App\Models\SrData;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The operator's name on the SR material form: required on web, optional for the mobile API. */
class SrOperatorTest extends TestCase
{
    use RefreshDatabase;

    private SrData $sr;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $project = Project::create(['nama_proyek' => 'Proyek Uji', 'kode_proyek' => 'SR-OP']);
        CalonPelanggan::create([
            'project_id' => $project->id,
            'reff_id_pelanggan' => '970001',
            'nama_pelanggan' => 'Pelanggan Uji',
            'alamat' => 'Jl. Uji',
            'no_telepon' => '081200000000',
            'status' => 'lanjut',
            'progress_status' => 'sr',
            'tanggal_registrasi' => now(),
            'validated_at' => now(),
        ]);
        $this->sr = SrData::create(['reff_id_pelanggan' => '970001', 'tanggal_pemasangan' => now()->toDateString(), 'status' => 'draft']);
        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');
        $this->admin->projects()->attach($project->id);
    }

    /** @return array<string, mixed> every material field filled */
    private function materials(): array
    {
        $rules = array_filter($this->sr->getMaterialValidationRules(), fn ($rule) => str_starts_with((string) $rule, 'required'));

        return ['tanggal_pemasangan' => now()->toDateString(), 'tekanan_uji' => 2.5, 'holding_time' => 15, ...array_map(fn () => 1, $rules)];
    }

    public function test_web_update_requires_the_operator_name(): void
    {
        $this->actingAs($this->admin)
            ->putJson("/sr/{$this->sr->id}", $this->materials())
            ->assertStatus(422)
            ->assertJsonPath('errors.nama_operator.0', 'Nama operator wajib diisi.');
    }

    public function test_web_update_saves_the_operator_name(): void
    {
        $this->actingAs($this->admin)
            ->putJson("/sr/{$this->sr->id}", [...$this->materials(), 'nama_operator' => 'Slamet Riyadi'])
            ->assertOk();

        $this->assertSame('Slamet Riyadi', $this->sr->refresh()->nama_operator);
    }

    public function test_the_mobile_api_may_still_save_without_it(): void
    {
        $this->actingAs($this->admin)
            ->putJson("/api/v1/sr/{$this->sr->id}", $this->materials())
            ->assertOk();
    }

    public function test_the_edit_page_sends_the_operator_name(): void
    {
        $this->sr->update(['nama_operator' => 'Slamet Riyadi']);

        $this->actingAs($this->admin)
            ->get("/sr/{$this->sr->id}/edit")
            ->assertInertia(fn ($page) => $page->where('record.values.nama_operator', 'Slamet Riyadi'));
    }
}
