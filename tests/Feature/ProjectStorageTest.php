<?php

namespace Tests\Feature;

use App\Jobs\MeasureProjectStorage;
use App\Models\Project;
use App\Models\ProjectStorageUsage;
use App\Models\User;
use App\Services\ProjectStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Memori column of the Projects page: storage each project uses (files + database estimate). */
class ProjectStorageTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    /** SPK test files live under storage/app (not a fake disk), removed in tearDown. */
    private string $spkDir = 'testing-project-storage';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->superAdmin = User::factory()->create(['is_active' => true]);
        $this->superAdmin->assignRole('super_admin');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app/'.$this->spkDir));

        parent::tearDown();
    }

    private function project(string $code): Project
    {
        return Project::create(['nama_proyek' => 'Proyek '.$code, 'kode_proyek' => $code, 'is_active' => true]);
    }

    private function customer(Project $project, string $reff): void
    {
        DB::table('calon_pelanggan')->insert([
            'reff_id_pelanggan' => $reff,
            'nama_pelanggan' => 'Pelanggan '.$reff,
            'alamat' => 'Jl. Uji',
            'no_telepon' => '0800000000',
            'project_id' => $project->id,
        ]);
    }

    private function photo(string $reff, string $module, string $path, int $bytes): void
    {
        Storage::disk('public')->put($path, str_repeat('x', $bytes));
        DB::table('photo_approvals')->insert([
            'reff_id_pelanggan' => $reff,
            'module_name' => $module,
            'photo_field_name' => 'foto_'.$module,
            'photo_url' => '/storage/'.$path,
            'storage_disk' => 'public',
            'storage_path' => $path,
        ]);
    }

    public function test_it_adds_up_the_project_files_per_kind_and_ignores_other_projects(): void
    {
        $batam = $this->project('BTM');
        $other = $this->project('OTH');
        $this->customer($batam, 'R1');
        $this->customer($other, 'R2');

        $this->photo('R1', 'sk', 'sk/r1-a.jpg', 1000);
        $this->photo('R1', 'sr', 'sr/r1-b.jpg', 2000);
        // Same file recorded twice: counted once.
        DB::table('photo_approvals')->insert([
            'reff_id_pelanggan' => 'R1', 'module_name' => 'sr', 'photo_field_name' => 'dup',
            'photo_url' => '/storage/sr/r1-b.jpg', 'storage_disk' => 'public', 'storage_path' => 'sr/r1-b.jpg',
        ]);
        // Missing file: skipped.
        DB::table('photo_approvals')->insert([
            'reff_id_pelanggan' => 'R1', 'module_name' => 'gas_in', 'photo_field_name' => 'gone',
            'photo_url' => '/storage/gas_in/gone.jpg', 'storage_disk' => 'public', 'storage_path' => 'gas_in/gone.jpg',
        ]);
        $this->photo('R2', 'sk', 'sk/r2.jpg', 5000);

        $reportId = DB::table('hse_daily_reports')->insertGetId([
            'project_id' => $batam->id, 'tanggal_laporan' => now()->toDateString(), 'created_by' => $this->superAdmin->id,
        ]);
        Storage::disk('public')->put('hse/a.jpg', str_repeat('x', 300));
        DB::table('hse_photos')->insert([
            'daily_report_id' => $reportId, 'photo_url' => '/storage/hse/a.jpg', 'storage_disk' => 'public',
            'storage_path' => 'hse/a.jpg', 'uploaded_by' => $this->superAdmin->id,
        ]);

        File::ensureDirectoryExists(storage_path('app/'.$this->spkDir));
        File::put(storage_path('app/'.$this->spkDir.'/spk.pdf'), str_repeat('x', 400));
        DB::table('project_spks')->insert([
            'project_id' => $batam->id, 'judul_spk' => 'SPK Pertama', 'file_path' => $this->spkDir.'/spk.pdf',
        ]);

        $usage = app(ProjectStorageService::class)->measure($batam);

        $this->assertSame(1000 + 2000 + 300 + 400, $usage->file_bytes);
        $this->assertSame(4, $usage->file_count);
        $this->assertSame(['Foto SK' => 1000, 'Foto SR' => 2000, 'Foto HSE' => 300, 'Dokumen SPK' => 400], array_diff_key($usage->breakdown, ['Database' => 0]));
        $this->assertGreaterThan(0, $usage->db_bytes);
        $this->assertSame($usage->file_bytes + $usage->db_bytes, $usage->total_bytes);
    }

    public function test_the_projects_page_shows_storage_and_sorts_by_it(): void
    {
        $small = $this->project('SML');
        $big = $this->project('BIG');
        $unmeasured = $this->project('NEW');
        foreach ([[$small, 10], [$big, 9000]] as [$project, $bytes]) {
            ProjectStorageUsage::create([
                'project_id' => $project->id, 'file_bytes' => $bytes, 'file_count' => 1, 'db_bytes' => 0,
                'total_bytes' => $bytes, 'breakdown' => ['Foto SK' => $bytes], 'measured_at' => now(),
            ]);
        }

        $this->actingAs($this->superAdmin)
            ->get(route('projects.index', ['sort_by' => 'storage', 'sort_direction' => 'desc', 'per_page' => 15]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('projects/Index', false)
                ->where('projects.data.0.id', $big->id)
                ->where('projects.data.0.storage.total_bytes', 9000)
                ->where('projects.data.1.id', $small->id)
                ->where('projects.data.2.id', $unmeasured->id)
                ->where('projects.data.2.storage', null)
            );
    }

    public function test_recount_button_queues_the_measurement_for_super_admins_only(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');

        $this->actingAs($admin)->post(route('projects.storage.refresh'))->assertRedirect();
        Queue::assertNothingPushed();

        $this->actingAs($this->superAdmin)->post(route('projects.storage.refresh'))->assertRedirect(route('projects.index'));
        Queue::assertPushed(MeasureProjectStorage::class);
    }

    public function test_command_measures_every_project(): void
    {
        $this->project('A');
        $this->project('B');

        $this->artisan('projects:measure-storage')->assertSuccessful();

        $this->assertSame(2, ProjectStorageUsage::count());
    }
}
