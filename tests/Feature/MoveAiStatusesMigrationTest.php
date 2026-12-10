<?php

namespace Tests\Feature;

use App\Models\CalonPelanggan;
use App\Models\PhotoApproval;
use App\Models\Project;
use App\Models\SkData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MoveAiStatusesMigrationTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::create([
            'nama_proyek' => 'Proyek Uji',
            'kode_proyek' => 'MIG-001',
        ]);
    }

    private function sk(string $reff, string $moduleStatus): SkData
    {
        CalonPelanggan::create([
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
        ]);

        $sk = SkData::create([
            'reff_id_pelanggan' => $reff,
            'tanggal_instalasi' => now()->toDateString(),
            'status' => SkData::STATUS_DRAFT,
        ]);
        $sk->forceFill(['module_status' => $moduleStatus, 'overall_photo_status' => $moduleStatus])->saveQuietly();

        return $sk;
    }

    private function photo(string $reff, string $slot, string $status, ?string $reason = null): void
    {
        PhotoApproval::create([
            'reff_id_pelanggan' => $reff,
            'module_name' => 'sk',
            'photo_field_name' => $slot,
            'photo_url' => "https://example.test/{$slot}.jpg",
            'photo_status' => $status,
            'rejection_reason' => $reason,
        ]);
    }

    private function runMigration(): void
    {
        $migration = require database_path('migrations/2026_12_10_120000_move_ai_statuses_to_tracer_review.php');
        $migration->up();
    }

    public function test_ai_photo_statuses_move_to_tracer_review_and_modules_are_recalculated(): void
    {
        $sk = $this->sk('910001', 'rejected');
        $this->photo('910001', 'pneumatic_start', 'ai_rejected', 'No reason provided');
        $this->photo('910001', 'pneumatic_finish', 'ai_pending');
        $this->photo('910001', 'valve', 'ai_approved');
        $this->photo('910001', 'isometrik_scan', 'tracer_approved');

        $stuck = $this->sk('910002', 'ai_validation');

        $this->runMigration();

        $this->assertSame(0, PhotoApproval::where('photo_status', 'like', 'ai_%')->count());
        $this->assertDatabaseHas('photo_approvals', [
            'reff_id_pelanggan' => '910001',
            'photo_field_name' => 'pneumatic_start',
            'photo_status' => 'tracer_pending',
            'rejection_reason' => null,
        ]);
        $this->assertDatabaseHas('photo_approvals', [
            'reff_id_pelanggan' => '910001',
            'photo_field_name' => 'isometrik_scan',
            'photo_status' => 'tracer_approved',
        ]);

        $this->assertSame('tracer_review', $sk->fresh()->module_status);
        $this->assertSame('tracer_review', $stuck->fresh()->module_status);
        $this->assertSame('tracer_review', $stuck->fresh()->overall_photo_status);
    }
}
