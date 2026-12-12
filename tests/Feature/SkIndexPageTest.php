<?php

namespace Tests\Feature;

use App\Models\CalonPelanggan;
use App\Models\PhotoApproval;
use App\Models\Project;
use App\Models\SkData;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** /sk as a Vue page (Web\SkController) and deleting SK records from it. */
class SkIndexPageTest extends TestCase
{
    use RefreshDatabase;

    private Project $ownProject;

    private Project $otherProject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ownProject = Project::create(['nama_proyek' => 'Proyek Sendiri', 'kode_proyek' => 'OWN-001']);
        $this->otherProject = Project::create(['nama_proyek' => 'Proyek Lain', 'kode_proyek' => 'OTH-001']);
    }

    private function sk(string $reff, Project $project, string $moduleStatus = 'draft', string $date = '2026-12-01'): SkData
    {
        CalonPelanggan::create([
            'project_id' => $project->id,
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

        $sk = SkData::create(['reff_id_pelanggan' => $reff, 'tanggal_instalasi' => $date, 'status' => SkData::STATUS_DRAFT]);
        // Set directly: the model may derive module_status itself when saving.
        DB::table('sk_data')->where('id', $sk->id)->update(['module_status' => $moduleStatus]);

        return $sk->refresh();
    }

    private function photo(string $reff, string $slot, ?string $storagePath): void
    {
        PhotoApproval::create([
            'reff_id_pelanggan' => $reff,
            'module_name' => 'sk',
            'photo_field_name' => $slot,
            'photo_url' => "https://example.test/{$reff}/{$slot}.jpg",
            'storage_path' => $storagePath,
            'photo_status' => 'tracer_pending',
            'uploaded_at' => now(),
        ]);
    }

    private function account(string $role): User
    {
        $user = User::factory()->create(['username' => "user_{$role}", 'is_active' => true]);
        $user->assignRole($role);
        $user->projects()->attach($this->ownProject->id);

        return $user;
    }

    private function visit(User $user, string $url = '/sk')
    {
        return $this->actingAs($user)->withSession(['signature_setup_skipped' => true])->get($url);
    }

    public function test_the_list_shows_only_records_of_the_users_projects_with_photo_states(): void
    {
        $own = $this->sk('940001', $this->ownProject);
        $this->sk('940002', $this->otherProject);
        $this->photo('940001', 'pneumatic_start', 'sk/940001/pneumatic_start_20261201_101010.jpg');
        $this->photo('940001', 'valve', 'sk/940001');

        $this->visit($this->account('sk'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('modules/RecordIndex', false)
                ->where('module.key', 'sk')
                ->where('stats.total', 1)
                ->where('stats.draft', 1)
                ->has('records.data', 1)
                ->where('records.data.0.reff_id_pelanggan', '940001')
                ->where('records.data.0.customer_name', 'Pelanggan 940001')
                ->where('records.data.0.date', '01/12/2026')
                ->where('records.data.0.show_url', route('sk.show', $own->id))
                ->where('records.data.0.edit_url', route('sk.edit', $own->id))
                // Field accounts may not delete.
                ->where('records.data.0.delete_url', null)
                ->where('records.data.0.photo_statuses.0.status', 'uploaded')
                ->where('records.data.0.photo_statuses.1.status', 'missing')
                ->where('records.data.0.photo_statuses.2.status', 'corrupted')
                ->where('records.data.0.photo_statuses.3.status', 'missing'));
    }

    public function test_filters_narrow_the_list_and_bad_values_are_ignored(): void
    {
        $this->sk('940011', $this->ownProject, 'draft', '2026-12-01');
        $this->sk('940012', $this->ownProject, 'completed', '2026-12-10');
        $admin = $this->account('admin');

        $this->visit($admin, '/sk?module_status=completed')
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 1)->where('records.data.0.reff_id_pelanggan', '940012'));

        $this->visit($admin, '/sk?search=Pelanggan%20940011')
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 1)->where('records.data.0.reff_id_pelanggan', '940011'));

        $this->visit($admin, '/sk?tanggal_dari=2026-12-05&tanggal_sampai=2026-12-31')
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 1)->where('records.data.0.reff_id_pelanggan', '940012'));

        $this->visit($admin, '/sk?module_status=bogus&per_page=7&tanggal_dari=kemarin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('records.data', 2)
                ->where('records.per_page', 15)
                ->where('filters.module_status', '')
                ->where('filters.tanggal_dari', ''));
    }

    public function test_an_admin_deletes_a_record_and_its_photo_folder(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('sk/940021/valve_20261201_101010.jpg', 'x');
        $sk = $this->sk('940021', $this->ownProject);
        $this->photo('940021', 'valve', 'sk/940021/valve_20261201_101010.jpg');
        $admin = $this->account('admin');

        $this->visit($admin)->assertInertia(fn (Assert $page) => $page->where('records.data.0.delete_url', route('sk.destroy', $sk->id)));

        $this->actingAs($admin)->from('/sk?page=1')->delete(route('sk.destroy', $sk->id))
            ->assertRedirect('/sk?page=1')
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('sk_data', ['id' => $sk->id, 'deleted_at' => null]);
        Storage::disk('public')->assertMissing('sk/940021');
    }

    public function test_a_field_account_cannot_delete(): void
    {
        $sk = $this->sk('940031', $this->ownProject);

        // The role middleware sends a web request to the user's home page instead of a 403.
        $this->actingAs($this->account('sk'))->delete(route('sk.destroy', $sk->id))->assertRedirect()->assertSessionHas('warning');

        $this->assertDatabaseHas('sk_data', ['id' => $sk->id, 'deleted_at' => null]);
    }

    public function test_the_api_still_deletes_with_a_json_reply(): void
    {
        Storage::fake('public');
        $sk = $this->sk('940041', $this->ownProject);

        $this->actingAs($this->account('admin'))->deleteJson("/api/v1/sk/{$sk->id}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('folders_deleted', 0);
    }
}
