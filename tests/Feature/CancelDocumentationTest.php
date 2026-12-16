<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BaArchive;
use App\Models\BaReview;
use App\Models\BaSignature;
use App\Models\CalonPelanggan;
use App\Models\FileStorage;
use App\Models\IsometricDrawing;
use App\Models\Notification;
use App\Models\PhotoApproval;
use App\Models\Project;
use App\Models\SkData;
use App\Models\SrData;
use App\Models\User;
use App\Services\ModuleRecordService;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Super admin "Batalkan Dokumentasi" on the customer detail page: every photo of one module
 * leaves the database and the disk, the module's BA signatures go too and the record goes back to draft.
 */
class CancelDocumentationTest extends TestCase
{
    use RefreshDatabase;

    private const REFF = '960001';

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
        $this->project = Project::create(['nama_proyek' => 'Proyek Uji', 'kode_proyek' => 'CDOC-001']);

        CalonPelanggan::create([
            'project_id' => $this->project->id,
            'reff_id_pelanggan' => self::REFF,
            'nama_pelanggan' => 'Pelanggan Uji',
            'alamat' => 'Jl. Uji No. 1',
            'no_telepon' => '081200000000',
            'status' => 'lanjut',
            'progress_status' => 'sk',
            'tanggal_registrasi' => now(),
            'validated_at' => now(),
        ]);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['username' => "user_{$role}", 'is_active' => true]);
        $user->assignRole($role);
        $user->projects()->attach($this->project->id);

        return $user;
    }

    /** SK completed by CGP: every required photo approved, a file for each on the disk. */
    private function completedSk(): SkData
    {
        $uploader = User::factory()->create(['username' => 'uploader']);
        $sk = SkData::create(['reff_id_pelanggan' => self::REFF, 'tanggal_instalasi' => now()->toDateString(), 'status' => 'draft']);

        foreach ($sk->getRequiredPhotos() as $slot) {
            $path = 'aergas/SK/'.self::REFF."__pelanggan_uji/{$slot}.jpg";
            Storage::disk('public')->put($path, 'jpg');
            PhotoApproval::create([
                'reff_id_pelanggan' => self::REFF,
                'module_name' => 'sk',
                'photo_field_name' => $slot,
                'photo_url' => "/storage/{$path}",
                'storage_path' => $path,
                'photo_status' => 'cgp_approved',
                'tracer_approved_at' => now(),
                'cgp_approved_at' => now(),
                'uploaded_at' => now(),
            ]);
            FileStorage::create([
                'reff_id_pelanggan' => self::REFF,
                'module_name' => 'sk',
                'field_name' => $slot,
                'original_filename' => "{$slot}.jpg",
                'stored_filename' => "{$slot}.jpg",
                'file_path' => $path,
                'mime_type' => 'image/jpeg',
                'file_size' => 3,
                'file_hash' => hash('sha256', $slot),
                'uploaded_by' => $uploader->id,
            ]);
        }

        DB::table('sk_data')->where('id', $sk->id)->update([
            'status' => SkData::STATUS_COMPLETED,
            'module_status' => 'completed',
            'overall_photo_status' => 'completed',
            'tracer_approved_at' => now(),
            'cgp_approved_at' => now(),
        ]);

        return $sk->refresh();
    }

    private function signature(string $baType): void
    {
        BaSignature::create([
            'reff_id_pelanggan' => self::REFF,
            'ba_type' => $baType,
            'signer_role' => 'pelanggan',
            'signature_path' => 'ba-signatures/'.self::REFF."/{$baType}.png",
            'signed_at' => now(),
        ]);
    }

    private function cancel(User $user, string $module = 'sk', array $data = ['reason' => 'Foto salah pelanggan'])
    {
        return $this->actingAs($user)->postJson('/customers/'.self::REFF."/documentation/{$module}/cancel", $data);
    }

    public function test_super_admin_deletes_every_photo_of_the_module_and_resets_it_to_draft(): void
    {
        $sk = $this->completedSk();
        $paths = PhotoApproval::where('module_name', 'sk')->pluck('storage_path');
        $this->signature('ba_sk');
        $this->signature('ba_gas_in');
        SrData::create(['reff_id_pelanggan' => self::REFF, 'tanggal_pemasangan' => now()->toDateString(), 'status' => 'draft']);
        PhotoApproval::create(['reff_id_pelanggan' => self::REFF, 'module_name' => 'sr', 'photo_field_name' => 'pipa_depan', 'photo_url' => '/x.jpg', 'photo_status' => 'tracer_pending']);

        $this->cancel($this->user('super_admin'))
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('photo_approvals', ['reff_id_pelanggan' => self::REFF, 'module_name' => 'sk']);
        $this->assertDatabaseMissing('file_storages', ['reff_id_pelanggan' => self::REFF, 'module_name' => 'sk']);
        foreach ($paths as $path) {
            Storage::disk('public')->assertMissing($path);
        }
        Storage::disk('public')->assertMissing('aergas/SK/'.self::REFF.'__pelanggan_uji');

        // Other modules keep their photos and signatures.
        $this->assertDatabaseHas('photo_approvals', ['reff_id_pelanggan' => self::REFF, 'module_name' => 'sr']);
        $this->assertDatabaseMissing('ba_signatures', ['reff_id_pelanggan' => self::REFF, 'ba_type' => 'ba_sk']);
        $this->assertDatabaseHas('ba_signatures', ['reff_id_pelanggan' => self::REFF, 'ba_type' => 'ba_gas_in']);

        $sk->refresh();
        $this->assertSame('draft', $sk->status);
        $this->assertSame('draft', $sk->module_status);
        $this->assertSame('draft', $sk->overall_photo_status);
        $this->assertNull($sk->tracer_approved_at);
        $this->assertNull($sk->cgp_approved_at);

        $log = AuditLog::where('action', 'cancel_documentation')->sole();
        $this->assertSame(self::REFF, $log->reff_id_pelanggan);
        $this->assertSame('Foto salah pelanggan', $log->new_values['reason']);
        $this->assertSame('completed', $log->old_values['module_status']);
        $this->assertCount($paths->count(), $log->old_values['photos']);
    }

    public function test_the_ba_reviews_and_frozen_ba_pdfs_of_the_module_go_too(): void
    {
        $this->completedSk();
        BaReview::create(['reff_id_pelanggan' => self::REFF, 'module_name' => 'sk', 'ba_type' => 'ba_sk', 'review_status' => BaReview::STATUS_CGP_PENDING]);
        BaReview::create(['reff_id_pelanggan' => self::REFF, 'module_name' => 'gas_in', 'ba_type' => 'ba_gas_in', 'review_status' => BaReview::STATUS_TRACER_PENDING]);
        Storage::disk('local')->put('ba-archives/'.self::REFF.'/ba_sk.pdf', '%PDF');
        BaArchive::create(['reff_id_pelanggan' => self::REFF, 'ba_type' => 'ba_sk', 'path' => 'ba-archives/'.self::REFF.'/ba_sk.pdf', 'size' => 4]);
        BaArchive::create(['reff_id_pelanggan' => self::REFF, 'ba_type' => 'ba_gas_in', 'path' => 'ba-archives/'.self::REFF.'/ba_gas_in.pdf', 'size' => 4]);

        $this->cancel($this->user('super_admin'))->assertOk();

        $this->assertDatabaseMissing('ba_reviews', ['reff_id_pelanggan' => self::REFF, 'module_name' => 'sk']);
        $this->assertDatabaseHas('ba_reviews', ['reff_id_pelanggan' => self::REFF, 'module_name' => 'gas_in']);
        $this->assertDatabaseMissing('ba_archives', ['reff_id_pelanggan' => self::REFF, 'ba_type' => 'ba_sk']);
        $this->assertDatabaseHas('ba_archives', ['reff_id_pelanggan' => self::REFF, 'ba_type' => 'ba_gas_in']);
        Storage::disk('local')->assertMissing('ba-archives/'.self::REFF.'/ba_sk.pdf');
    }

    public function test_the_isometric_drawing_goes_too_and_a_drawing_alone_can_be_cancelled(): void
    {
        SkData::create(['reff_id_pelanggan' => self::REFF, 'tanggal_instalasi' => now()->toDateString(), 'status' => 'draft']);
        IsometricDrawing::create(['reff_id_pelanggan' => self::REFF, 'module_name' => 'sk', 'svg_markup' => '<svg/>']);
        IsometricDrawing::create(['reff_id_pelanggan' => self::REFF, 'module_name' => 'sr', 'svg_markup' => '<svg/>']);

        $this->cancel($this->user('super_admin'))->assertOk();

        $this->assertDatabaseMissing('isometric_drawings', ['reff_id_pelanggan' => self::REFF, 'module_name' => 'sk']);
        $this->assertDatabaseHas('isometric_drawings', ['reff_id_pelanggan' => self::REFF, 'module_name' => 'sr']);
    }

    /**
     * The photos are gone, so the tracers and admins must not keep notifications that point at
     * them (pending review, rejected, approved, module completed). Other modules and customers keep theirs.
     */
    public function test_the_notifications_about_the_deleted_photos_go_too(): void
    {
        $this->completedSk();
        // Admin of the project: told at every step (tracer pending, CGP review, rejected, approved, completed).
        $admin = $this->user('admin');
        $notifications = app(NotificationService::class);
        $notifications->notifyTracerPhotoPending(self::REFF, 'sk');
        $notifications->notifyAdminCgpReview(self::REFF, 'sk');
        $notifications->notifyPhotoRejection(self::REFF, 'sk', 'pneumatic_start', 'Foto buram');
        $notifications->notifyPhotoApproved(self::REFF, 'sk', 'pneumatic_finish');
        $notifications->notifyModuleCompletion(self::REFF, 'sk');
        $notifications->notifyTracerPhotoPending(self::REFF, 'sr');
        $notifications->notifyTracerPhotoPending('960002', 'sk');
        $this->assertSame(5, $this->photoNotifications($admin, self::REFF, 'sk'));

        $this->cancel($this->user('super_admin'))->assertOk();

        $this->assertSame(0, $this->photoNotifications($admin, self::REFF, 'sk'));
        $this->assertSame(0, Notification::where('data->reff_id_pelanggan', self::REFF)->where('data->module', 'sk')->count());
        $this->assertSame(1, $this->photoNotifications($admin, self::REFF, 'sr'));
        $this->assertSame(1, $this->photoNotifications($admin, '960002', 'sk'));
    }

    public function test_deleting_the_record_drops_its_photo_notifications(): void
    {
        $sk = SkData::create(['reff_id_pelanggan' => self::REFF, 'tanggal_instalasi' => now()->toDateString(), 'status' => 'draft']);
        $tracer = $this->user('tracer');
        app(NotificationService::class)->notifyPhotoRejection(self::REFF, 'sk', 'pneumatic_start', 'Foto buram');

        app(ModuleRecordService::class)->delete($sk);

        $this->assertSame(0, $this->photoNotifications($tracer, self::REFF, 'sk'));
    }

    private function photoNotifications(User $user, string $reffId, string $module): int
    {
        return Notification::where('user_id', $user->id)
            ->where('data->reff_id_pelanggan', $reffId)
            ->where('data->module', $module)
            ->count();
    }

    public function test_the_customer_is_deleted_only_once_every_module_is_cancelled(): void
    {
        $this->completedSk();
        $superAdmin = $this->user('super_admin');

        $this->actingAs($superAdmin)->deleteJson('/customers/'.self::REFF)
            ->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertDatabaseHas('calon_pelanggan', ['reff_id_pelanggan' => self::REFF]);

        $this->cancel($superAdmin)->assertOk();

        $this->actingAs($superAdmin)->deleteJson('/customers/'.self::REFF)->assertOk()->assertJsonPath('success', true);
        $this->assertDatabaseMissing('calon_pelanggan', ['reff_id_pelanggan' => self::REFF]);
    }

    public function test_other_roles_are_refused(): void
    {
        $this->completedSk();

        foreach (['admin', 'tracer', 'cgp', 'sk'] as $role) {
            $this->cancel($this->user($role))->assertForbidden();
        }

        $this->assertDatabaseHas('photo_approvals', ['reff_id_pelanggan' => self::REFF, 'module_name' => 'sk']);
    }

    public function test_a_reason_is_required(): void
    {
        $this->completedSk();

        $this->cancel($this->user('super_admin'), data: ['reason' => ' '])->assertUnprocessable()->assertJsonValidationErrors('reason');

        $this->assertDatabaseHas('photo_approvals', ['reff_id_pelanggan' => self::REFF, 'module_name' => 'sk']);
    }

    public function test_a_module_without_record_or_photos_is_refused(): void
    {
        $admin = $this->user('super_admin');

        $this->cancel($admin, 'sr')->assertNotFound();

        SkData::create(['reff_id_pelanggan' => self::REFF, 'tanggal_instalasi' => now()->toDateString(), 'status' => 'draft']);
        $this->cancel($admin)->assertUnprocessable()->assertJsonPath('success', false);
    }

    public function test_only_super_admin_sees_the_button_on_the_detail_page(): void
    {
        $this->completedSk();
        $photos = PhotoApproval::where('module_name', 'sk')->count();

        $this->actingAs($this->user('super_admin'))
            ->get('/customers/'.self::REFF)
            ->assertInertia(fn (Assert $page) => $page
                ->component('customers/Show', false)
                ->where('can.cancelDocumentation', true)
                ->where('modules.sk.photos', $photos)
                ->where('modules.sk.documented', true)
            );

        $this->actingAs($this->user('admin'))
            ->get('/customers/'.self::REFF)
            ->assertInertia(fn (Assert $page) => $page->where('can.cancelDocumentation', false));
    }
}
