<?php

namespace Tests\Feature\Api;

use App\Events\ProjectsChanged;
use App\Models\Broadcast;
use App\Models\CalonPelanggan;
use App\Models\Project;
use App\Models\SkData;
use App\Models\User;
use App\Services\FileUploadService;
use App\Services\PhotoApprovalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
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
            ->assertJsonPath('message', 'Login berhasil')
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.permissions.sk', true)
            ->assertJsonPath('data.user.permissions.sr', false)
            ->assertJsonPath('data.user.projects.0.id', $this->project->id);

        $this->assertNotEmpty($res->json('data.token'));
        $this->assertNotNull($res->json('data.expires_at'));
        // Moved into data: nothing left at the top level
        $this->assertNull($res->json('token'));
        $this->assertNull($res->json('user'));
    }

    public function test_me_lists_the_same_modules_as_the_web_selector(): void
    {
        $user = $this->officer('sk');
        $user->assignRole('jalur');

        $res = $this->withToken($this->tokenFor($user))->getJson('/api/v1/auth/me')->assertOk();

        // JALUR DINONAKTIFKAN: jalur_lowering dan jalur_joint tidak ikut selama modul Jalur dimatikan.
        $this->assertSame(['sk'], collect($res->json('data.modules'))->pluck('key')->all());
        $this->assertSame([true], collect($res->json('data.modules'))->pluck('mobile')->all());

        // Web selector shows the same cards
        $this->actingAs($user)->withSession(['signature_setup_skipped' => true])->get('/pilih-modul')
            ->assertSee('SK (Sambungan Kompor)')
            ->assertDontSee('Jalur - Joint') // JALUR DINONAKTIFKAN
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

        $wrongPass->assertStatus(401)->assertJsonPath('success', false);
        $unknownUser->assertStatus(401);
        $this->assertSame('Username atau password salah', $wrongPass->json('message'));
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

    public function test_admin_can_edit_customer_from_the_app(): void
    {
        $this->customer('900010', 'pending');
        $token = $this->tokenFor($this->officer('admin'));

        $this->withToken($token)->putJson('/api/v1/customers/900010', [
            'reff_id_pelanggan' => '900010',
            'nama_pelanggan' => 'Nama Baru',
            'no_telepon' => 'bukan-nomor!',
        ])->assertStatus(422)->assertJsonValidationErrors(['no_telepon']);

        $this->withToken($token)->putJson('/api/v1/customers/900010', [
            'reff_id_pelanggan' => '900010',
            'nama_pelanggan' => 'Nama Baru',
            'no_telepon' => '0812 3456',
        ])->assertOk()->assertJsonPath('success', true);

        $customer = CalonPelanggan::find('900010');
        $this->assertSame('Nama Baru', $customer->nama_pelanggan);
        // Editing data does not validate the customer.
        $this->assertSame('pending', $customer->status);
    }

    public function test_customer_inputer_cannot_edit_validate_or_delete(): void
    {
        $this->customer('900011', 'pending');
        $token = $this->tokenFor($this->officer('customer_inputer'));

        $this->withToken($token)->putJson('/api/v1/customers/900011', ['nama_pelanggan' => 'X'])->assertStatus(403);
        $this->withToken($token)->postJson('/api/v1/customers/900011/validate')->assertStatus(403);
        $this->withToken($token)->deleteJson('/api/v1/customers/900011')->assertStatus(403);
    }

    public function test_tracer_can_validate_and_reject_customers(): void
    {
        $this->customer('900012', 'pending');
        $this->customer('900013', 'pending');
        $token = $this->tokenFor($this->officer('tracer'));

        $this->withToken($token)->postJson('/api/v1/customers/900012/validate', ['notes' => 'Data lengkap'])
            ->assertOk()->assertJsonPath('success', true);
        $this->assertSame('lanjut', CalonPelanggan::find('900012')->status);

        // Validating twice is refused.
        $this->withToken($token)->postJson('/api/v1/customers/900012/validate')->assertStatus(422);

        // Rejecting needs a reason.
        $this->withToken($token)->postJson('/api/v1/customers/900013/reject', [])
            ->assertStatus(422)->assertJsonValidationErrors(['notes']);
        $this->withToken($token)->postJson('/api/v1/customers/900013/reject', ['notes' => 'Alamat di luar jalur'])
            ->assertOk();
        $this->assertSame('batal', CalonPelanggan::find('900013')->status);
    }

    public function test_validation_succeeds_even_when_reverb_is_unreachable(): void
    {
        // Reverb not running (e.g. a laptop without `php artisan reverb:start`): nothing listens on port 1.
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => '1',
            'broadcasting.connections.reverb.options' => [
                'host' => '127.0.0.1', 'port' => 1, 'scheme' => 'http', 'useTLS' => false,
            ],
        ]);
        $this->customer('900015', 'pending');
        $token = $this->tokenFor($this->officer('tracer'));

        $this->withToken($token)->postJson('/api/v1/customers/900015/validate')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame('lanjut', CalonPelanggan::find('900015')->status);
    }

    public function test_only_admin_like_can_delete_customer(): void
    {
        $this->customer('900014');

        $this->withToken($this->tokenFor($this->officer('tracer')))
            ->deleteJson('/api/v1/customers/900014')->assertStatus(403);

        $this->app['auth']->forgetGuards();
        $this->withToken($this->tokenFor($this->officer('admin')))
            ->deleteJson('/api/v1/customers/900014')->assertOk()->assertJsonPath('success', true);

        $this->assertNull(CalonPelanggan::find('900014'));
    }

    // ---------------- Projects ----------------

    private function projectPayload(array $overrides = []): array
    {
        return array_merge([
            'nama_proyek' => 'Proyek Mobile',
            'kode_proyek' => 'mob-001',
            'nomor_spk' => '001/SPK/2026',
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-31',
            'regions' => [
                ['provinsi' => 'DI Yogyakarta', 'kota_kabupaten' => 'Sleman', 'kecamatan' => 'Depok', 'kelurahan' => 'Caturtunggal'],
            ],
        ], $overrides);
    }

    public function test_super_admin_can_create_project_from_the_app(): void
    {
        $token = $this->tokenFor($this->officer('super_admin'));

        // The app's offline queue sends multipart fields such as regions[0][provinsi].
        $this->withToken($token)
            ->post('/api/v1/projects', $this->projectPayload(), ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.kode_proyek', 'MOB-001');

        $project = Project::where('kode_proyek', 'MOB-001')->firstOrFail();
        $this->assertSame('Caturtunggal', $project->regions()->value('kelurahan'));

        $this->withToken($token)->getJson('/api/v1/projects')
            ->assertOk()
            ->assertJsonFragment(['kode_proyek' => 'MOB-001']);
    }

    public function test_create_project_validates_duplicate_code_and_regions(): void
    {
        $token = $this->tokenFor($this->officer('super_admin'));

        $this->withToken($token)
            ->postJson('/api/v1/projects', $this->projectPayload(['kode_proyek' => 'API-001', 'regions' => []]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['kode_proyek', 'regions']);
    }

    public function test_only_super_admin_can_create_project(): void
    {
        $token = $this->tokenFor($this->officer('admin'));

        $this->withToken($token)
            ->postJson('/api/v1/projects', $this->projectPayload())
            ->assertStatus(403);

        $this->assertFalse(Project::where('kode_proyek', 'MOB-001')->exists());
    }

    public function test_super_admin_can_edit_project_from_the_app_without_losing_spks(): void
    {
        $token = $this->tokenFor($this->officer('super_admin'));
        $this->withToken($token)->postJson('/api/v1/projects', $this->projectPayload())->assertCreated();
        $project = Project::where('kode_proyek', 'MOB-001')->firstOrFail();
        $project->update(['has_padukuhan_detail' => true, 'is_active' => false]);
        $project->spks()->create(['judul_spk' => 'SPK Pertama', 'urutan' => 0]);

        $this->withToken($token)->getJson("/api/v1/projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('data.tanggal_mulai', '2026-12-01')
            ->assertJsonPath('data.regions.0.kelurahan', 'Caturtunggal');

        // Same multipart shape as the app's offline queue (POST + _method=PUT).
        $this->withToken($token)
            ->post("/api/v1/projects/{$project->id}", $this->projectPayload([
                '_method' => 'PUT',
                'nama_proyek' => 'Proyek Mobile Baru',
                'regions' => [
                    ['provinsi' => 'DI Yogyakarta', 'kota_kabupaten' => 'Sleman', 'kecamatan' => 'Depok', 'kelurahan' => 'Condongcatur', 'padukuhan' => 'Gejayan'],
                ],
            ]), ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.nama_proyek', 'Proyek Mobile Baru');

        $project->refresh();
        $this->assertSame(1, $project->spks()->count());
        $this->assertTrue((bool) $project->has_padukuhan_detail);
        $this->assertFalse((bool) $project->is_active);
        $this->assertSame('Gejayan', $project->regions()->value('padukuhan'));
    }

    public function test_project_changes_are_broadcast_for_realtime_lists(): void
    {
        Event::fake([ProjectsChanged::class]);
        $token = $this->tokenFor($this->officer('super_admin'));

        $this->withToken($token)->postJson('/api/v1/projects', $this->projectPayload())->assertCreated();
        $project = Project::where('kode_proyek', 'MOB-001')->firstOrFail();
        $this->withToken($token)->deleteJson("/api/v1/projects/{$project->id}")->assertOk();

        Event::assertDispatched(ProjectsChanged::class, fn ($e) => $e->projectId === $project->id && $e->action === 'created');
        Event::assertDispatched(ProjectsChanged::class, fn ($e) => $e->projectId === $project->id && $e->action === 'deleted');
    }

    public function test_super_admin_can_delete_project_and_others_cannot(): void
    {
        $admin = $this->tokenFor($this->officer('super_admin'));
        $this->withToken($admin)->postJson('/api/v1/projects', $this->projectPayload())->assertCreated();
        $project = Project::where('kode_proyek', 'MOB-001')->firstOrFail();

        // The guard remembers the last user between requests in one test; switch users cleanly.
        $this->app['auth']->forgetGuards();
        $this->withToken($this->tokenFor($this->officer('admin')))
            ->deleteJson("/api/v1/projects/{$project->id}")
            ->assertStatus(403);

        $this->app['auth']->forgetGuards();
        $this->withToken($admin)->deleteJson("/api/v1/projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSoftDeleted($project);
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

    public function test_sk_photo_upload_without_ai_fields_goes_to_tracer_review(): void
    {
        $this->customer('900006');
        $user = $this->officer('sk');
        $sk = SkData::create(array_merge([
            'reff_id_pelanggan' => '900006',
            'tanggal_instalasi' => now()->toDateString(),
            'status' => SkData::STATUS_DRAFT,
            'created_by' => $user->id,
        ], $this->skMaterials()));

        $uploader = Mockery::mock(FileUploadService::class);
        $uploader->shouldReceive('existingPhotoIds')->andReturn([]);
        $uploader->shouldReceive('deleteExistingPhoto')->andReturnNull();
        $uploader->shouldReceive('uploadPhoto')->once()->andReturn([
            'url' => 'https://example.test/foto.jpg',
            'disk' => 'public',
            'path' => 'sk/900006/foto.jpg',
        ]);
        $this->app->instance(FileUploadService::class, $uploader);

        // The app sends no ai_passed; this used to store the photo as ai_rejected.
        $this->withToken($this->tokenFor($user))
            ->post("/api/v1/sk/{$sk->id}/photos", [
                'slot_type' => 'pneumatic_start',
                'file' => UploadedFile::fake()->image('foto.jpg'),
            ])
            ->assertSuccessful();

        $this->assertDatabaseHas('photo_approvals', [
            'reff_id_pelanggan' => '900006',
            'module_name' => 'sk',
            'photo_field_name' => 'pneumatic_start',
            'photo_status' => 'tracer_pending',
            'rejection_reason' => null,
        ]);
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
            ->assertJsonPath('data.recorded', true);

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

    public function test_idempotency_key_replays_post_response_without_duplicating_or_failing(): void
    {
        $user = $this->officer('customer_inputer');
        $token = $this->tokenFor($user);
        $this->project->regions()->create([
            'provinsi' => 'DI Yogyakarta',
            'kota_kabupaten' => 'Sleman',
            'kecamatan' => 'Depok',
            'kelurahan' => 'Caturtunggal',
        ]);

        $payload = [
            'project_id' => $this->project->id,
            'reff_id_pelanggan' => '12345',
            'nama_pelanggan' => 'Budi Santoso',
            'alamat' => 'Jl. Kaliurang Km 5',
            'no_telepon' => '081234567890',
            'provinsi' => 'DI Yogyakarta',
            'kota_kabupaten' => 'Sleman',
            'kecamatan' => 'Depok',
            'kelurahan' => 'Caturtunggal',
        ];

        $first = $this->withToken($token)
            ->withHeader('Idempotency-Key', 'offline-item-uuid-1')
            ->postJson('/api/v1/customers', $payload)
            ->assertCreated();

        $replay = $this->withToken($token)
            ->withHeader('Idempotency-Key', 'offline-item-uuid-1')
            ->postJson('/api/v1/customers', $payload)
            ->assertCreated();

        $replay->assertHeader('X-Idempotent-Replay', 'true')
            ->assertJsonPath('data.reff_id_pelanggan', $first->json('data.reff_id_pelanggan'));

        $this->assertSame(1, CalonPelanggan::where('reff_id_pelanggan', '00012345')->count());

        $this->withToken($token)
            ->withHeader('Idempotency-Key', 'offline-item-uuid-1')
            ->postJson('/api/v1/customers', array_merge($payload, ['nama_pelanggan' => 'Berbeda']))
            ->assertStatus(409);
    }

    public function test_optimistic_locking_rejects_stale_expected_updated_at_on_update(): void
    {
        $admin = $this->officer('super_admin');
        $token = $this->tokenFor($admin);
        $customer = $this->customer('00999888', 'pending');
        $staleTimestamp = $customer->updated_at->copy()->subMinute()->toIso8601String();

        $this->withToken($token)
            ->putJson("/api/v1/customers/{$customer->reff_id_pelanggan}", [
                'nama_pelanggan' => 'Nama Lama Offline',
                'expected_updated_at' => $staleTimestamp,
            ])
            ->assertStatus(409);

        $this->withToken($token)
            ->putJson("/api/v1/customers/{$customer->reff_id_pelanggan}", [
                'nama_pelanggan' => 'Nama Baru Valid',
                'expected_updated_at' => $customer->updated_at->toIso8601String(),
            ])
            ->assertOk()
            ->assertJsonPath('data.nama_pelanggan', 'Nama Baru Valid');
    }
}
