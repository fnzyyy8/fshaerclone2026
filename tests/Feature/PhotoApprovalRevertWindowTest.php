<?php

namespace Tests\Feature;

use App\Models\CalonPelanggan;
use App\Models\PhotoApproval;
use App\Models\User;
use App\Services\PhotoApprovalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhotoApprovalRevertWindowTest extends TestCase
{
    use RefreshDatabase;

    private function approvedPhoto(\DateTimeInterface $approvedAt): PhotoApproval
    {
        CalonPelanggan::create([
            'reff_id_pelanggan'  => '900001',
            'nama_pelanggan'     => 'Pelanggan Uji',
            'alamat'             => 'Jl. Uji No. 1',
            'no_telepon'         => '081200000000',
            'rt'                 => '1',
            'rw'                 => '1',
            'kelurahan'          => 'Uji',
            'kecamatan'          => 'Uji',
            'status'             => 'lanjut',
            'progress_status'    => 'sk',
            'tanggal_registrasi' => now(),
        ]);

        return PhotoApproval::create([
            'reff_id_pelanggan' => '900001',
            'module_name'       => 'sk',
            'photo_field_name'  => 'foto_pneumatic_start_sk',
            'photo_url'         => 'https://example.test/photo.jpg',
            'photo_status'      => 'cgp_approved',
            'cgp_approved_at'   => $approvedAt,
        ]);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_cgp_cannot_revert_after_window_expired(): void
    {
        $photo = $this->approvedPhoto(now()->subHours(48));
        $cgp = $this->userWithRole('cgp');

        $result = app(PhotoApprovalService::class)->revertCgpApproval($photo->id, $cgp->id, 'Salah approve');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('Revert window expired', $result['message']);
        $this->assertSame('cgp_approved', $photo->fresh()->photo_status);
    }

    public function test_cgp_can_revert_within_window(): void
    {
        $photo = $this->approvedPhoto(now()->subHours(2));
        $cgp = $this->userWithRole('cgp');

        $result = app(PhotoApprovalService::class)->revertCgpApproval($photo->id, $cgp->id, 'Salah approve');

        $this->assertStringNotContainsString('Revert window expired', $result['message'] ?? '');
        $this->assertSame('cgp_pending', $photo->fresh()->photo_status);
    }

    public function test_super_admin_can_revert_after_window_expired(): void
    {
        $photo = $this->approvedPhoto(now()->subHours(48));
        $admin = $this->userWithRole('super_admin');

        $result = app(PhotoApprovalService::class)->revertCgpApproval($photo->id, $admin->id, 'Koreksi data');

        $this->assertStringNotContainsString('Revert window expired', $result['message'] ?? '');
        $this->assertSame('cgp_pending', $photo->fresh()->photo_status);
    }
}
