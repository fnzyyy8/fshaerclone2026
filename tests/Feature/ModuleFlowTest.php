<?php

namespace Tests\Feature;

use App\Jobs\OrganizeApprovedPhotos;
use App\Models\BaReview;
use App\Models\CalonPelanggan;
use App\Models\GasInData;
use App\Models\PhotoApproval;
use App\Models\Project;
use App\Models\SkData;
use App\Models\SrData;
use App\Models\User;
use App\Services\FileUploadService;
use App\Services\PhotoApprovalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Tests\TestCase;

/**
 * SK / SR / Gas In from input to tracer and CGP approval: photo uploads, draft submit,
 * approval gates, customer progress and the clean-up of records deleted before deleting was permanent.
 */
class ModuleFlowTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::create(['nama_proyek' => 'Proyek Uji', 'kode_proyek' => 'FLOW-001']);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['username' => "user_{$role}", 'is_active' => true]);
        $user->assignRole($role);
        $user->projects()->attach($this->project->id);

        return $user;
    }

    private function customer(string $reff): CalonPelanggan
    {
        return CalonPelanggan::create([
            'project_id' => $this->project->id,
            'reff_id_pelanggan' => $reff,
            'nama_pelanggan' => 'Pelanggan Uji',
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

    private function sk(string $reff, string $moduleStatus = 'draft'): SkData
    {
        $sk = SkData::create(['reff_id_pelanggan' => $reff, 'tanggal_instalasi' => now()->toDateString(), 'status' => 'draft']);
        DB::table('sk_data')->where('id', $sk->id)->update(['module_status' => $moduleStatus]);

        return $sk->refresh();
    }

    /** One photo per slot, all with the same status. */
    private function photos(string $reff, string $module, array $slots, string $status): void
    {
        foreach ($slots as $slot) {
            PhotoApproval::create([
                'reff_id_pelanggan' => $reff,
                'module_name' => $module,
                'photo_field_name' => $slot,
                'photo_url' => "https://example.test/{$reff}/{$slot}.jpg",
                'photo_status' => $status,
                'tracer_approved_at' => in_array($status, ['tracer_approved', 'cgp_pending', 'cgp_approved'], true) ? now() : null,
                'uploaded_at' => now(),
            ]);
        }
    }

    private function slots(string $configKey): array
    {
        return array_keys((array) config("aergas_photos.modules.{$configKey}.slots"));
    }

    // ---------------- Upload ----------------

    public function test_a_failed_upload_answers_422_and_keeps_the_old_photo(): void
    {
        $this->customer('950001');
        $sk = $this->sk('950001');
        $this->photos('950001', 'sk', ['pneumatic_start'], 'draft');

        $uploader = Mockery::mock(FileUploadService::class);
        $uploader->shouldReceive('existingPhotoIds')->andReturn([5]);
        $uploader->shouldReceive('uploadPhoto')->once()->andThrow(new \RuntimeException('Disk penuh'));
        $uploader->shouldNotReceive('deleteExistingPhoto');
        $this->app->instance(FileUploadService::class, $uploader);

        $this->actingAs($this->user('sk'))
            ->post("/api/v1/sk/{$sk->id}/photos", ['slot_type' => 'pneumatic_start', 'file' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertDatabaseHas('photo_approvals', ['reff_id_pelanggan' => '950001', 'photo_field_name' => 'pneumatic_start', 'photo_status' => 'draft']);
    }

    public function test_a_field_account_cannot_upload_to_a_record_in_review(): void
    {
        $this->customer('950002');
        $sk = $this->sk('950002', 'cgp_review');

        $this->actingAs($this->user('sk'))
            ->post("/api/v1/sk/{$sk->id}/photos/draft", ['slot_type' => 'valve', 'file' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_a_work_date_in_the_future_is_refused(): void
    {
        $this->customer('950003');
        $sk = $this->sk('950003');

        $this->actingAs($this->user('admin'))
            ->putJson("/api/v1/sk/{$sk->id}", ['tanggal_instalasi' => now()->addDays(3)->toDateString()])
            ->assertStatus(422)
            ->assertJsonValidationErrors('tanggal_instalasi');
    }

    public function test_a_signed_ba_gas_in_locks_the_gas_in_record(): void
    {
        $this->customer('950004');
        $gasIn = GasInData::create(['reff_id_pelanggan' => '950004', 'tanggal_gas_in' => now()->toDateString(), 'status' => 'draft']);
        $path = 'signatures/950004/ba_gas_in_test.png';
        @mkdir(dirname(storage_path("app/{$path}")), 0777, true);
        file_put_contents(storage_path("app/{$path}"), 'png');
        DB::table('ba_signatures')->insert(['reff_id_pelanggan' => '950004', 'ba_type' => 'ba_gas_in', 'signer_role' => 'pelanggan', 'signature_path' => $path, 'signed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        try {
            $this->actingAs($this->user('admin'))
                ->putJson("/api/v1/gas-in/{$gasIn->id}", ['tanggal_gas_in' => now()->toDateString()])
                ->assertStatus(422)
                ->assertJsonPath('success', false);
        } finally {
            @unlink(storage_path("app/{$path}"));
        }
    }

    // ---------------- Draft submit ----------------

    public function test_submit_sends_the_draft_photos_for_review_once_complete(): void
    {
        $this->customer('950010');
        $sk = $this->sk('950010');
        $this->photos('950010', 'sk', $this->slots('SK'), 'draft');

        $this->actingAs($this->user('sk'))->postJson("/api/v1/sk/{$sk->id}/submit")
            ->assertOk()
            ->assertJsonPath('sent', count($this->slots('SK')))
            ->assertJsonPath('module_status', 'tracer_review');

        $this->assertSame(0, PhotoApproval::where('reff_id_pelanggan', '950010')->where('photo_status', 'draft')->count());
    }

    public function test_submit_refuses_an_incomplete_record(): void
    {
        $this->customer('950011');
        $sk = $this->sk('950011');
        $this->photos('950011', 'sk', ['pneumatic_start'], 'draft');

        $this->actingAs($this->user('sk'))->postJson("/api/v1/sk/{$sk->id}/submit")->assertStatus(422);

        $this->assertDatabaseHas('photo_approvals', ['reff_id_pelanggan' => '950011', 'photo_status' => 'draft']);
    }

    // ---------------- Approval gates ----------------

    public function test_the_tracer_cannot_approve_a_draft_photo(): void
    {
        $this->customer('950020');
        $this->sk('950020');
        $this->photos('950020', 'sk', ['pneumatic_start'], 'draft');
        $photo = PhotoApproval::where('reff_id_pelanggan', '950020')->first();

        $this->expectException(\Exception::class);
        app(PhotoApprovalService::class)->approvePhotoByTracer($photo, $this->user('tracer')->id);
    }

    /**
     * A BA signed by the customer while the photos are still drafts (not sent by the field team)
     * must not put the module in tracer review: it stays a draft until the photos are submitted.
     */
    public function test_a_signed_ba_does_not_send_a_module_with_draft_photos_for_review(): void
    {
        $this->customer('950023');
        $sk = $this->sk('950023');
        $this->photos('950023', 'sk', $this->slots('SK'), 'draft');
        BaReview::create(['reff_id_pelanggan' => '950023', 'module_name' => 'sk', 'ba_type' => 'ba_sk', 'review_status' => BaReview::STATUS_TRACER_PENDING]);

        $this->assertSame('draft', $sk->refresh()->syncModuleStatusFromPhotos());

        $this->actingAs($this->user('tracer'))
            ->withSession(['signature_setup_skipped' => true])
            ->get('/approvals/tracer/customers')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('customers.data.0.reff_id_pelanggan', '950023')
                ->where('customers.data.0.modules.0.state', 'none')
                ->where('customers.data.0.modules.0.text', 'Draft'));

        // Submitted: now the photos and the BA wait for the tracer.
        PhotoApproval::where('reff_id_pelanggan', '950023')->update(['photo_status' => 'tracer_pending']);
        $this->assertSame('tracer_review', $sk->refresh()->syncModuleStatusFromPhotos());
    }

    /** Modules saved in tracer review under the old rule go back to draft when the migration runs. */
    public function test_the_migration_puts_modules_in_review_with_draft_photos_back_to_draft(): void
    {
        $this->customer('950024');
        $stale = $this->sk('950024', 'tracer_review');
        $this->photos('950024', 'sk', $this->slots('SK'), 'draft');
        BaReview::create(['reff_id_pelanggan' => '950024', 'module_name' => 'sk', 'ba_type' => 'ba_sk', 'review_status' => BaReview::STATUS_TRACER_PENDING]);

        $this->customer('950025');
        $submitted = $this->sk('950025', 'tracer_review');
        $this->photos('950025', 'sk', $this->slots('SK'), 'tracer_pending');

        (require database_path('migrations/2026_12_18_090000_recalc_modules_in_review_with_draft_photos.php'))->up();

        $this->assertSame('draft', $stale->refresh()->module_status);
        $this->assertSame('tracer_review', $submitted->refresh()->module_status);
    }

    public function test_a_module_rejected_by_the_tracer_stays_rejected_after_a_recalc(): void
    {
        $this->customer('950021');
        $sk = $this->sk('950021');
        $this->photos('950021', 'sk', ['pneumatic_start', 'valve'], 'tracer_pending');

        app(PhotoApprovalService::class)->rejectModuleByTracer($sk, 'sk', $this->user('tracer')->id, 'Foto kurang');

        $this->assertSame('rejected', $sk->refresh()->syncModuleStatusFromPhotos());
    }

    public function test_the_cgp_waits_until_the_tracer_approved_every_required_photo(): void
    {
        $this->customer('950022');
        $this->sk('950022');
        $this->photos('950022', 'sk', ['pneumatic_start'], 'tracer_approved');
        $photo = PhotoApproval::where('reff_id_pelanggan', '950022')->first();

        $this->expectException(\Exception::class);
        app(PhotoApprovalService::class)->approveByCgp($photo->id, $this->user('admin')->id);
    }

    public function test_the_cgp_module_approval_leaves_moving_the_photos_to_the_queue(): void
    {
        Queue::fake();
        $this->customer('950023');
        $this->sk('950023');
        $this->photos('950023', 'sk', $this->slots('SK'), 'cgp_pending');

        $this->actingAs($this->user('cgp'))
            ->postJson('/approvals/cgp/modules/approve', ['reff_id' => '950023', 'module' => 'sk'])
            ->assertOk()
            ->assertJsonPath('success', true);

        Queue::assertPushed(OrganizeApprovedPhotos::class, fn ($job) => $job->reffId === '950023' && $job->module === 'sk');
        $this->assertSame(0, PhotoApproval::where('reff_id_pelanggan', '950023')->whereNotNull('organized_at')->count());
    }

    // ---------------- Customer progress ----------------

    public function test_progress_reaches_done_and_goes_back_down_on_a_reject(): void
    {
        $customer = $this->customer('950030');
        $sk = $this->sk('950030');
        $sr = SrData::create(['reff_id_pelanggan' => '950030', 'tanggal_pemasangan' => now()->toDateString(), 'status' => 'draft']);
        $gasIn = GasInData::create(['reff_id_pelanggan' => '950030', 'tanggal_gas_in' => now()->toDateString(), 'status' => 'draft']);
        $this->photos('950030', 'sk', $this->slots('SK'), 'cgp_approved');
        $this->photos('950030', 'sr', $this->slots('SR'), 'cgp_approved');
        $this->photos('950030', 'gas_in', $this->slots('GAS_IN'), 'cgp_approved');

        $sk->syncModuleStatusFromPhotos();
        $sr->syncModuleStatusFromPhotos();
        $gasIn->syncModuleStatusFromPhotos();

        $customer->refresh();
        $this->assertSame('done', $customer->progress_status);
        $this->assertEquals(100, (float) $customer->progress_percentage);

        PhotoApproval::where('reff_id_pelanggan', '950030')->where('module_name', 'sr')->limit(1)->update(['photo_status' => 'cgp_rejected']);
        $sr->refresh()->syncModuleStatusFromPhotos();

        // SR is rejected again, SK is still completed.
        $this->assertSame('sr', $customer->refresh()->progress_status);
    }

    // ---------------- Clean-up of old soft deletes ----------------

    public function test_the_purge_command_removes_old_soft_deleted_records_and_their_leftovers(): void
    {
        $this->customer('950040');
        $sk = $this->sk('950040');
        $this->photos('950040', 'sk', ['pneumatic_start'], 'cgp_approved');
        $sk->delete(); // soft delete, as before the fix

        $this->artisan('aergas:purge-deleted-modules', ['--dry-run' => true])->assertSuccessful();
        $this->assertDatabaseHas('photo_approvals', ['reff_id_pelanggan' => '950040', 'module_name' => 'sk']);

        $this->artisan('aergas:purge-deleted-modules')->assertSuccessful();
        $this->assertDatabaseMissing('sk_data', ['id' => $sk->id]);
        $this->assertDatabaseMissing('photo_approvals', ['reff_id_pelanggan' => '950040', 'module_name' => 'sk']);
    }
}
