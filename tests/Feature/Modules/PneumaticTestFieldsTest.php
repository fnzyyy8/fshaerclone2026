<?php

namespace Tests\Feature\Modules;

use App\Models\CalonPelanggan;
use App\Models\Project;
use App\Models\SkData;
use App\Models\User;
use App\Services\ComprehensiveExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// Pneumatic test of an SK / SR (tekanan_uji, holding_time, pneumatic_start_at): required on the web
// form, optional from older app builds, sent to the app for the pneumatic photo stamps, not in Excel.
class PneumaticTestFieldsTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::create(['nama_proyek' => 'Proyek Pneumatic', 'kode_proyek' => 'PNEU']);
        CalonPelanggan::create([
            'project_id' => $this->project->id,
            'reff_id_pelanggan' => '870001',
            'nama_pelanggan' => 'Pelanggan Pneumatic',
            'alamat' => 'Jl. Uji No. 2',
            'rt' => '01',
            'rw' => '02',
            'no_telepon' => '081200000000',
            'kelurahan' => 'Uji',
            'kecamatan' => 'Uji',
            'status' => 'lanjut',
            'progress_status' => 'sk',
            'tanggal_registrasi' => now(),
        ]);
    }

    private function admin(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('admin');
        $user->projects()->attach($this->project->id);

        return $user;
    }

    private function sk(array $overrides = []): array
    {
        return array_merge([
            'reff_id_pelanggan' => '870001',
            'tanggal_instalasi' => now()->toDateString(),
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
        ], $overrides);
    }

    public function test_the_web_form_requires_the_pressure_and_the_holding_time(): void
    {
        $this->actingAs($this->admin())
            ->postJson(route('sk.store'), $this->sk())
            ->assertStatus(422)
            ->assertJsonPath('errors.tekanan_uji.0', 'Tekanan uji wajib diisi.')
            ->assertJsonPath('errors.holding_time.0', 'Holding time wajib diisi.');

        $this->actingAs($this->admin())
            ->postJson(route('sk.store'), $this->sk(['tekanan_uji' => 'dua', 'holding_time' => 1.5]))
            ->assertStatus(422)
            ->assertJsonPath('errors.tekanan_uji.0', 'Tekanan uji harus berupa angka.')
            ->assertJsonPath('errors.holding_time.0', 'Holding time harus berupa angka bulat (menit).');
    }

    public function test_the_web_form_saves_them(): void
    {
        $id = $this->actingAs($this->admin())
            ->postJson(route('sk.store'), $this->sk(['tekanan_uji' => '2.5', 'holding_time' => '15']))
            ->assertCreated()
            ->json('data.id');

        $sk = SkData::findOrFail($id);
        $this->assertSame(2.5, $sk->tekanan_uji);
        $this->assertSame(15, $sk->holding_time);
        $this->assertNull($sk->pneumatic_start_at);
    }

    public function test_older_app_builds_may_leave_them_out(): void
    {
        Sanctum::actingAs($this->admin());

        $this->post('/api/v1/sk', $this->sk(), ['Accept' => 'application/json'])->assertCreated();
    }

    public function test_the_app_saves_the_start_time_and_reads_everything_back(): void
    {
        Sanctum::actingAs($this->admin());
        $fields = ['tekanan_uji' => '2,5', 'holding_time' => '15', 'pneumatic_start_at' => '2026-12-22 09:15:30'];
        // A comma is not a number for Laravel: the app sends a dot.
        $this->post('/api/v1/sk', $this->sk($fields), ['Accept' => 'application/json'])->assertStatus(422);

        $id = $this->post('/api/v1/sk', $this->sk([...$fields, 'tekanan_uji' => '2.5']), ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('data.id');

        $this->getJson("/api/v1/sk/{$id}/detail")
            ->assertOk()
            ->assertJsonPath('data.materials.tekanan_uji', 2.5)
            ->assertJsonPath('data.materials.holding_time', 15)
            ->assertJsonPath('data.pneumatic_start_at', '2026-12-22 09:15:30');

        // An update without the start time keeps it.
        $this->put("/api/v1/sk/{$id}", $this->sk(['tekanan_uji' => '3', 'holding_time' => '20']), ['Accept' => 'application/json'])->assertOk();
        $this->assertSame('2026-12-22 09:15:30', SkData::findOrFail($id)->pneumatic_start_at->format('Y-m-d H:i:s'));
    }

    public function test_validate_reff_sends_the_project_name_for_the_stamp(): void
    {
        $this->actingAs($this->admin())
            ->getJson(route('customers.validate-reff', '870001'))
            ->assertOk()
            ->assertJsonPath('data.nama_proyek', 'Proyek Pneumatic')
            ->assertJsonPath('data.rt', '01')
            ->assertJsonPath('data.rw', '02');
    }

    public function test_they_are_not_in_the_excel_report(): void
    {
        $this->actingAs($this->admin())
            ->postJson(route('sk.store'), $this->sk(['tekanan_uji' => 2.5, 'holding_time' => 15]))
            ->assertCreated();

        $table = app(ComprehensiveExportService::class)->table(CalonPelanggan::with('skData')->get(), photoLinks: false);
        $headers = implode('|', $table['headings']);
        $this->assertStringNotContainsString('2.5', implode('|', $table['rows'][0]));
        $this->assertStringNotContainsStringIgnoringCase('tekanan uji', $headers);
        $this->assertStringNotContainsStringIgnoringCase('holding', $headers);
    }
}
