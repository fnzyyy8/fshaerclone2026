<?php

namespace Tests\Feature\Api;

use App\Models\BaSignature;
use App\Models\CalonPelanggan;
use App\Models\Project;
use App\Models\SkData;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** /api/v1/tasks: "Tugas Anda" in the app, same rules as /tugas-anda on the web. */
class TaskApiTest extends TestCase
{
    use RefreshDatabase;

    private const SIGNATURE = 'signatures/330101/ba_sk.png';

    private User $officer;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::create(['nama_proyek' => 'Proyek A', 'kode_proyek' => 'A-01']);
        CalonPelanggan::create([
            'project_id' => $this->project->id,
            'reff_id_pelanggan' => '330101',
            'nama_pelanggan' => 'Budi',
            'alamat' => 'Jl. Uji',
            'no_telepon' => '081234567890',
            'status' => 'lanjut',
            'progress_status' => 'sk',
            'tanggal_registrasi' => now(),
        ]);

        $this->officer = $this->projectMember();

        // The customer signature this officer collected; tasks skip signatures whose file is gone.
        BaSignature::create([
            'reff_id_pelanggan' => '330101', 'ba_type' => 'ba_sk', 'signer_role' => BaSignature::ROLE_PELANGGAN,
            'signature_path' => self::SIGNATURE, 'signed_at' => now(), 'signed_by_user_id' => $this->officer->id,
        ]);
        @mkdir(dirname(storage_path('app/'.self::SIGNATURE)), 0755, true);
        file_put_contents(storage_path('app/'.self::SIGNATURE), 'png');
    }

    /** Customers are scoped to the user's projects, so every officer here joins the project. */
    private function projectMember(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('sk');
        $this->project->users()->attach($user);

        return $user;
    }

    protected function tearDown(): void
    {
        @unlink(storage_path('app/'.self::SIGNATURE));
        parent::tearDown();
    }

    public function test_index_lists_the_officers_tasks(): void
    {
        Sanctum::actingAs($this->officer);

        $this->getJson('/api/v1/tasks')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.has_signature', false)
            ->assertJsonPath('data.pending_count', 1)
            ->assertJsonPath('data.tasks.0.reff_id_pelanggan', '330101')
            ->assertJsonPath('data.tasks.0.ba_type', 'ba_sk')
            ->assertJsonPath('data.tasks.0.officer_signed', false);
    }

    public function test_index_is_empty_for_another_user(): void
    {
        Sanctum::actingAs($this->projectMember());

        $this->getJson('/api/v1/tasks')
            ->assertOk()
            ->assertJsonPath('data.pending_count', 0)
            ->assertJsonPath('data.tasks', []);
    }

    public function test_sign_needs_a_signature_in_my_profile(): void
    {
        Sanctum::actingAs($this->officer);
        $id = BaSignature::where('signer_role', BaSignature::ROLE_PELANGGAN)->value('id');

        $this->postJson('/api/v1/tasks/sign', ['items' => [$id]])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_the_document_gets_the_signature_of_the_module_officer(): void
    {
        // The SK was made for another officer (Nama Petugas): their signature goes on the BA, not the clicker's.
        $petugas = $this->projectMember();
        $petugas->update(['full_name' => 'Petugas Lapangan', 'signature_path' => 'user-signatures/test_petugas.png']);
        $png = str_repeat('P', 200);
        @mkdir(storage_path('app/user-signatures'), 0755, true);
        file_put_contents(storage_path('app/user-signatures/test_petugas.png'), $png);
        SkData::create(['reff_id_pelanggan' => '330101', 'tanggal_instalasi' => now()->toDateString(), 'status' => 'draft', 'created_by' => $petugas->id]);
        Sanctum::actingAs($this->officer);

        $this->getJson('/api/v1/tasks')
            ->assertJsonPath('data.tasks.0.officer_name', 'Petugas Lapangan')
            ->assertJsonPath('data.tasks.0.officer_has_signature', true);

        $id = BaSignature::where('signer_role', BaSignature::ROLE_PELANGGAN)->value('id');
        $this->postJson('/api/v1/tasks/sign', ['items' => [$id]])->assertOk();

        $signed = BaSignature::where('signer_role', BaSignature::ROLE_PETUGAS)->sole();
        $this->assertSame($petugas->id, $signed->signed_by_user_id);
        $this->assertSame('Petugas Lapangan', $signed->signer_name);
        $this->assertSame($png, file_get_contents(storage_path('app/'.$signed->signature_path)));

        @unlink(storage_path('app/user-signatures/test_petugas.png'));
        @unlink(storage_path('app/'.$signed->signature_path));
    }

    public function test_a_module_officer_without_a_signature_is_named(): void
    {
        $petugas = $this->projectMember();
        $petugas->update(['full_name' => 'Petugas Tanpa TTD']);
        SkData::create(['reff_id_pelanggan' => '330101', 'tanggal_instalasi' => now()->toDateString(), 'status' => 'draft', 'created_by' => $petugas->id]);
        Sanctum::actingAs($this->officer);
        $id = BaSignature::where('signer_role', BaSignature::ROLE_PELANGGAN)->value('id');

        $this->getJson('/api/v1/tasks')->assertJsonPath('data.tasks.0.officer_has_signature', false);

        $this->postJson('/api/v1/tasks/sign', ['items' => [$id]])
            ->assertStatus(422)
            ->assertJsonPath('message', fn (string $m) => str_contains($m, 'Petugas Tanpa TTD'));
        $this->assertFalse(BaSignature::where('signer_role', BaSignature::ROLE_PETUGAS)->exists());
    }

    public function test_the_module_officer_sees_and_signs_the_task_too(): void
    {
        // A super admin collected the customer signature but chose this account as Nama Petugas.
        $petugas = $this->projectMember();
        $petugas->update(['signature_path' => 'user-signatures/test_petugas2.png']);
        @mkdir(storage_path('app/user-signatures'), 0755, true);
        file_put_contents(storage_path('app/user-signatures/test_petugas2.png'), str_repeat('Q', 200));
        SkData::create(['reff_id_pelanggan' => '330101', 'tanggal_instalasi' => now()->toDateString(), 'status' => 'draft', 'created_by' => $petugas->id]);
        Sanctum::actingAs($petugas);

        $this->getJson('/api/v1/tasks')
            ->assertJsonPath('data.pending_count', 1)
            ->assertJsonPath('data.tasks.0.reff_id_pelanggan', '330101');
        $this->getJson('/api/v1/tasks/330101/ba_sk/preview')->assertStatus(409);

        $id = BaSignature::where('signer_role', BaSignature::ROLE_PELANGGAN)->value('id');
        $this->postJson('/api/v1/tasks/sign', ['items' => [$id]])->assertOk();

        $signed = BaSignature::where('signer_role', BaSignature::ROLE_PETUGAS)->sole();
        $this->assertSame($petugas->id, $signed->signed_by_user_id);

        @unlink(storage_path('app/user-signatures/test_petugas2.png'));
        @unlink(storage_path('app/'.$signed->signature_path));
    }

    public function test_a_super_admin_does_not_see_a_task_an_officer_made_and_collected(): void
    {
        // setUp: $this->officer collected the customer signature; the SK is their own too.
        SkData::create(['reff_id_pelanggan' => '330101', 'tanggal_instalasi' => now()->toDateString(), 'status' => 'draft', 'created_by' => $this->officer->id]);
        $super = User::factory()->create(['is_active' => true]);
        $super->assignRole('super_admin');
        Sanctum::actingAs($super);

        $this->getJson('/api/v1/tasks')
            ->assertOk()
            ->assertJsonPath('data.pending_count', 0)
            ->assertJsonPath('data.tasks', []);
        $this->getJson('/api/v1/tasks/330101/ba_sk/preview')->assertForbidden();
    }

    public function test_sign_needs_at_least_one_item(): void
    {
        Sanctum::actingAs($this->officer);

        $this->postJson('/api/v1/tasks/sign', ['items' => []])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_preview_is_only_for_the_officer_who_collected_the_signature(): void
    {
        Sanctum::actingAs($this->projectMember());

        $this->getJson('/api/v1/tasks/330101/ba_sk/preview')->assertForbidden();
    }

    public function test_preview_rejects_a_type_that_is_not_an_officer_task(): void
    {
        Sanctum::actingAs($this->officer);

        $this->getJson('/api/v1/tasks/330101/not_a_ba/preview')->assertNotFound();
    }

    public function test_preview_without_a_template_answers_409(): void
    {
        Sanctum::actingAs($this->officer);

        $this->getJson('/api/v1/tasks/330101/ba_sk/preview')
            ->assertStatus(409)
            ->assertJsonPath('missing_template', true);
    }
}
