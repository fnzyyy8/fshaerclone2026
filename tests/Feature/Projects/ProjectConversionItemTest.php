<?php

namespace Tests\Feature\Projects;

use App\Models\CalonPelanggan;
use App\Models\Project;
use App\Models\ProjectConversionItem;
use App\Models\SkConversionValue;
use App\Models\SkData;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

// Conversion appliances of a project (kompor, water heater, ...) on the project form and detail page.
class ProjectConversionItemTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('super_admin');

        return $user;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'nama_proyek' => 'Jargas Konversi',
            'kode_proyek' => 'konv-01',
            'is_active' => '1',
            'has_padukuhan_detail' => '0',
            'spks' => [['id' => '', 'judul_spk' => 'SPK Pertama', 'nomor_spk' => '001/SPK', 'keterangan' => '', 'remove_file' => '0']],
            'regions' => [['provinsi' => 'DIY', 'kota_kabupaten' => 'Sleman', 'kecamatan' => 'Depok', 'kelurahan' => 'Caturtunggal', 'padukuhan' => '']],
            'conversion_items' => [
                ['id' => '', 'kode' => 'kompor', 'nama' => 'Kompor', 'satuan' => 'tungku', 'is_active' => '1'],
                ['id' => '', 'kode' => 'water_heater', 'nama' => 'Water Heater', 'satuan' => '', 'is_active' => '1'],
            ],
        ], $overrides);
    }

    private function project(): Project
    {
        $this->actingAs($this->superAdmin())->post('/projects', $this->payload())->assertRedirect('/projects');

        return Project::where('kode_proyek', 'KONV-01')->firstOrFail();
    }

    // An SK of the project with a count for the given item.
    private function countFor(Project $project, ProjectConversionItem $item): void
    {
        CalonPelanggan::create([
            'project_id' => $project->id, 'reff_id_pelanggan' => '770001', 'nama_pelanggan' => 'Budi',
            'alamat' => 'Jl. Uji', 'no_telepon' => '081200000000', 'status' => 'lanjut', 'progress_status' => 'sk',
            'tanggal_registrasi' => now(),
        ]);
        $sk = SkData::create(['reff_id_pelanggan' => '770001', 'status' => 'draft']);
        SkConversionValue::create(['sk_data_id' => $sk->id, 'project_conversion_item_id' => $item->id, 'jumlah' => 1]);
    }

    public function test_store_saves_the_items_in_order_with_unit_by_default(): void
    {
        $items = $this->project()->conversionItems;

        $this->assertSame(['kompor', 'water_heater'], $items->pluck('kode')->all());
        $this->assertSame(['tungku', 'unit'], $items->pluck('satuan')->all());
        $this->assertSame([0, 1], $items->pluck('urutan')->all());
        $this->assertTrue($items->every->is_active);
    }

    public function test_kode_must_be_lowercase_letters_digits_or_underscore_and_distinct(): void
    {
        $this->actingAs($this->superAdmin())->post('/projects', $this->payload([
            'conversion_items' => [
                ['kode' => 'Water Heater', 'nama' => 'Water Heater'],
                ['kode' => 'oven', 'nama' => 'Oven'],
                ['kode' => 'oven', 'nama' => 'Oven 2'],
            ],
        ]))->assertSessionHasErrors(['conversion_items.0.kode', 'conversion_items.1.kode', 'conversion_items.2.kode']);

        $this->assertSame(0, ProjectConversionItem::count());
    }

    public function test_update_deletes_an_unused_row_and_only_deactivates_a_used_one(): void
    {
        $project = $this->project();
        [$kompor, $heater] = $project->conversionItems->all();
        $this->countFor($project, $kompor);

        // Both rows left out of the form; a new oven row comes in.
        $this->actingAs($this->superAdmin())->put("/projects/{$project->id}", $this->payload([
            'conversion_items' => [['id' => '', 'kode' => 'oven', 'nama' => 'Oven', 'satuan' => 'unit', 'is_active' => '1']],
        ]))->assertRedirect('/projects');

        $this->assertNull(ProjectConversionItem::find($heater->id));
        $this->assertFalse($kompor->fresh()->is_active);
        $this->assertSame(['kompor', 'oven'], $project->conversionItems()->pluck('kode')->all());
    }

    public function test_the_kode_of_a_used_item_stays(): void
    {
        $project = $this->project();
        $kompor = $project->conversionItems->first();
        $this->countFor($project, $kompor);

        $this->actingAs($this->superAdmin())->put("/projects/{$project->id}", $this->payload([
            'conversion_items' => [['id' => $kompor->id, 'kode' => 'kompor_baru', 'nama' => 'Kompor Gas', 'satuan' => 'unit', 'is_active' => '1']],
        ]))->assertRedirect('/projects');

        $kompor->refresh();
        $this->assertSame('kompor', $kompor->kode);
        $this->assertSame('Kompor Gas', $kompor->nama);
    }

    public function test_an_empty_list_removes_every_unused_item(): void
    {
        $project = $this->project();
        $payload = $this->payload();
        unset($payload['conversion_items']); // FormData sends no key for an empty list

        $this->actingAs($this->superAdmin())->put("/projects/{$project->id}", $payload)->assertRedirect('/projects');

        $this->assertSame(0, $project->conversionItems()->count());
    }

    public function test_edit_and_show_pages_list_the_items(): void
    {
        $project = $this->project();
        $kompor = $project->conversionItems->first();
        $this->countFor($project, $kompor);
        $admin = $this->superAdmin();

        $this->actingAs($admin)->get("/projects/{$project->id}/edit")->assertInertia(fn (Assert $page) => $page
            ->component('projects/Form', false)
            ->has('conversionItems', 2)
            ->where('conversionItems.0.kode', 'kompor')
            ->where('conversionItems.0.used', true)
            ->where('conversionItems.1.used', false));

        $this->actingAs($admin)->get("/projects/{$project->id}")->assertInertia(fn (Assert $page) => $page
            ->component('projects/Show', false)
            ->has('conversionItems', 2)
            ->where('conversionItems.1.kode', 'water_heater')
            ->where('conversionItems.1.nama', 'Water Heater'));
    }
}
