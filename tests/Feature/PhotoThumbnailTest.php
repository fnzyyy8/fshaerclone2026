<?php

namespace Tests\Feature;

use App\Models\CalonPelanggan;
use App\Models\FileStorage;
use App\Models\PhotoApproval;
use App\Models\Project;
use App\Models\SkData;
use App\Models\User;
use App\Services\FileUploadService;
use App\Services\FolderOrganizationService;
use App\Services\PhotoThumbnailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Module photos get a small JPEG copy (thumbs/ next to the photo) for the review pages and
 * forms; photos without one (older uploads, PDFs) fall back to the photo itself, and the copy
 * goes when its photo is deleted, replaced or its documentation cancelled.
 */
class PhotoThumbnailTest extends TestCase
{
    use RefreshDatabase;

    private const REFF = '980001';

    private Project $project;

    private SkData $sk;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->project = Project::create(['nama_proyek' => 'Proyek Uji', 'kode_proyek' => 'THUMB-001']);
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
        $this->sk = SkData::create(['reff_id_pelanggan' => self::REFF, 'tanggal_instalasi' => now()->toDateString(), 'status' => 'draft']);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['username' => "user_{$role}_".Str::random(4), 'is_active' => true]);
        $user->assignRole($role);
        $user->projects()->attach($this->project->id);

        return $user;
    }

    private function uploadValve(User $user, int $width = 2000, int $height = 1500): PhotoApproval
    {
        $this->actingAs($user)
            ->postJson("/sk/{$this->sk->id}/photos/draft", ['file' => UploadedFile::fake()->image('valve.jpg', $width, $height), 'slot_type' => 'valve'])
            ->assertCreated();

        return PhotoApproval::where('reff_id_pelanggan', self::REFF)->where('photo_field_name', 'valve')->sole();
    }

    public function test_an_uploaded_photo_gets_a_small_jpeg_thumbnail(): void
    {
        $photo = $this->uploadValve($this->user('admin'));

        $thumbPath = PhotoThumbnailService::pathFor($photo->storage_path);
        $this->assertSame(dirname($photo->storage_path).'/thumbs/'.pathinfo($photo->storage_path, PATHINFO_FILENAME).'.jpg', $thumbPath);
        Storage::disk('public')->assertExists($thumbPath);

        $size = getimagesize(Storage::disk('public')->path($thumbPath));
        $this->assertSame([PhotoThumbnailService::WIDTH, 360, IMAGETYPE_JPEG], [$size[0], $size[1], $size[2]]);
        $this->assertLessThan(60 * 1024, Storage::disk('public')->size($thumbPath));

        $this->assertSame(Storage::disk('public')->url($thumbPath), app(PhotoThumbnailService::class)->url($photo));
        $this->assertNotSame($photo->photo_url, app(PhotoThumbnailService::class)->url($photo));
    }

    public function test_a_small_photo_is_not_enlarged(): void
    {
        $photo = $this->uploadValve($this->user('admin'), 300, 200);

        $size = getimagesize(Storage::disk('public')->path(PhotoThumbnailService::pathFor($photo->storage_path)));
        $this->assertSame([300, 200], [$size[0], $size[1]]);
    }

    public function test_the_detail_page_sends_the_thumbnail_url(): void
    {
        $photo = $this->uploadValve($this->user('admin'));
        $thumbUrl = Storage::disk('public')->url(PhotoThumbnailService::pathFor($photo->storage_path));

        $this->actingAs($this->user('super_admin'))
            ->get("/sk/{$this->sk->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('record.photos', fn ($photos) => collect($photos)->contains(
                fn ($slot) => $slot['field'] === 'valve' && $slot['thumb_url'] === $thumbUrl && $slot['url'] === $photo->photo_url,
            ))->etc());
    }

    public function test_an_older_photo_without_thumbnail_falls_back_to_the_photo_and_the_command_makes_it(): void
    {
        $path = 'aergas/SK/'.self::REFF.'__pelanggan_uji/'.self::REFF.'_valve_20250101_080000.jpg';
        Storage::disk('public')->put($path, UploadedFile::fake()->image('old.jpg', 1600, 1200)->getContent());
        $photo = PhotoApproval::create([
            'reff_id_pelanggan' => self::REFF,
            'module_name' => 'sk',
            'photo_field_name' => 'valve',
            'photo_url' => "/storage/{$path}",
            'storage_disk' => 'public',
            'storage_path' => $path,
            'photo_status' => 'tracer_pending',
            'uploaded_at' => now(),
        ]);
        // Drive photo and PDF: no thumbnail, the photo itself.
        $drive = new PhotoApproval(['photo_url' => 'https://drive.example/x.jpg', 'storage_disk' => 'gdrive', 'storage_path' => 'x.jpg']);
        $pdf = new PhotoApproval(['photo_url' => '/storage/a/iso.pdf', 'storage_disk' => 'public', 'storage_path' => 'a/iso.pdf']);

        $thumbnails = app(PhotoThumbnailService::class);
        $this->assertSame("/storage/{$path}", $thumbnails->url($photo));
        $this->assertSame('https://drive.example/x.jpg', $thumbnails->url($drive));
        $this->assertSame('/storage/a/iso.pdf', $thumbnails->url($pdf));
        $this->assertNull($thumbnails->url(null));

        $this->artisan('photos:thumbnails')->assertSuccessful();

        Storage::disk('public')->assertExists(PhotoThumbnailService::pathFor($path));
        $this->assertSame(Storage::disk('public')->url(PhotoThumbnailService::pathFor($path)), $thumbnails->url($photo));

        // Again: nothing left to make.
        $this->artisan('photos:thumbnails')->expectsOutputToContain('Thumbnails made: 0, skipped: 1')->assertSuccessful();
    }

    public function test_the_thumbnail_goes_when_the_documentation_is_cancelled(): void
    {
        $photo = $this->uploadValve($this->user('admin'));
        $thumbPath = PhotoThumbnailService::pathFor($photo->storage_path);
        Storage::disk('public')->assertExists($thumbPath);

        $this->actingAs($this->user('super_admin'))
            ->postJson('/customers/'.self::REFF.'/documentation/sk/cancel', ['reason' => 'Foto salah pelanggan'])
            ->assertOk();

        Storage::disk('public')->assertMissing($photo->storage_path);
        Storage::disk('public')->assertMissing($thumbPath);
        Storage::disk('public')->assertMissing(dirname($photo->storage_path));
    }

    public function test_the_thumbnail_goes_when_the_photo_is_deleted(): void
    {
        $photo = $this->uploadValve($this->user('admin'));
        $thumbPath = PhotoThumbnailService::pathFor($photo->storage_path);

        Sanctum::actingAs($this->user('super_admin'));
        $this->deleteJson("/api/v1/sk/{$this->sk->id}/photos/valve")->assertOk();

        Storage::disk('public')->assertMissing($thumbPath);
        Storage::disk('public')->assertMissing($photo->storage_path);
        $this->assertDatabaseMissing('file_storages', ['reff_id_pelanggan' => self::REFF, 'field_name' => 'valve']);
    }

    public function test_a_replaced_photo_leaves_only_the_new_thumbnail(): void
    {
        $admin = $this->user('admin');
        $old = $this->uploadValve($admin);
        $oldThumb = PhotoThumbnailService::pathFor($old->storage_path);

        $this->travel(5)->seconds();
        $new = $this->uploadValve($admin);

        $this->assertNotSame($old->storage_path, $new->storage_path);
        Storage::disk('public')->assertMissing($oldThumb);
        Storage::disk('public')->assertExists(PhotoThumbnailService::pathFor($new->storage_path));

        // The old file and its file_storages row go too (uploads write field_name / file_path).
        Storage::disk('public')->assertMissing($old->storage_path);
        Storage::disk('public')->assertExists($new->storage_path);
        $this->assertSame([$new->storage_path], FileStorage::where('reff_id_pelanggan', self::REFF)->where('field_name', 'valve')->pluck('file_path')->all());
    }

    public function test_a_photo_replaced_within_the_same_second_keeps_the_new_file(): void
    {
        $admin = $this->user('admin');
        $this->freezeSecond();
        $old = $this->uploadValve($admin);
        $new = $this->uploadValve($admin);

        // Same name: the old row goes, the file (now the new photo) and its thumbnail stay.
        $this->assertSame($old->storage_path, $new->storage_path);
        Storage::disk('public')->assertExists($new->storage_path);
        Storage::disk('public')->assertExists(PhotoThumbnailService::pathFor($new->storage_path));
        $this->assertSame(1, FileStorage::where('reff_id_pelanggan', self::REFF)->where('field_name', 'valve')->count());
    }

    public function test_an_older_file_row_with_photo_field_name_and_storage_path_is_deleted_too(): void
    {
        $path = 'aergas/SK/'.self::REFF.'__pelanggan_uji/old_valve.jpg';
        Storage::disk('public')->put($path, 'jpg');
        $row = FileStorage::forceCreate([
            'reff_id_pelanggan' => self::REFF,
            'module_name' => 'sk',
            'field_name' => 'unknown',
            'photo_field_name' => 'valve',
            'storage_disk' => 'public',
            'storage_path' => $path,
            'file_path' => '',
            'original_filename' => 'old_valve.jpg',
            'stored_filename' => 'old_valve.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 3,
            'file_hash' => hash('sha256', 'old'),
            'uploaded_by' => $this->user('admin')->id,
        ]);

        app(FileUploadService::class)->deleteExistingPhoto(self::REFF, 'SK', 'valve');

        Storage::disk('public')->assertMissing($path);
        $this->assertModelMissing($row);
    }

    public function test_the_thumbnail_moves_with_a_photo_organized_after_cgp_approval(): void
    {
        $photo = $this->uploadValve($this->user('admin'));
        $oldThumb = PhotoThumbnailService::pathFor($photo->storage_path);
        $photo->update(['photo_status' => 'cgp_approved', 'tracer_approved_at' => now(), 'cgp_approved_at' => now()]);

        app(FolderOrganizationService::class)->organizePhotosAfterCgpApproval(self::REFF, 'sk');

        $photo->refresh();
        $this->assertStringStartsWith('aergas_approved/', $photo->storage_path);
        Storage::disk('public')->assertMissing($oldThumb);
        Storage::disk('public')->assertExists(PhotoThumbnailService::pathFor($photo->storage_path));
        $this->assertSame(Storage::disk('public')->url(PhotoThumbnailService::pathFor($photo->storage_path)), app(PhotoThumbnailService::class)->url($photo));
    }
}
