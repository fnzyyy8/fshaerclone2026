<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BaSignature;
use App\Models\CalonPelanggan;
use App\Models\Project;
use App\Models\SkData;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Tugas Anda (web): a super admin chooses whose profile signature goes on the BA
 * ("Dibuat oleh" / "Pelaksana Tugas"), themselves included; other accounts cannot.
 */
class TaskOfficerChoiceTest extends TestCase
{
    use RefreshDatabase;

    private const CUSTOMER_SIGNATURE = 'signatures/330101/ba_sk.png';

    private Project $project;

    private User $superAdmin;

    /** Officer of the SK (created_by), with a profile signature. */
    private User $moduleOfficer;

    /** @var list<string> files written by the test, removed in tearDown */
    private array $files = [];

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

        $this->superAdmin = $this->member('super_admin', 'Super Admin', 'SA');
        $this->moduleOfficer = $this->member('sk', 'Petugas Modul', 'MO');
        SkData::create(['reff_id_pelanggan' => '330101', 'tanggal_instalasi' => now()->toDateString(), 'status' => 'draft', 'created_by' => $this->moduleOfficer->id]);

        // The super admin collected the customer signature: the task is theirs.
        BaSignature::create([
            'reff_id_pelanggan' => '330101', 'ba_type' => 'ba_sk', 'signer_role' => BaSignature::ROLE_PELANGGAN,
            'signature_path' => self::CUSTOMER_SIGNATURE, 'signed_at' => now(), 'signed_by_user_id' => $this->superAdmin->id,
        ]);
        $this->writeFile(self::CUSTOMER_SIGNATURE, 'png');
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink(storage_path('app/'.$file));
        }
        parent::tearDown();
    }

    /** An active project member with a role and, when $signature is given, a profile signature. */
    private function member(string $role, string $name, ?string $signature): User
    {
        $user = User::factory()->create(['is_active' => true, 'full_name' => $name]);
        $user->assignRole($role);
        $this->project->users()->attach($user);
        if ($signature !== null) {
            $path = "user-signatures/test_{$user->id}.png";
            $this->writeFile($path, str_repeat($signature, 100));
            $user->update(['signature_path' => $path]);
        }

        return $user;
    }

    private function writeFile(string $path, string $content): void
    {
        @mkdir(dirname(storage_path('app/'.$path)), 0755, true);
        file_put_contents(storage_path('app/'.$path), $content);
        $this->files[] = $path;
    }

    private function sign(User $actor, ?int $officerId)
    {
        $id = BaSignature::where('signer_role', BaSignature::ROLE_PELANGGAN)->value('id');

        return $this->actingAs($actor)->postJson('/tugas-anda/sign', ['items' => [$id], 'officer_id' => $officerId]);
    }

    private function officerSignature(): BaSignature
    {
        $signed = BaSignature::where('signer_role', BaSignature::ROLE_PETUGAS)->sole();
        $this->files[] = $signed->signature_path;

        return $signed;
    }

    public function test_a_super_admin_gets_officer_options_with_themselves_first(): void
    {
        $this->member('sk', 'Tanpa TTD', null);

        $this->actingAs($this->superAdmin)->get('/tugas-anda')->assertInertia(fn (Assert $page) => $page
            ->where('officerOptions.0.id', $this->superAdmin->id)
            ->where('officerOptions.0.is_self', true)
            ->where('officerOptions', fn ($options) => collect($options)->pluck('name')->all() === ['Super Admin', 'Petugas Modul'])
            ->where('officerOptions.1.modules', ['sk'])
            ->where('tasks.0.module', 'sk')
        );
    }

    public function test_other_accounts_get_no_officer_options(): void
    {
        $this->actingAs($this->moduleOfficer)->get('/tugas-anda')
            ->assertInertia(fn (Assert $page) => $page->where('officerOptions', []));
    }

    public function test_without_a_choice_the_module_officer_signs_and_it_is_audited(): void
    {
        $this->sign($this->superAdmin, null)->assertOk();

        $signed = $this->officerSignature();
        $this->assertSame($this->moduleOfficer->id, $signed->signed_by_user_id);
        $this->assertSame(str_repeat('MO', 100), file_get_contents(storage_path('app/'.$signed->signature_path)));
        $this->assertDatabaseHas('audit_logs', ['user_id' => $this->superAdmin->id, 'action' => 'ba_officer_signed_on_behalf']);
    }

    public function test_a_super_admin_can_sign_with_their_own_signature(): void
    {
        $this->sign($this->superAdmin, $this->superAdmin->id)->assertOk();

        $signed = $this->officerSignature();
        $this->assertSame($this->superAdmin->id, $signed->signed_by_user_id);
        $this->assertSame('Super Admin', $signed->signer_name);
        $this->assertSame(str_repeat('SA', 100), file_get_contents(storage_path('app/'.$signed->signature_path)));
        $this->assertFalse(AuditLog::where('action', 'ba_officer_signed_on_behalf')->exists());
    }

    public function test_a_super_admin_can_choose_another_officer_of_the_module(): void
    {
        $other = $this->member('sk', 'Petugas Lain', 'OT');

        $this->sign($this->superAdmin, $other->id)->assertOk();

        $signed = $this->officerSignature();
        $this->assertSame($other->id, $signed->signed_by_user_id);
        $this->assertSame(str_repeat('OT', 100), file_get_contents(storage_path('app/'.$signed->signature_path)));
        $log = AuditLog::where('action', 'ba_officer_signed_on_behalf')->sole();
        $this->assertSame($other->id, $log->new_values['officer_id']);
        $this->assertTrue($log->new_values['chosen']);
    }

    public function test_an_officer_without_the_module_role_is_refused(): void
    {
        $srOnly = $this->member('sr', 'Petugas SR', 'SR');

        $this->sign($this->superAdmin, $srOnly->id)
            ->assertStatus(422)
            ->assertJsonPath('message', fn (string $m) => str_contains($m, 'Petugas SR') && str_contains($m, 'BA SK'));
        $this->assertFalse(BaSignature::where('signer_role', BaSignature::ROLE_PETUGAS)->exists());
    }

    public function test_an_inactive_or_non_field_account_cannot_be_chosen(): void
    {
        $tracer = $this->member('tracer', 'Tracer', 'TR');

        $this->sign($this->superAdmin, $tracer->id)->assertStatus(422);
        $this->assertFalse(BaSignature::where('signer_role', BaSignature::ROLE_PETUGAS)->exists());
    }

    public function test_another_account_cannot_choose_the_officer(): void
    {
        // The module officer collected the signature here; their officer_id choice is ignored.
        BaSignature::where('signer_role', BaSignature::ROLE_PELANGGAN)->update(['signed_by_user_id' => $this->moduleOfficer->id]);
        $other = $this->member('sk', 'Petugas Lain', 'OT');

        $this->sign($this->moduleOfficer, $other->id)->assertOk();

        $this->assertSame($this->moduleOfficer->id, $this->officerSignature()->signed_by_user_id);
    }
}
