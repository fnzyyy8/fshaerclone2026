<?php

namespace Tests\Feature\Modules;

use App\Models\CalonPelanggan;
use App\Models\Project;
use App\Models\SkData;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The officer ("Nama Petugas", created_by) of an SK / SR / Gas In record
 * (ModuleOfficerService): the account that creates it, never another account named by
 * the form, except for a super admin, who may pick an account of the customer's project.
 */
class ModuleOfficerTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private Project $otherProject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::create(['nama_proyek' => 'Proyek Petugas', 'kode_proyek' => 'OFF-001']);
        $this->otherProject = Project::create(['nama_proyek' => 'Proyek Lain', 'kode_proyek' => 'OFF-002']);

        CalonPelanggan::create([
            'project_id' => $this->project->id,
            'reff_id_pelanggan' => '960001',
            'nama_pelanggan' => 'Pelanggan 960001',
            'alamat' => 'Jl. Uji No. 1',
            'no_telepon' => '081200000000',
            'kelurahan' => 'Uji',
            'kecamatan' => 'Uji',
            'status' => 'lanjut',
            'progress_status' => 'sk',
            'tanggal_registrasi' => now(),
        ]);
    }

    private function account(string $username, string $role, ?Project $project): User
    {
        $user = User::factory()->create(['username' => $username, 'is_active' => true]);
        $user->assignRole($role);
        if ($project) {
            $user->projects()->attach($project->id);
        }

        return $user;
    }

    /** @return array<string, int|string> */
    private function payload(array $extra = []): array
    {
        return [
            'reff_id_pelanggan' => '960001',
            'tanggal_instalasi' => now()->toDateString(),
            'isometric_source' => 'gambar',
            'panjang_pipa_gl_medium_m' => 5,
            'qty_elbow_1_2_galvanis' => 1,
            'qty_sockdraft_galvanis_1_2' => 1,
            'qty_ball_valve_1_2' => 1,
            'qty_nipel_selang_1_2' => 1,
            'qty_elbow_reduce_3_4_1_2' => 1,
            'qty_long_elbow_3_4_male_female' => 1,
            'qty_klem_pipa_1_2' => 1,
            'qty_double_nipple_1_2' => 1,
            'qty_seal_tape' => 1,
            'tekanan_uji' => 2.5,
            'holding_time' => 15,
            ...$extra,
        ];
    }

    public function test_a_field_account_is_always_the_officer_of_what_it_creates_and_edits(): void
    {
        $officer = $this->account('petugas_sk', 'sk', $this->project);
        $colleague = $this->account('rekan_sk', 'sk', $this->project);

        $id = $this->actingAs($officer)->postJson(route('sk.store'), $this->payload(['created_by' => $colleague->id]))
            ->assertCreated()
            ->json('data.id');
        $this->assertSame($officer->id, SkData::find($id)->created_by);

        $this->actingAs($officer)->putJson(route('sk.update', $id), $this->payload(['created_by' => $colleague->id]))->assertOk();
        $this->assertSame($officer->id, SkData::find($id)->created_by);
    }

    public function test_a_super_admin_may_pick_only_an_account_of_the_customers_project(): void
    {
        $super = $this->account('super_petugas', 'super_admin', null);
        $officer = $this->account('petugas_sk', 'sk', $this->project);
        $outsider = $this->account('luar_sk', 'sk', $this->otherProject);

        $this->actingAs($super)->postJson(route('sk.store'), $this->payload(['created_by' => $outsider->id]))
            ->assertStatus(422)
            ->assertJsonPath('errors.created_by.0', 'Akun petugas harus terhubung ke proyek pelanggan ini.');

        $id = $this->actingAs($super)->postJson(route('sk.store'), $this->payload(['created_by' => $officer->id]))
            ->assertCreated()
            ->json('data.id');
        $this->assertSame($officer->id, SkData::find($id)->created_by);

        $this->actingAs($super)->putJson(route('sk.update', $id), $this->payload(['created_by' => $outsider->id]))
            ->assertStatus(422);
        $this->assertSame($officer->id, SkData::find($id)->created_by);
    }

    public function test_a_super_admin_without_a_choice_is_the_officer(): void
    {
        $super = $this->account('super_petugas', 'super_admin', null);

        $id = $this->actingAs($super)->postJson(route('sk.store'), $this->payload())->assertCreated()->json('data.id');

        $this->assertSame($super->id, SkData::find($id)->created_by);
    }

    public function test_validate_reff_lists_the_super_admin_and_the_project_accounts_only_for_a_super_admin(): void
    {
        $super = $this->account('super_petugas', 'super_admin', null);
        $officer = $this->account('petugas_sk', 'sk', $this->project);
        $this->account('luar_sk', 'sk', $this->otherProject);

        $this->actingAs($super)->getJson(route('customers.validate-reff', '960001'))
            ->assertOk()
            ->assertJsonCount(2, 'data.officers')
            ->assertJsonPath('data.officers.0.id', $super->id)
            ->assertJsonPath('data.officers.1.id', $officer->id);

        $this->actingAs($officer)->getJson(route('customers.validate-reff', '960001'))
            ->assertOk()
            ->assertJsonPath('data.officers', null);
    }
}
