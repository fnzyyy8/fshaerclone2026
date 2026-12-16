<?php

namespace Tests\Feature;

use App\Models\CalonPelanggan;
use App\Models\GasInData;
use App\Models\PhotoApproval;
use App\Models\Project;
use App\Models\SkData;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Documentation photos: only a super admin removes an uploaded photo, photo slots take images
 * (camera) and the isometric scan slot takes a PDF.
 */
class PhotoInputRulesTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->project = Project::create(['nama_proyek' => 'Proyek Uji', 'kode_proyek' => 'PIR-001']);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['username' => "user_{$role}", 'is_active' => true]);
        $user->assignRole($role);
        $user->projects()->attach($this->project->id);

        return $user;
    }

    private function sk(string $reff): SkData
    {
        CalonPelanggan::create([
            'project_id' => $this->project->id,
            'reff_id_pelanggan' => $reff,
            'nama_pelanggan' => 'Pelanggan Uji',
            'alamat' => 'Jl. Uji No. 1',
            'no_telepon' => '081200000000',
            'status' => 'lanjut',
            'progress_status' => 'sk',
            'tanggal_registrasi' => now(),
            'validated_at' => now(),
        ]);

        return SkData::create(['reff_id_pelanggan' => $reff, 'tanggal_instalasi' => now()->toDateString(), 'status' => 'draft']);
    }

    private function photo(string $reff): void
    {
        PhotoApproval::create([
            'reff_id_pelanggan' => $reff,
            'module_name' => 'sk',
            'photo_field_name' => 'valve',
            'photo_url' => "https://example.test/{$reff}/valve.jpg",
            'photo_status' => 'draft',
            'uploaded_at' => now(),
        ]);
    }

    public function test_only_a_super_admin_deletes_an_uploaded_photo(): void
    {
        $sk = $this->sk('970001');
        $this->photo('970001');

        foreach (['admin', 'tracer', 'sk'] as $role) {
            Sanctum::actingAs($this->user($role));
            $this->deleteJson("/api/v1/sk/{$sk->id}/photos/valve")->assertForbidden();
        }
        $this->assertDatabaseHas('photo_approvals', ['reff_id_pelanggan' => '970001', 'photo_field_name' => 'valve']);

        Sanctum::actingAs($this->user('super_admin'));
        $this->deleteJson("/api/v1/sk/{$sk->id}/photos/valve")->assertOk()->assertJsonPath('success', true);
        $this->assertDatabaseMissing('photo_approvals', ['reff_id_pelanggan' => '970001', 'photo_field_name' => 'valve']);
    }

    public function test_photo_slots_refuse_a_pdf_and_the_scan_slot_refuses_an_image(): void
    {
        $sk = $this->sk('970002');
        $admin = $this->user('admin');
        $draft = fn (string $slot, UploadedFile $file) => $this->actingAs($admin)
            ->postJson("/sk/{$sk->id}/photos/draft", ['file' => $file, 'slot_type' => $slot]);

        $draft('valve', UploadedFile::fake()->create('valve.pdf', 10, 'application/pdf'))
            ->assertStatus(422)->assertJsonValidationErrors('file', 'errors');
        $draft('isometrik_scan', UploadedFile::fake()->image('iso.jpg'))
            ->assertStatus(422)->assertJsonValidationErrors('file', 'errors');

        $this->assertSame(['application/pdf'], config('aergas_photos.modules.SK.slots.isometrik_scan.accept'));
        $this->assertSame(['application/pdf'], config('aergas_photos.modules.SR.slots.isometrik_scan.accept'));
    }

    public function test_gas_in_photos_refuse_a_pdf(): void
    {
        $this->sk('970003');
        $gasIn = GasInData::create(['reff_id_pelanggan' => '970003', 'tanggal_gas_in' => now()->toDateString(), 'status' => 'draft']);

        $this->actingAs($this->user('admin'))
            ->postJson("/gas-in/{$gasIn->id}/photos/draft", ['file' => UploadedFile::fake()->create('ba.pdf', 10, 'application/pdf'), 'slot_type' => 'foto_bubble_test'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file', 'errors');
    }
}
