<?php

namespace Tests\Feature;

use App\Models\CalonPelanggan;
use App\Models\GasInData;
use App\Models\PhotoApproval;
use App\Models\Project;
use App\Models\SkData;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;
use ZipArchive;

/**
 * Download Advance of the customers list (CustomerDownloadService): admin, CGP and super admin
 * only, customers of the user's projects only, documents and photos only of modules approved
 * by Tracer then CGP; per customer or per kind, ZIP or merged PDF, with an optional Excel.
 */
class AdvancedDownloadTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->project = Project::create(['nama_proyek' => 'Proyek A', 'kode_proyek' => 'PA']);
        $this->customer('770001', 'Budi', $this->project, approved: true);
        $this->customer('770002', 'Sari', $this->project, approved: false);
    }

    private function customer(string $reff, string $name, Project $project, bool $approved): void
    {
        CalonPelanggan::withoutGlobalScopes()->create([
            'project_id' => $project->id, 'reff_id_pelanggan' => $reff, 'nama_pelanggan' => $name, 'alamat' => 'Jl. Uji',
            'no_telepon' => '081200000000', 'status' => 'lanjut', 'progress_status' => 'sk', 'tanggal_registrasi' => now(),
        ]);
        $sk = SkData::withoutGlobalScopes()->create(['reff_id_pelanggan' => $reff, 'status' => 'draft']);
        if ($approved) {
            $sk->forceFill(['tracer_approved_at' => now(), 'cgp_approved_at' => now()])->saveQuietly();
        }
        // A real JPEG so it can be merged into a PDF.
        $image = imagecreatetruecolor(40, 30);
        ob_start();
        imagejpeg($image);
        Storage::disk('public')->put("sk/{$reff}/valve.jpg", ob_get_clean());
        Storage::disk('public')->put("sk/{$reff}/iso.pdf", '%PDF-1.4 not a real pdf');
        foreach (['valve' => 'valve.jpg', 'isometrik_scan' => 'iso.pdf'] as $slot => $file) {
            PhotoApproval::withoutGlobalScopes()->create([
                'reff_id_pelanggan' => $reff, 'module_name' => 'sk', 'photo_field_name' => $slot,
                'photo_url' => "https://example.test/{$file}", 'storage_path' => "sk/{$reff}/{$file}", 'photo_status' => 'cgp_approved',
            ]);
        }
    }

    private function user(string $role, ?Project $project = null): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);
        if ($project) {
            $user->projects()->attach($project->id);
        }

        return $user;
    }

    /** @return array<string, string> name => content */
    private function zipFiles($response): array
    {
        $zip = new ZipArchive;
        $zip->open($response->baseResponse->getFile()->getPathname());
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $files[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
        }
        $zip->close();
        ksort($files);

        return $files;
    }

    private function request(array $overrides = []): array
    {
        return [
            'ids' => ['770001', '770002'], 'photos' => ['sk:valve', 'sk:isometrik_scan'],
            'excel' => '1', 'layout' => 'customer', 'merge' => '0', ...$overrides,
        ];
    }

    public function test_per_customer_zip_has_only_approved_modules_and_the_excel(): void
    {
        $response = $this->actingAs($this->user('admin', $this->project))
            ->post('/customers/documents/advanced-download', $this->request())
            ->assertOk();

        $files = $this->zipFiles($response);
        $this->assertSame([
            $this->day().'_Budi_770001/Isometric_SK_Budi_770001.pdf',
            $this->day().'_Budi_770001/Valve_SK_Budi_770001.jpg',
            'Data_Pelanggan.xlsx',
        ], array_keys($files));

        $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        file_put_contents($path, $files['Data_Pelanggan.xlsx']);
        $sheet = IOFactory::load($path)->getSheet(0);
        $this->assertSame('770001', $sheet->getCell('A2')->getValue());
        $this->assertSame('770002', $sheet->getCell('A3')->getValue());
        @unlink($path);
    }

    public function test_per_kind_layout_puts_a_folder_per_slot(): void
    {
        $response = $this->actingAs($this->user('cgp', $this->project))
            ->post('/customers/documents/advanced-download', $this->request(['layout' => 'type', 'excel' => '0']))
            ->assertOk();

        $this->assertSame(['Foto Valve SK/Valve_SK_Budi_770001.jpg', 'Scan Gambar Isometrik SK/Isometric_SK_Budi_770001.pdf'], array_keys($this->zipFiles($response)));
    }

    public function test_merge_makes_one_pdf_per_customer(): void
    {
        $response = $this->actingAs($this->user('super_admin'))
            ->post('/customers/documents/advanced-download', $this->request(['photos' => ['sk:valve'], 'excel' => '0', 'merge' => '1']))
            ->assertOk();

        $this->assertSame('attachment; filename='.$this->day().'_Budi_770001.pdf', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', file_get_contents($response->baseResponse->getFile()->getPathname()));
    }

    public function test_nothing_approved_gives_a_message(): void
    {
        $this->actingAs($this->user('admin', $this->project))
            ->postJson('/customers/documents/advanced-download', $this->request(['ids' => ['770002'], 'excel' => '0']))
            ->assertStatus(422)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'Tracer lalu CGP'));
    }

    public function test_customers_of_another_project_are_left_out(): void
    {
        $other = Project::create(['nama_proyek' => 'Proyek B', 'kode_proyek' => 'PB']);
        $this->customer('770003', 'Andi', $other, approved: true);

        $response = $this->actingAs($this->user('admin', $this->project))
            ->post('/customers/documents/advanced-download', $this->request(['ids' => ['770001', '770003'], 'photos' => ['sk:valve'], 'excel' => '0']))
            ->assertOk();
        $this->assertSame('attachment; filename=Valve_SK_Budi_770001.jpg', $response->headers->get('Content-Disposition'));

        // Super admin sees every project.
        $all = $this->actingAs($this->user('super_admin'))
            ->post('/customers/documents/advanced-download', $this->request(['ids' => ['770001', '770003'], 'photos' => ['sk:valve'], 'excel' => '0']))
            ->assertOk();
        $this->assertSame([$this->day().'_Andi_770003/Valve_SK_Andi_770003.jpg', $this->day().'_Budi_770001/Valve_SK_Budi_770001.jpg'], array_keys($this->zipFiles($all)));
    }

    public function test_only_admin_cgp_and_super_admin_may_download(): void
    {
        foreach (['tracer', 'sk', 'gas_in'] as $role) {
            $this->actingAs($this->user($role, $this->project))
                ->postJson('/customers/documents/advanced-download', $this->request())
                ->assertForbidden();
            $this->actingAs($this->user($role, $this->project))
                ->postJson('/customers/documents/bulk-download', ['ids' => ['770001'], 'doc_types' => ['ba_sk']])
                ->assertForbidden();
        }

        $this->actingAs($this->user('tracer', $this->project))->get('/customers')
            ->assertInertia(fn (Assert $page) => $page->where('can.download', false));
        $this->actingAs($this->user('cgp', $this->project))->get('/customers')
            ->assertInertia(fn (Assert $page) => $page->where('can.download', true)->has('can.photoOptions', 3));
    }

    public function test_gas_in_photos_follow_the_gas_in_approval(): void
    {
        GasInData::withoutGlobalScopes()->create(['reff_id_pelanggan' => '770002', 'tanggal_gas_in' => '2026-12-01', 'status' => 'draft'])
            ->forceFill(['tracer_approved_at' => now(), 'cgp_approved_at' => now()])->saveQuietly();
        Storage::disk('public')->put('gas_in/770002/bubble.jpg', 'jpg');
        PhotoApproval::withoutGlobalScopes()->create([
            'reff_id_pelanggan' => '770002', 'module_name' => 'gas_in', 'photo_field_name' => 'foto_bubble_test',
            'photo_url' => 'https://example.test/b.jpg', 'storage_path' => 'gas_in/770002/bubble.jpg', 'photo_status' => 'cgp_approved',
        ]);

        $response = $this->actingAs($this->user('admin', $this->project))
            ->post('/customers/documents/advanced-download', $this->request(['ids' => ['770002'], 'photos' => ['sk:valve', 'gas_in:foto_bubble_test'], 'excel' => '0']))
            ->assertOk();

        $this->assertSame('attachment; filename=BubbleTest_GasIn_Sari_770002.jpg', $response->headers->get('Content-Disposition'));
    }

    public function test_only_approved_customers_are_selectable_and_empty_choices_count_zero(): void
    {
        $admin = $this->user('admin', $this->project);

        $rows = $this->actingAs($admin)->get('/customers')->viewData('page')['props']['customers']['data'];
        $this->assertEquals(['770001' => true, '770002' => false], collect($rows)->pluck('downloadable', 'reff_id_pelanggan')->sortKeys()->all());

        $this->actingAs($admin)->getJson('/customers/get-all-ids')
            ->assertOk()
            ->assertJsonPath('customers.0.reff_id_pelanggan', '770001')
            ->assertJsonCount(1, 'customers');

        $this->actingAs($admin)->postJson('/customers/documents/availability', ['ids' => ['770001', '770002']])
            ->assertOk()
            ->assertJsonPath('docs.ba_sk', 1)
            ->assertJsonPath('docs.gas_in', 0)
            ->assertJsonPath('photos.sk:valve', 1)
            ->assertJsonPath('photos.sk:pneumatic_start', 0)
            ->assertJsonPath('photos.gas_in:foto_bubble_test', 0);
    }

    /** ddmmyy in front of the customer folder (DriveConnection::customerFolder): approved today here. */
    private function day(): string
    {
        return now('Asia/Jakarta')->format('dmy');
    }
}
