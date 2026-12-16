<?php

namespace Tests\Feature\Modules;

use App\Models\BaReview;
use App\Models\BaSignature;
use App\Models\CalonPelanggan;
use App\Models\PhotoApproval;
use App\Models\Project;
use App\Models\User;
use App\Support\Modules\InputModuleRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The list, detail, create and edit pages of an input module as Vue pages
 * (Web\InputModuleController) and deleting its records, run once per module by the
 * child classes.
 */
abstract class InputModulePageTestCase extends TestCase
{
    use RefreshDatabase;

    /** URL segment and route prefix, e.g. "sk", "gas-in". */
    abstract protected function slug(): string;

    /** Key of InputModuleRegistry, e.g. "sk", "gas_in". */
    abstract protected function module(): string;

    /** @return class-string<Model> */
    abstract protected function model(): string;

    abstract protected function dateColumn(): string;

    /** photo_approvals.module_name, also the field role. */
    abstract protected function photoModule(): string;

    /** @return list<string> required photo slots, in order */
    abstract protected function slots(): array;

    protected function fieldRole(): string
    {
        return $this->photoModule();
    }

    protected function table(): string
    {
        return new ($this->model())()->getTable();
    }

    private Project $ownProject;

    private Project $otherProject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ownProject = Project::create(['nama_proyek' => 'Proyek Sendiri', 'kode_proyek' => 'OWN-001']);
        $this->otherProject = Project::create(['nama_proyek' => 'Proyek Lain', 'kode_proyek' => 'OTH-001']);
    }

    private function record(string $reff, Project $project, string $moduleStatus = 'draft', string $date = '2026-12-01'): Model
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
            'progress_status' => $this->photoModule(),
            'tanggal_registrasi' => now(),
        ]);

        $record = ($this->model())::create(['reff_id_pelanggan' => $reff, $this->dateColumn() => $date, 'status' => 'draft']);
        // Set directly: the model may derive module_status itself when saving.
        DB::table($this->table())->where('id', $record->id)->update(['module_status' => $moduleStatus]);

        return $record->refresh();
    }

    private function photo(string $reff, string $slot, ?string $storagePath): void
    {
        PhotoApproval::create([
            'reff_id_pelanggan' => $reff,
            'module_name' => $this->photoModule(),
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

    private function visit(User $user, string $query = '')
    {
        return $this->actingAs($user)->withSession(['signature_setup_skipped' => true])->get("/{$this->slug()}{$query}");
    }

    public function test_the_list_shows_only_records_of_the_users_projects_with_photo_states(): void
    {
        [$first, , $third] = $this->slots();
        $own = $this->record('940001', $this->ownProject);
        $this->record('940002', $this->otherProject);
        $this->photo('940001', $first, "x/940001/{$first}_20261201_101010.jpg");
        $this->photo('940001', $third, 'x/940001');

        $this->visit($this->account($this->fieldRole()))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('modules/RecordIndex', false)
                ->where('module.key', $this->module())
                ->where('stats.total', 1)
                ->where('stats.draft', 1)
                ->has('records.data', 1)
                ->where('records.data.0.reff_id_pelanggan', '940001')
                ->where('records.data.0.customer_name', 'Pelanggan 940001')
                ->where('records.data.0.date', '01/12/2026')
                ->where('records.data.0.show_url', route("{$this->slug()}.show", $own->id))
                ->where('records.data.0.edit_url', route("{$this->slug()}.edit", $own->id))
                // Field accounts may not delete.
                ->where('records.data.0.delete_url', null)
                ->has('records.data.0.photo_statuses', count($this->slots()))
                ->where('records.data.0.photo_statuses.0.status', 'uploaded')
                ->where('records.data.0.photo_statuses.1.status', 'missing')
                ->where('records.data.0.photo_statuses.2.status', 'corrupted'));
    }

    public function test_filters_narrow_the_list_and_bad_values_are_ignored(): void
    {
        $this->record('940011', $this->ownProject, 'draft', '2026-12-01');
        $this->record('940012', $this->ownProject, 'completed', '2026-12-10');
        $admin = $this->account('admin');

        $this->visit($admin, '?module_status=completed')
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 1)->where('records.data.0.reff_id_pelanggan', '940012'));

        $this->visit($admin, '?search=Pelanggan%20940011')
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 1)->where('records.data.0.reff_id_pelanggan', '940011'));

        $this->visit($admin, '?tanggal_dari=2026-12-05&tanggal_sampai=2026-12-31')
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 1)->where('records.data.0.reff_id_pelanggan', '940012'));

        $this->visit($admin, '?module_status=bogus&per_page=7&tanggal_dari=kemarin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('records.data', 2)
                ->where('records.per_page', 15)
                ->where('filters.module_status', '')
                ->where('filters.tanggal_dari', ''));
    }

    public function test_a_super_admin_deletes_a_record_once_its_documentation_is_cancelled(): void
    {
        Storage::fake('public');
        $slot = $this->slots()[0];
        Storage::disk('public')->put("x/940021/{$slot}_20261201_101010.jpg", 'x');
        $sk = $this->record('940021', $this->ownProject);
        $this->photo('940021', $slot, "x/940021/{$slot}_20261201_101010.jpg");
        $superAdmin = $this->account('super_admin');

        // Admins no longer delete: no button, and the role middleware turns them away.
        $this->visit($this->account('admin'))->assertInertia(fn (Assert $page) => $page->where('records.data.0.delete_url', null));
        $this->visit($superAdmin)->assertInertia(fn (Assert $page) => $page->where('records.data.0.delete_url', route("{$this->slug()}.destroy", $sk->id)));

        // Photos left: refused until the documentation is cancelled.
        $this->actingAs($superAdmin)->from("/{$this->slug()}?page=1")->delete(route("{$this->slug()}.destroy", $sk->id))
            ->assertRedirect("/{$this->slug()}?page=1")
            ->assertSessionHas('error');
        $this->assertDatabaseHas($this->table(), ['id' => $sk->id]);

        $this->actingAs($superAdmin)->postJson("/customers/940021/documentation/{$this->module()}/cancel", ['reason' => 'Salah input'])->assertOk();

        $this->actingAs($superAdmin)->from("/{$this->slug()}?page=1")->delete(route("{$this->slug()}.destroy", $sk->id))
            ->assertRedirect("/{$this->slug()}?page=1")
            ->assertSessionHas('success');

        $this->assertDatabaseMissing($this->table(), ['id' => $sk->id, 'deleted_at' => null]);
        Storage::disk('public')->assertMissing('x/940021');
    }

    public function test_an_admin_cannot_delete(): void
    {
        $sk = $this->record('940025', $this->ownProject);

        $this->actingAs($this->account('admin'))->deleteJson("/api/v1/{$this->slug()}/{$sk->id}")->assertForbidden();

        $this->assertDatabaseHas($this->table(), ['id' => $sk->id, 'deleted_at' => null]);
    }

    public function test_a_field_account_cannot_delete(): void
    {
        $sk = $this->record('940031', $this->ownProject);

        // The role middleware sends a web request to the user's home page instead of a 403.
        $this->actingAs($this->account($this->fieldRole()))->delete(route("{$this->slug()}.destroy", $sk->id))->assertRedirect()->assertSessionHas('warning');

        $this->assertDatabaseHas($this->table(), ['id' => $sk->id, 'deleted_at' => null]);
    }

    public function test_the_api_still_deletes_with_a_json_reply(): void
    {
        Storage::fake('public');
        $sk = $this->record('940041', $this->ownProject);

        $this->actingAs($this->account('super_admin'))->deleteJson("/api/v1/{$this->slug()}/{$sk->id}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('folders_deleted', 0);
    }

    public function test_deleting_removes_the_record_its_approvals_and_ba_data_for_good(): void
    {
        Storage::fake('public');
        $reff = '940045';
        $record = $this->record($reff, $this->ownProject);
        $this->photo($reff, $this->slots()[0], null);
        $baType = InputModuleRegistry::detail($this->module())['signature_types'][0];
        BaSignature::create(['reff_id_pelanggan' => $reff, 'ba_type' => $baType, 'signature_path' => "signatures/{$reff}/{$baType}.png", 'signed_at' => now()]);
        BaReview::create(['reff_id_pelanggan' => $reff, 'module_name' => $this->photoModule(), 'ba_type' => $baType, 'review_status' => 'cgp_approved']);

        // Another module of the same customer must stay.
        [$otherModule, $otherBa] = $this->photoModule() === 'sk' ? ['sr', 'ba_sr'] : ['sk', 'ba_sk'];
        PhotoApproval::create(['reff_id_pelanggan' => $reff, 'module_name' => $otherModule, 'photo_field_name' => 'pneumatic_start', 'photo_url' => 'https://example.test/x.jpg', 'photo_status' => 'cgp_approved', 'uploaded_at' => now()]);
        BaSignature::create(['reff_id_pelanggan' => $reff, 'ba_type' => $otherBa, 'signature_path' => "signatures/{$reff}/{$otherBa}.png", 'signed_at' => now()]);

        $superAdmin = $this->account('super_admin');
        $this->actingAs($superAdmin)->deleteJson("/api/v1/{$this->slug()}/{$record->id}")
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->actingAs($superAdmin)->postJson("/customers/{$reff}/documentation/{$this->module()}/cancel", ['reason' => 'Salah input'])->assertOk();
        // The cancel cleared this module's documentation only.
        $this->assertDatabaseMissing('photo_approvals', ['reff_id_pelanggan' => $reff, 'module_name' => $this->photoModule()]);
        $this->assertDatabaseMissing('ba_reviews', ['reff_id_pelanggan' => $reff, 'ba_type' => $baType]);

        $this->actingAs($superAdmin)->deleteJson("/api/v1/{$this->slug()}/{$record->id}")->assertOk();

        // Gone for good, not only soft deleted: a new record for this customer starts clean.
        $this->assertDatabaseMissing($this->table(), ['id' => $record->id]);
        $this->assertDatabaseMissing('photo_approvals', ['reff_id_pelanggan' => $reff, 'module_name' => $this->photoModule()]);
        $this->assertDatabaseMissing('ba_signatures', ['reff_id_pelanggan' => $reff, 'ba_type' => $baType]);
        $this->assertDatabaseMissing('ba_reviews', ['reff_id_pelanggan' => $reff, 'ba_type' => $baType]);
        $this->assertDatabaseHas('photo_approvals', ['reff_id_pelanggan' => $reff, 'module_name' => $otherModule]);
        $this->assertDatabaseHas('ba_signatures', ['reff_id_pelanggan' => $reff, 'ba_type' => $otherBa]);
    }

    public function test_the_detail_page_shows_the_record(): void
    {
        $record = $this->record('940051', $this->ownProject);
        $slot = $this->slots()[0];
        $this->photo('940051', $slot, "x/940051/{$slot}_20261201_101010.jpg");
        PhotoApproval::query()->where('reff_id_pelanggan', '940051')->update(['tracer_rejected_at' => now(), 'tracer_notes' => 'Buram']);
        $slotCount = count((array) config('aergas_photos.modules.'.InputModuleRegistry::get($this->module())['photo_key'].'.slots'));

        $this->visit($this->account('admin'), "/{$record->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('modules/RecordShow', false)
                ->where('module.key', $this->module())
                ->where('record.reff_id_pelanggan', '940051')
                ->where('record.customer.nama_pelanggan', 'Pelanggan 940051')
                ->where('record.info.date', '01 Desember 2026')
                ->where('record.urls.index', route("{$this->slug()}.index"))
                ->where('record.urls.edit', route("{$this->slug()}.edit", $record->id))
                ->where('record.workflow.visible', true)
                ->has('record.photos', $slotCount)
                ->where('record.photos.0.field', $slot)
                ->where('record.photos.0.rejection.by', 'tracer')
                ->where('record.photos.0.rejection.notes', 'Buram')
                ->where('record.progress.tracer_rejected_count', 1)
                ->where('record.timeline.0.type', 'tracer_rejected'));
    }

    public function test_the_detail_page_of_another_project_is_not_found(): void
    {
        $other = $this->record('940061', $this->otherProject);

        $this->visit($this->account($this->fieldRole()), "/{$other->id}")->assertNotFound();
    }

    public function test_the_create_page_shows_the_form_of_the_module(): void
    {
        $form = InputModuleRegistry::form($this->module());
        $slotCount = count((array) config('aergas_photos.modules.'.InputModuleRegistry::get($this->module())['photo_key'].'.slots'));

        $this->visit($this->account('admin'), '/create?reff_id=940071')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('modules/RecordCreate', false)
                ->where('module.key', $this->module())
                ->where('module.date_field', $this->dateColumn())
                ->where('module.index_url', route("{$this->slug()}.index"))
                ->where('module.store_url', route("{$this->slug()}.store"))
                ->where('reff_id', '940071')
                ->has('materials', count($form['materials']))
                ->has('photo_slots', $slotCount)
                ->where('photo_slots.0.field', $this->slots()[0])
                ->where('isometric', $form['isometric'] ? fn ($iso) => $iso['drawing'] === null && $iso['locked'] === false : null));
    }

    public function test_the_edit_page_shows_the_record_and_its_photos(): void
    {
        $record = $this->record('940081', $this->ownProject);
        $slot = $this->slots()[0];
        $this->photo('940081', $slot, "x/940081/{$slot}_20261201_101010.jpg");
        $form = InputModuleRegistry::form($this->module());

        $this->visit($this->account($this->fieldRole()), "/{$record->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('modules/RecordEdit', false)
                ->where('module.key', $this->module())
                ->where('record.id', $record->id)
                ->where('record.reff_id_pelanggan', '940081')
                ->where('record.status', 'draft')
                ->where('record.date', '2026-12-01')
                ->has('record.values', count($form['materials']) + count($form['fields']))
                ->where('photo_slots.0.field', $slot)
                ->where('photo_slots.0.photo.photo_url', "https://example.test/940081/{$slot}.jpg")
                ->where('photo_slots.1.photo', null)
                ->where('material_lock.locked', false)
                ->where('isometric', $form['isometric'] ? fn ($iso) => $iso['locked'] === false : null)
                ->where('officers', null)
                ->has('record.created_by_name'));
    }
}
