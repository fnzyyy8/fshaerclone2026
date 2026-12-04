<?php

namespace Tests\Feature\Api;

use App\Models\Broadcast;
use App\Models\CalonPelanggan;
use App\Models\Project;
use App\Models\SkData;
use App\Models\User;
use App\Services\PhotoApprovalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::create([
            'nama_proyek' => 'Proyek Uji',
            'kode_proyek' => 'API-001',
        ]);
    }

    private function officer(string $role, array $attrs = []): User
    {
        $user = User::factory()->create(array_merge([
            'username' => "user_{$role}",
            'password' => 'secret123',
            'is_active' => true,
        ], $attrs));
        $user->assignRole($role);
        $user->projects()->attach($this->project->id);

        return $user;
    }

    private function tokenFor(User $user): string
    {
        return $user->createToken('test-device')->plainTextToken;
    }

    private function customer(string $reff, string $status = 'lanjut'): CalonPelanggan
    {
        return CalonPelanggan::create([
            'project_id' => $this->project->id,
            'reff_id_pelanggan' => $reff,
            'nama_pelanggan' => 'Pelanggan Uji',
            'alamat' => 'Jl. Uji No. 1',
            'no_telepon' => '081200000000',
            'kelurahan' => 'Uji',
            'kecamatan' => 'Uji',
            'status' => $status,
            'progress_status' => $status === 'pending' ? 'validasi' : 'sk',
            'tanggal_registrasi' => now(),
        ]);
    }

    private function skMaterials(): array
    {
        return [
            'panjang_pipa_gl_medium_m' => 3,
            'qty_elbow_1_2_galvanis' => 2,
            'qty_sockdraft_galvanis_1_2' => 1,
            'qty_ball_valve_1_2' => 1,
            'qty_nipel_selang_1_2' => 1,
            'qty_elbow_reduce_3_4_1_2' => 1,
            'qty_long_elbow_3_4_male_female' => 1,
            'qty_klem_pipa_1_2' => 2,
            'qty_double_nipple_1_2' => 1,
            'qty_seal_tape' => 1,
        ];
    }

    // ---------------- Auth ----------------

    public function test_login_returns_token_and_permissions(): void
    {
        $this->officer('sk');

        $res = $this->postJson('/api/v1/auth/login', [
            'username' => 'user_sk',
            'password' => 'secret123',
            'device_name' => 'Pixel 8',
        ]);

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.permissions.sk', true)
            ->assertJsonPath('user.permissions.sr', false)
            ->assertJsonPath('user.projects.0.id', $this->project->id);

        $this->assertNotEmpty($res->json('token'));
        $this->assertNotNull($res->json('expires_at'));
    }

    public function test_me_lists_the_same_modules_as_the_web_selector(): void
    {
        $user = $this->officer('sk');
        $user->assignRole('jalur');

        $res = $this->withToken($this->tokenFor($user))->getJson('/api/v1/auth/me')->assertOk();

        $this->assertSame(
            ['sk', 'jalur_lowering', 'jalur_joint'],
            collect($res->json('data.modules'))->pluck('key')->all()
        );
        $this->assertSame([true, false, false], collect($res->json('data.modules'))->pluck('mobile')->all());

        // Web selector shows the same cards
        $this->actingAs($user)->withSession(['signature_setup_skipped' => true])->get('/pilih-modul')
            ->assertSee('SK (Sambungan Kompor)')
            ->assertSee('Jalur - Joint')
            ->assertDontSee('Buat Form Gas In');
    }

    public function test_login_rejects_wrong_password_without_revealing_username(): void
    {
        $this->officer('sk');

        $wrongPass = $this->postJson('/api/v1/auth/login', [
            'username' => 'user_sk', 'password' => 'nope', 'device_name' => 'x',
        ]);
        $unknownUser = $this->postJson('/api/v1/auth/login', [
            'username' => 'ghost', 'password' => 'nope', 'device_name' => 'x',
        ]);

        $wrongPass->assertStatus(401);
        $unknownUser->assertStatus(401);
        $this->assertSame($wrongPass->json('message'), $unknownUser->json('message'));
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        $this->officer('sk', ['is_active' => false]);

        $this->postJson('/api/v1/auth/login', [
            'username' => 'user_sk', 'password' => 'secret123', 'device_name' => 'x',
        ])->assertStatus(403);
    }

    public function test_requests_without_token_get_json_401(): void
    {
        // No Accept header on purpose: the API must still answer in JSON.
        $this->get('/api/v1/auth/me')
            ->assertStatus(401)
            ->assertHeader('Content-Type', 'application/json');
    }

    public function test_logout_revokes_the_token(): void
    {
        $user = $this->officer('sk');
        $token = $this->tokenFor($user);

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_token_stops_working_when_user_is_deactivated(): void
    {
        $user = $this->officer('sk');
        $token = $this->tokenFor($user);

        $user->forceFill(['is_active' => false])->save();

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertStatus(403);
        $this->assertSame(0, $user->tokens()->count());
    }

    // ---------------- Roles & customers ----------------

    public function test_role_middleware_answers_json_403_for_other_modules(): void
    {
        $token = $this->tokenFor($this->officer('sk'));

        $this->withToken($token)->getJson('/api/v1/sr')
            ->assertStatus(403)
            ->assertJsonPath('success', false);
    }

    public function test_customer_list_is_json_and_scoped_to_user_projects(): void
    {
        $this->customer('900001');

        $otherProject = Project::create(['nama_proyek' => 'Lain', 'kode_proyek' => 'API-002']);
        CalonPelanggan::create([
            'project_id' => $otherProject->id, 'reff_id_pelanggan' => '900099',
            'nama_pelanggan' => 'Proyek Lain', 'alamat' => 'X', 'no_telepon' => '0812',
            'status' => 'lanjut', 'progress_status' => 'sk', 'tanggal_registrasi' => now(),
        ]);

        $token = $this->tokenFor($this->officer('sk'));

        $res = $this->withToken($token)->getJson('/api/v1/customers');

        $res->assertOk()->assertJsonPath('success', true);
        $this->assertSame(['900001'], collect($res->json('data.data'))->pluck('reff_id_pelanggan')->all());
    }

    public function test_customer_inputer_can_register_customer_as_pending(): void
    {
        $token = $this->tokenFor($this->officer('customer_inputer'));

        $this->withToken($token)->postJson('/api/v1/customers', [
            'reff_id_pelanggan' => '900002',
            'nama_pelanggan' => 'Baru',
            'alamat' => 'Jl. Baru',
            'no_telepon' => '081234',
            // project_id is filled in automatically: the user has one project
            'status' => 'lanjut', // must be ignored for this role
        ])->assertCreated();

        // Numeric reff ids are zero-padded to 8 digits by ReffIdHelper::normalize
        $this->assertSame('pending', CalonPelanggan::where('reff_id_pelanggan', '00900002')->value('status'));
    }

    // ---------------- SK module ----------------

    public function test_sk_cannot_be_created_for_unvalidated_customer(): void
    {
        $this->customer('900003', 'pending');
        $token = $this->tokenFor($this->officer('sk'));

        $this->withToken($token)->postJson('/api/v1/sk', array_merge([
            'reff_id_pelanggan' => '900003',
            'tanggal_instalasi' => now()->toDateString(),
        ], $this->skMaterials()))->assertStatus(422);

        $this->assertSame(0, SkData::count());
    }

    public function test_sk_create_lookup_and_form(): void
    {
        $this->customer('900004');
        $user = $this->officer('sk');
        $token = $this->tokenFor($user);

        $created = $this->withToken($token)->postJson('/api/v1/sk', array_merge([
            'reff_id_pelanggan' => '900004',
            'tanggal_instalasi' => now()->toDateString(),
        ], $this->skMaterials()))->assertCreated();

        $skId = $created->json('data.id');
        $this->assertSame($user->id, SkData::find($skId)->created_by);

        $this->withToken($token)->getJson('/api/v1/sk/by-reff/900004')
            ->assertOk()->assertJsonPath('data.id', $skId);

        $this->withToken($token)->getJson("/api/v1/sk/{$skId}")
            ->assertOk()->assertJsonPath('id', $skId);

        $form = $this->withToken($token)->getJson('/api/v1/modules/sk/form')->assertOk();
        $this->assertNotEmpty($form->json('data.photo_slots'));
        $this->assertContains('panjang_pipa_gl_medium_m', collect($form->json('data.material_fields'))->pluck('field'));
    }

    public function test_sk_photo_draft_upload_is_attributed_to_token_user(): void
    {
        $this->customer('900005');
        $user = $this->officer('sk');
        $sk = SkData::create(array_merge([
            'reff_id_pelanggan' => '900005',
            'tanggal_instalasi' => now()->toDateString(),
            'status' => SkData::STATUS_DRAFT,
            'created_by' => $user->id,
        ], $this->skMaterials()));

        $svc = Mockery::mock(PhotoApprovalService::class);
        $svc->shouldReceive('uploadDraftOnly')
            ->once()
            ->withArgs(fn ($module, $reff, $slot, $file, $uploadedBy) => $module === 'SK'
                && $reff === '900005' && $slot === 'pneumatic_start' && $uploadedBy === $user->id)
            ->andReturn(['success' => true, 'photo_id' => 77]);
        $this->app->instance(PhotoApprovalService::class, $svc);

        $this->withToken($this->tokenFor($user))
            ->post("/api/v1/sk/{$sk->id}/photos/draft", [
                'slot_type' => 'pneumatic_start',
                'file' => UploadedFile::fake()->image('foto.jpg'),
            ])
            ->assertCreated()
            ->assertJsonPath('photo_id', 77);
    }

    private function broadcast(array $attrs): Broadcast
    {
        return Broadcast::create(array_merge([
            'title' => 'Info',
            'display_mode' => Broadcast::MODE_ONCE,
            'audience' => Broadcast::AUDIENCE_ALL,
            'expires_at' => now()->addDay(),
        ], $attrs));
    }

    public function test_broadcasts_list_pending_and_closing_hides_once_broadcast(): void
    {
        $user = $this->officer('sk', ['last_login' => now()->subMinute()]);
        $other = $this->officer('sr', ['username' => 'other_sr']);

        $once = $this->broadcast(['message' => 'Halo']);
        $this->broadcast(['title' => 'Lama', 'expires_at' => now()->subMinute()]);
        $selected = $this->broadcast([
            'title' => 'Khusus',
            'display_mode' => Broadcast::MODE_EVERY_LOGIN,
            'audience' => Broadcast::AUDIENCE_SELECTED,
        ]);
        $selected->recipients()->sync([$other->id]);

        $token = $this->tokenFor($user);

        $this->withToken($token)->getJson('/api/v1/broadcasts')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $once->id)
            ->assertJsonPath('data.0.message', 'Halo')
            ->assertJsonPath('data.0.image_path', null);

        $this->withToken($token)->postJson("/api/v1/broadcasts/{$once->id}/seen")
            ->assertOk()
            ->assertJsonPath('recorded', true);

        $this->withToken($token)->getJson('/api/v1/broadcasts')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_broadcast_image_only_for_addressed_users(): void
    {
        Storage::fake('public');
        $user = $this->officer('sk');
        $other = $this->officer('sr', ['username' => 'other_sr']);

        $path = UploadedFile::fake()->image('b.jpg')->store('broadcasts', 'public');
        $broadcast = $this->broadcast([
            'image_path' => $path,
            'display_mode' => Broadcast::MODE_EVERY_LOGIN,
            'audience' => Broadcast::AUDIENCE_SELECTED,
        ]);
        $broadcast->recipients()->sync([$user->id]);

        $this->withToken($this->tokenFor($user))->getJson('/api/v1/broadcasts')
            ->assertJsonPath('data.0.image_path', "/api/v1/broadcasts/{$broadcast->id}/image");

        $this->withToken($this->tokenFor($user))
            ->get("/api/v1/broadcasts/{$broadcast->id}/image")
            ->assertOk();

        $this->app['auth']->forgetGuards();

        $this->withToken($this->tokenFor($other))
            ->getJson("/api/v1/broadcasts/{$broadcast->id}/image")
            ->assertNotFound();
    }
}
