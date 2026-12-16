<?php

namespace Tests\Feature\Api;

use App\Models\CalonPelanggan;
use App\Models\GasInData;
use App\Models\PhotoApproval;
use App\Models\Project;
use App\Models\SkData;
use App\Models\User;
use App\Services\BaSignatureService;
use App\Services\UserSignatureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The app's order on the last page: Simpan Draft, the customer and the officer sign the BA, then
 * Kirim Data. A signed BA locks the header and materials, but must not stop Kirim Data.
 */
class ModuleSignedBaFlowTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::create(['nama_proyek' => 'Proyek BA', 'kode_proyek' => 'BA-001']);
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['username' => "ba_{$role}", 'is_active' => true]);
        $user->assignRole($role);
        $user->projects()->attach($this->project->id);

        return $user;
    }

    private function customer(string $reff): void
    {
        CalonPelanggan::create([
            'project_id' => $this->project->id,
            'reff_id_pelanggan' => $reff,
            'nama_pelanggan' => 'Pelanggan BA',
            'alamat' => 'Jl. Uji No. 1',
            'no_telepon' => '081200000000',
            'kelurahan' => 'Uji',
            'kecamatan' => 'Uji',
            'status' => 'lanjut',
            'progress_status' => 'sk',
            'tanggal_registrasi' => now(),
            'validated_at' => now(),
        ]);
    }

    /** A signature whose file exists (only signatures with a file count). Answers its id. */
    private function signBa(string $reff, string $baType, string $role = 'pelanggan', ?int $userId = null): int
    {
        $path = "signatures/{$reff}/{$baType}_{$role}_test.png";
        @mkdir(dirname(storage_path("app/{$path}")), 0777, true);
        file_put_contents(storage_path("app/{$path}"), 'png');
        $this->files[] = storage_path("app/{$path}");

        return DB::table('ba_signatures')->insertGetId([
            'reff_id_pelanggan' => $reff, 'ba_type' => $baType, 'signer_role' => $role,
            'signature_path' => $path, 'signed_at' => now(), 'signed_by_user_id' => $userId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function draftCount(string $reff): int
    {
        return PhotoApproval::where('reff_id_pelanggan', $reff)->where('photo_status', 'draft')->count();
    }

    /** @param list<string> $slots */
    private function draftPhotos(string $reff, string $module, array $slots): void
    {
        foreach ($slots as $slot) {
            PhotoApproval::create([
                'reff_id_pelanggan' => $reff,
                'module_name' => $module,
                'photo_field_name' => $slot,
                'photo_url' => "https://example.test/{$reff}/{$slot}.jpg",
                'photo_status' => 'draft',
                'uploaded_at' => now(),
            ]);
        }
    }

    public function test_detail_tells_the_app_the_data_is_locked_by_a_signed_ba(): void
    {
        $this->customer('960001');
        $sk = SkData::create(['reff_id_pelanggan' => '960001', 'tanggal_instalasi' => now()->toDateString(), 'status' => 'draft']);
        Sanctum::actingAs($this->user('sk'));

        $this->getJson("/api/v1/sk/{$sk->id}/detail")->assertOk()->assertJsonPath('data.data_lock', null);

        $this->signBa('960001', 'ba_sk');

        $this->getJson("/api/v1/sk/{$sk->id}/detail")
            ->assertOk()
            ->assertJsonPath('data.data_lock', fn ($lock) => str_contains((string) $lock, 'BA SK'));
    }

    public function test_sk_drafts_go_for_review_after_the_ba_is_signed(): void
    {
        $this->customer('960002');
        $sk = SkData::create(['reff_id_pelanggan' => '960002', 'tanggal_instalasi' => now()->toDateString(), 'status' => 'draft']);
        $this->draftPhotos('960002', 'sk', $sk->getRequiredPhotos());
        $this->signBa('960002', 'ba_sk');
        Sanctum::actingAs($this->user('sk'));

        $this->postJson("/api/v1/sk/{$sk->id}/submit")
            ->assertOk()
            ->assertJsonPath('module_status', 'tracer_review');

        $this->assertSame(0, PhotoApproval::where('reff_id_pelanggan', '960002')->where('photo_status', 'draft')->count());
    }

    public function test_gas_in_drafts_go_for_review_after_the_ba_is_signed(): void
    {
        $this->customer('960003');
        $gasIn = GasInData::create(['reff_id_pelanggan' => '960003', 'tanggal_gas_in' => now()->toDateString(), 'status' => 'draft']);
        $this->draftPhotos('960003', 'gas_in', $gasIn->getRequiredPhotos());
        $this->signBa('960003', 'ba_gas_in');
        Sanctum::actingAs($this->user('gas_in'));

        $this->postJson("/api/v1/gas-in/{$gasIn->id}/submit")
            ->assertOk()
            ->assertJsonPath('sent', count($gasIn->getRequiredPhotos()));

        $this->assertSame(0, PhotoApproval::where('reff_id_pelanggan', '960003')->where('photo_status', 'draft')->count());
    }

    public function test_submit_still_refuses_a_record_whose_status_forbids_editing(): void
    {
        $this->customer('960004');
        $sk = SkData::create(['reff_id_pelanggan' => '960004', 'tanggal_instalasi' => now()->toDateString(), 'status' => 'draft']);
        DB::table('sk_data')->where('id', $sk->id)->update(['module_status' => 'cgp_review']);
        Sanctum::actingAs($this->user('sk'));

        $this->postJson("/api/v1/sk/{$sk->id}/submit")->assertStatus(422)->assertJsonPath('success', false);
    }

    public function test_the_officer_signing_the_last_ba_sends_the_module_to_the_tracer(): void
    {
        $this->customer('960010');
        $sk = SkData::create(['reff_id_pelanggan' => '960010', 'tanggal_instalasi' => now()->toDateString(), 'status' => 'draft', 'isometric_source' => 'gambar']);
        $this->draftPhotos('960010', 'sk', $sk->getRequiredPhotos());
        $officer = $this->user('sk');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 300 150"><path d="M 20 100 L 60 40 L 100 110 L 140 30" fill="none" stroke="#111827" stroke-width="3"/></svg>';
        $officer = app(UserSignatureService::class)->saveFromBase64($officer, 'data:image/svg+xml;base64,'.base64_encode($svg));
        $this->files[] = (string) $officer->getSignatureAbsolutePath();
        $this->files[] = storage_path('app/signatures/960010/ba_sk_petugas.png');
        $customerSignature = $this->signBa('960010', 'ba_sk', 'pelanggan', $officer->id);

        // Customer signed only: still a draft.
        $this->assertSame(count($sk->getRequiredPhotos()), $this->draftCount('960010'));

        Sanctum::actingAs($officer);
        $this->postJson('/api/v1/tasks/sign', ['items' => [$customerSignature]])->assertOk();

        $this->assertSame(0, $this->draftCount('960010'));
        $this->assertSame('tracer_review', $sk->fresh()->module_status);
    }

    public function test_nothing_is_sent_while_a_ba_or_a_photo_is_missing(): void
    {
        $service = app(BaSignatureService::class);
        $userId = $this->user('sk')->id;

        // Officer signature missing.
        $this->customer('960011');
        $sk = SkData::create(['reff_id_pelanggan' => '960011', 'tanggal_instalasi' => now()->toDateString(), 'status' => 'draft', 'isometric_source' => 'gambar']);
        $this->draftPhotos('960011', 'sk', $sk->getRequiredPhotos());
        $this->signBa('960011', 'ba_sk');
        $this->assertSame(0, $service->submitModuleWhenFullySigned('960011', 'ba_sk', $userId));

        // Every BA signed, but a required photo missing.
        $this->customer('960012');
        $sk = SkData::create(['reff_id_pelanggan' => '960012', 'tanggal_instalasi' => now()->toDateString(), 'status' => 'draft', 'isometric_source' => 'gambar']);
        $this->draftPhotos('960012', 'sk', array_slice($sk->getRequiredPhotos(), 1));
        $this->signBa('960012', 'ba_sk');
        $this->signBa('960012', 'ba_sk', 'petugas');
        $this->assertSame(0, $service->submitModuleWhenFullySigned('960012', 'ba_sk', $userId));
        $this->assertSame(count($sk->getRequiredPhotos()) - 1, $this->draftCount('960012'));

        // Isometric drawn in the web editor: its BA must be signed too.
        $this->customer('960013');
        $sk = SkData::create(['reff_id_pelanggan' => '960013', 'tanggal_instalasi' => now()->toDateString(), 'status' => 'draft', 'isometric_source' => 'aplikasi']);
        $this->draftPhotos('960013', 'sk', $sk->getRequiredPhotos());
        $this->signBa('960013', 'ba_sk');
        $this->signBa('960013', 'ba_sk', 'petugas');
        $this->assertSame(0, $service->submitModuleWhenFullySigned('960013', 'ba_sk', $userId));
    }
}
