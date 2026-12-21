<?php

namespace Tests\Feature\Modules;

use App\Models\BaSignature;
use App\Models\CalonPelanggan;
use App\Models\Project;
use App\Models\ProjectConversionItem;
use App\Models\SkConversionValue;
use App\Models\SkData;
use App\Models\User;
use App\Services\ComprehensiveExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// Counts of the project's conversion appliances on an SK: konversi[kode] of store / update
// (web form and the mobile app; a request without konversi keeps them), the SK pages and the Excel report.
class SkConversionTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private ProjectConversionItem $kompor;

    private ProjectConversionItem $heater;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::create(['nama_proyek' => 'Proyek Konversi', 'kode_proyek' => 'KONV-SK']);
        $this->kompor = $this->project->conversionItems()->create(['kode' => 'kompor', 'nama' => 'Kompor', 'satuan' => 'tungku', 'urutan' => 0]);
        $this->heater = $this->project->conversionItems()->create(['kode' => 'water_heater', 'nama' => 'Water Heater', 'urutan' => 1]);
    }

    private function customer(string $reff = '880001'): void
    {
        CalonPelanggan::create([
            'project_id' => $this->project->id,
            'reff_id_pelanggan' => $reff,
            'nama_pelanggan' => "Pelanggan {$reff}",
            'alamat' => 'Jl. Uji No. 1',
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

    private function base(array $overrides = []): array
    {
        return array_merge([
            'reff_id_pelanggan' => '880001',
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
            'tekanan_uji' => 2.5,
            'holding_time' => 15,
        ], $overrides);
    }

    private function counts(int $skId): array
    {
        return SkConversionValue::where('sk_data_id', $skId)->with('item')->get()
            ->mapWithKeys(fn (SkConversionValue $v) => [$v->item->kode => $v->jumlah])->sortKeys()->all();
    }

    public function test_validate_reff_sends_the_active_items_of_the_customers_project(): void
    {
        $this->customer();
        $this->project->conversionItems()->create(['kode' => 'oven', 'nama' => 'Oven', 'is_active' => false]);

        $this->actingAs($this->admin())->getJson(route('customers.validate-reff', '880001'))
            ->assertOk()
            ->assertJsonPath('data.conversion_items', [
                ['kode' => 'kompor', 'nama' => 'Kompor', 'satuan' => 'tungku', 'jumlah' => null],
                ['kode' => 'water_heater', 'nama' => 'Water Heater', 'satuan' => 'unit', 'jumlah' => null],
            ]);
    }

    public function test_store_saves_the_filled_counts(): void
    {
        $this->customer();

        $id = $this->actingAs($this->admin())
            ->postJson(route('sk.store'), $this->base(['konversi' => ['kompor' => 2, 'water_heater' => null]]))
            ->assertCreated()
            ->json('data.id');

        $this->assertSame(['kompor' => 2], $this->counts($id));
    }

    public function test_counts_must_be_whole_numbers_from_0_to_100(): void
    {
        $this->customer();

        $this->actingAs($this->admin())
            ->postJson(route('sk.store'), $this->base(['konversi' => ['kompor' => 101, 'water_heater' => 'dua']]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['konversi.kompor', 'konversi.water_heater'], 'errors');

        $this->assertSame(0, SkData::count());
    }

    public function test_update_replaces_the_set_and_a_request_without_konversi_keeps_it(): void
    {
        $this->customer();
        $admin = $this->admin();
        $id = $this->actingAs($admin)
            ->postJson(route('sk.store'), $this->base(['konversi' => ['kompor' => 2, 'water_heater' => 1]]))
            ->json('data.id');

        // The mobile app sends no konversi: the counts stay.
        $this->actingAs($admin)->putJson(route('sk.update', $id), $this->base())->assertOk();
        $this->assertSame(['kompor' => 2, 'water_heater' => 1], $this->counts($id));

        // An empty input clears the count.
        $this->actingAs($admin)->putJson(route('sk.update', $id), $this->base(['konversi' => ['kompor' => 3, 'water_heater' => null]]))->assertOk();
        $this->assertSame(['kompor' => 3], $this->counts($id));
    }

    public function test_update_is_refused_once_the_ba_sk_is_signed(): void
    {
        $this->customer();
        $admin = $this->admin();
        $id = $this->actingAs($admin)->postJson(route('sk.store'), $this->base(['konversi' => ['kompor' => 2]]))->json('data.id');
        @mkdir(storage_path('app/signatures/880001'), 0755, true);
        file_put_contents(storage_path('app/signatures/880001/ba_sk.png'), 'png');
        BaSignature::create([
            'reff_id_pelanggan' => '880001', 'ba_type' => BaSignature::BA_SK, 'signer_role' => BaSignature::ROLE_PELANGGAN,
            'signature_path' => 'signatures/880001/ba_sk.png', 'signed_at' => now(), 'signed_by_user_id' => $admin->id,
        ]);

        try {
            $this->actingAs($admin)->putJson(route('sk.update', $id), $this->base(['konversi' => ['kompor' => 5]]))->assertStatus(422);
            $this->assertSame(['kompor' => 2], $this->counts($id));
        } finally {
            @unlink(storage_path('app/signatures/880001/ba_sk.png'));
            @rmdir(storage_path('app/signatures/880001'));
        }
    }

    public function test_edit_and_detail_pages_show_the_counts(): void
    {
        $this->customer();
        $admin = $this->admin();
        $id = $this->actingAs($admin)->postJson(route('sk.store'), $this->base(['konversi' => ['water_heater' => 1]]))->json('data.id');

        $this->actingAs($admin)->get(route('sk.edit', $id))->assertInertia(fn (Assert $page) => $page
            ->has('conversion_items', 2)
            ->where('conversion_items.0.jumlah', null)
            ->where('conversion_items.1.kode', 'water_heater')
            ->where('conversion_items.1.jumlah', 1));

        $this->actingAs($admin)->get(route('sk.show', $id))->assertInertia(fn (Assert $page) => $page
            ->where('record.conversions', [['label' => 'Water Heater', 'value' => 1, 'unit' => 'unit']]));
    }

    public function test_a_deactivated_item_stays_on_an_sk_that_counted_it(): void
    {
        $this->customer();
        $admin = $this->admin();
        $id = $this->actingAs($admin)->postJson(route('sk.store'), $this->base(['konversi' => ['kompor' => 2]]))->json('data.id');
        $this->kompor->update(['is_active' => false]);

        $this->actingAs($admin)->get(route('sk.edit', $id))->assertInertia(fn (Assert $page) => $page
            ->has('conversion_items', 2)
            ->where('conversion_items.0.kode', 'kompor')
            ->where('conversion_items.0.jumlah', 2));
    }

    public function test_the_excel_report_adds_one_column_per_item_at_the_end(): void
    {
        $this->customer();
        $this->customer('880002');
        $id = $this->actingAs($this->admin())->postJson(route('sk.store'), $this->base(['konversi' => ['kompor' => 2, 'water_heater' => 1]]))->json('data.id');

        $customers = CalonPelanggan::with('skData')->orderBy('reff_id_pelanggan')->get();
        $table = app(ComprehensiveExportService::class)->table($customers, photoLinks: false);

        $this->assertSame(['SK Konversi - Kompor (tungku)', 'SK Konversi - Water Heater (unit)'], array_slice($table['headings'], -2));
        $this->assertSame(['2', '1'], array_slice($table['rows'][0], -2));
        $this->assertSame(['', ''], array_slice($table['rows'][1], -2));
        $this->assertNotNull($id);
    }

    public function test_the_app_gets_the_items_with_counts_and_saves_them_as_form_data(): void
    {
        $this->customer();
        $admin = $this->admin();
        Sanctum::actingAs($admin);
        // The app sends form data: konversi[kode] keys, '' for an empty input.
        $id = $this->post('/api/v1/sk', $this->base(['konversi' => ['kompor' => '2', 'water_heater' => '']]), ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('data.id');
        $this->assertSame(['kompor' => 2], $this->counts($id));

        $this->getJson("/api/v1/sk/{$id}/detail")
            ->assertOk()
            ->assertJsonPath('data.conversion_items', [
                ['kode' => 'kompor', 'nama' => 'Kompor', 'satuan' => 'tungku', 'jumlah' => 2],
                ['kode' => 'water_heater', 'nama' => 'Water Heater', 'satuan' => 'unit', 'jumlah' => null],
            ]);
    }
}
