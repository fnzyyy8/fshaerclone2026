<?php

namespace Tests\Feature;

use App\Models\CalonPelanggan;
use App\Models\DriveConnection;
use App\Models\DriveUpload;
use App\Models\PhotoApproval;
use App\Models\Project;
use App\Models\SkData;
use App\Models\User;
use App\Services\DriveSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Sending to stakeholder Drives (DriveSyncService): on CGP approval the module's files go to
 * the active connections of the customer's project, in 01. SK/Nama_IdReff etc., the data
 * spreadsheet in 04. Excel Calon Pelanggan; logged, resent only when missing or failed.
 */
class DriveSyncTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://script.google.com/macros/s/AKfycbSYNC/exec';

    private Project $project;

    private DriveConnection $connection;

    /** @var list<array{action: string, payload: array}> */
    private array $sent = [];

    private bool $scriptFails = false;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->project = Project::create(['nama_proyek' => 'Proyek A', 'kode_proyek' => 'PA']);
        $this->connection = $this->connection($this->project);

        Http::fake([self::URL => function (HttpRequest $request) {
            $data = $request->data();
            if ($this->scriptFails) {
                return Http::response(['ok' => false, 'error' => 'Drive penuh']);
            }
            $this->sent[] = ['action' => $data['action'], 'payload' => json_decode($data['payload'], true)];

            return Http::response(['ok' => true, 'file_id' => 'FILE'.count($this->sent)]);
        }]);
    }

    private function connection(Project $project, string $status = DriveConnection::STATUS_ACTIVE): DriveConnection
    {
        $connection = DriveConnection::create([
            'name' => 'PGN', 'approved_email' => 'pgn@gmail.com', 'token' => str_repeat('t', 48), 'webapp_url' => self::URL,
            'contents' => ['photos', 'isometric', 'spreadsheet'], 'status' => $status,
        ]);
        $connection->projects()->attach($project->id);

        return $connection;
    }

    private function customer(string $reff, string $name, ?Project $project = null): SkData
    {
        CalonPelanggan::withoutGlobalScopes()->create([
            'project_id' => ($project ?? $this->project)->id, 'reff_id_pelanggan' => $reff, 'nama_pelanggan' => $name, 'alamat' => 'Jl. Uji',
            'no_telepon' => '081200000000', 'status' => 'lanjut', 'progress_status' => 'sk', 'tanggal_registrasi' => now(),
        ]);
        foreach (['valve' => 'valve.jpg', 'isometrik_scan' => 'iso.pdf'] as $slot => $file) {
            Storage::disk('public')->put("sk/{$reff}/{$file}", "isi {$file}");
            PhotoApproval::withoutGlobalScopes()->create([
                'reff_id_pelanggan' => $reff, 'module_name' => 'sk', 'photo_field_name' => $slot,
                'photo_url' => "https://example.test/{$file}", 'storage_path' => "sk/{$reff}/{$file}", 'photo_status' => 'cgp_approved',
            ]);
        }

        return SkData::withoutGlobalScopes()->create(['reff_id_pelanggan' => $reff, 'status' => 'draft', 'tracer_approved_at' => now()]);
    }

    private function approve(SkData $sk): void
    {
        $sk->forceFill(['cgp_approved_at' => now()])->save();
    }

    /** ddmmyy in front of the customer folder: the CGP approval day (WIB), today here. */
    private function day(): string
    {
        return now('Asia/Jakarta')->format('dmy');
    }

    /** @return list<string> "path/name" of the uploaded files */
    private function uploadedPaths(): array
    {
        return collect($this->sent)->where('action', 'upload')
            ->map(fn ($r) => implode('/', $r['payload']['path']).'/'.$r['payload']['name'])->sort()->values()->all();
    }

    public function test_cgp_approval_sends_the_module_files_and_the_spreadsheet(): void
    {
        $this->approve($this->customer('770001', 'Budi Santoso'));

        $this->assertSame([
            '01. SK/'.$this->day().'_Budi Santoso_770001/Isometric_SK_Budi Santoso_770001.pdf',
            '01. SK/'.$this->day().'_Budi Santoso_770001/Valve_SK_Budi Santoso_770001.jpg',
        ], $this->uploadedPaths());

        $first = collect($this->sent)->firstWhere('action', 'upload')['payload'];
        $this->assertSame('isi valve.jpg', base64_decode($first['data']));

        $sheet = collect($this->sent)->where('action', 'sheet')->last()['payload'];
        $this->assertSame(['04. Excel Calon Pelanggan'], $sheet['path']);
        [$report, $data] = $sheet['sheets'];
        // The tabs of the customer export, each work followed by the links to its photos in this Drive.
        $this->assertSame('Laporan', $report['title']);
        $headings = $report['headings'];
        $this->assertSame(['Reff ID', 'Nama Pelanggan'], array_slice($headings, 0, 2));
        $this->assertEmpty(preg_grep('/ - Foto /', $headings));
        $sk = array_search('SK - Tgl CGP Approval', $headings);
        $this->assertSame(['PNEUMATIC SK START', 'PNEUMATIC SK FINISH', 'VALVE SK', 'SR - Tgl Pemasangan'], array_slice($headings, $sk + 1, 4));
        $gasIn = array_search('GasIn - Tgl CGP Approval', $headings);
        $this->assertSame(['BUBBLE TEST GAS IN', 'REGULATOR GAS IN', 'KOMPOR MENYALA GAS IN'], array_slice($headings, $gasIn + 1));
        $this->assertCount(count($headings), $report['rows'][0]);
        $this->assertSame(['00770001', 'Budi Santoso'], array_slice($report['rows'][0], 0, 2));
        $row = array_combine($headings, $report['rows'][0]);
        $link = fn (string $key) => 'https://drive.google.com/file/d/'.DriveUpload::where('item_key', $key)->value('drive_file_id').'/view';
        $this->assertSame($link('photo:valve'), $row['VALVE SK']);
        $this->assertSame('', $row['PNEUMATIC SK START']);           // not sent: no link
        $this->assertStringNotContainsString($link('photo:isometrik_scan'), json_encode($sheet['sheets']));   // documents are not linked
        $this->assertSame('Data Pelanggan', $data['title']);
        $this->assertSame('ID Reff', $data['headings'][0]);
        $this->assertSame([['770001', 'Budi Santoso']], array_map(fn ($row) => array_slice($row, 0, 2), $data['rows']));
        $this->assertStringNotContainsString('example.test', json_encode($sheet['sheets']));   // never a link to the app

        $this->assertSame(3, DriveUpload::where('status', DriveUpload::STATUS_SENT)->count());
    }

    public function test_the_report_links_only_the_photos_sent_to_this_drive(): void
    {
        $this->customer('770011', 'Sari');
        $other = $this->connection(Project::create(['nama_proyek' => 'Proyek B', 'kode_proyek' => 'PB']));
        $log = fn (DriveConnection $connection, string $key, string $status, string $id) => DriveUpload::create([
            'drive_connection_id' => $connection->id, 'reff_id_pelanggan' => '770011', 'module' => 'sk', 'item_key' => $key,
            'file_name' => $key, 'status' => $status, 'drive_file_id' => $id, 'attempts' => 1,
        ]);
        $log($this->connection, 'photo:valve', DriveUpload::STATUS_SENT, 'VALVE');
        $log($this->connection, 'photo:pneumatic_finish', DriveUpload::STATUS_FAILED, 'FINISH');
        $log($this->connection, 'doc:ba_sk', DriveUpload::STATUS_SENT, 'BA');
        $log($other, 'photo:pneumatic_start', DriveUpload::STATUS_SENT, 'OTHER');

        app(DriveSyncService::class)->sendSheet($this->connection);

        $sheets = collect($this->sent)->where('action', 'sheet')->last()['payload']['sheets'];
        $row = array_combine($sheets[0]['headings'], $sheets[0]['rows'][0]);
        $this->assertSame('https://drive.google.com/file/d/VALVE/view', $row['VALVE SK']);
        $this->assertSame('', $row['PNEUMATIC SK FINISH']);          // failed: no link
        $this->assertSame('', $row['PNEUMATIC SK START']);           // sent to another Drive only
        $this->assertSame('', $row['PONDASI SR']);                   // no SR yet
        $this->assertStringNotContainsString('/d/BA/', json_encode($sheets));   // a document (PDF), not a photo
    }

    public function test_the_spreadsheet_is_written_only_at_a_cgp_approval_with_every_customer(): void
    {
        CalonPelanggan::withoutGlobalScopes()->create([
            'project_id' => $this->project->id, 'reff_id_pelanggan' => '770009', 'nama_pelanggan' => 'Baru', 'alamat' => 'Jl. Uji',
            'no_telepon' => '081200000000', 'status' => 'lanjut', 'progress_status' => 'validasi', 'tanggal_registrasi' => now(),
        ]);
        CalonPelanggan::withoutGlobalScopes()->where('reff_id_pelanggan', '770009')->first()->update(['nama_pelanggan' => 'Baru Diubah']);

        $this->assertSame([], $this->sent);                          // a new or edited customer writes nothing

        $this->approve($this->customer('770001', 'Budi'));
        $rows = collect($this->sent)->where('action', 'sheet')->last()['payload']['sheets'][1]['rows'];
        $this->assertEqualsCanonicalizing(['770001', '770009'], array_column($rows, 0));
        $this->assertContains('Baru Diubah', array_column($rows, 1));
    }

    public function test_a_module_completed_photo_by_photo_is_cgp_approved_and_sent(): void
    {
        $sk = $this->customer('770003', 'Dewi');
        $sk->forceFill(['tracer_approved_at' => null])->save();
        foreach ($sk->getRequiredPhotos() as $slot) {
            Storage::disk('public')->put("sk/770003/{$slot}.jpg", 'isi');
            PhotoApproval::withoutGlobalScopes()->firstOrCreate(
                ['reff_id_pelanggan' => '770003', 'module_name' => 'sk', 'photo_field_name' => $slot],
                ['photo_url' => "https://example.test/{$slot}.jpg", 'storage_path' => "sk/770003/{$slot}.jpg", 'photo_status' => 'cgp_approved',
                    'tracer_approved_at' => now(), 'cgp_approved_at' => now()],
            );
        }

        // What every CGP approval (one photo, one BA, the whole module) ends with.
        $sk->syncModuleStatusFromPhotos();

        $sk->refresh();
        $this->assertSame('completed', $sk->module_status);
        $this->assertNotNull($sk->cgp_approved_at);
        $this->assertNotNull($sk->tracer_approved_at);
        $this->assertNotSame([], $this->uploadedPaths());
        $this->assertNotNull(collect($this->sent)->where('action', 'sheet')->last());
    }

    public function test_only_the_chosen_isometric_goes_to_the_drive(): void
    {
        $sk = $this->customer('770004', 'Rina');
        $names = fn () => array_column(app(DriveSyncService::class)->files(
            CalonPelanggan::withoutGlobalScopes()->where('reff_id_pelanggan', '770004')->first(), 'sk', ['documents', 'photos', 'isometric'],
        ), 'name');

        $sk->forceFill(['isometric_source' => 'aplikasi'])->saveQuietly();
        $this->assertContains('Isometric_SK_Rina_770004.pdf', $names());           // the app drawing (document)
        $this->assertNotContains('photo:isometrik_scan', array_column(app(DriveSyncService::class)->files(
            CalonPelanggan::withoutGlobalScopes()->where('reff_id_pelanggan', '770004')->first(), 'sk', ['documents', 'photos', 'isometric'],
        ), 'key'));

        $sk->forceFill(['isometric_source' => 'gambar'])->saveQuietly();
        $files = app(DriveSyncService::class)->files(CalonPelanggan::withoutGlobalScopes()->where('reff_id_pelanggan', '770004')->first(), 'sk', ['documents', 'photos', 'isometric']);
        $this->assertContains('photo:isometrik_scan', array_column($files, 'key'));
        $this->assertNotContains('doc:isometrik_sk', array_column($files, 'key'));
        $this->assertContains('BA_SK_Rina_770004.pdf', $names());
    }

    public function test_the_sr_module_sends_both_ba_mgrt_and_ba_sr(): void
    {
        CalonPelanggan::withoutGlobalScopes()->create([
            'project_id' => $this->project->id, 'reff_id_pelanggan' => '770005', 'nama_pelanggan' => 'Tono', 'alamat' => 'Jl. Uji',
            'no_telepon' => '081200000000', 'status' => 'lanjut', 'progress_status' => 'sr', 'tanggal_registrasi' => now(),
        ]);
        $customer = CalonPelanggan::withoutGlobalScopes()->where('reff_id_pelanggan', '770005')->first();

        $files = collect(app(DriveSyncService::class)->files($customer, 'sr', ['documents']))->pluck('name', 'key');

        $this->assertSame('BA_SR_MGRT_Tono_770005.pdf', $files['doc:mgrt']);
        $this->assertSame('BA_SR_Tono_770005.pdf', $files['doc:ba_sr']);
    }

    public function test_nothing_is_sent_before_cgp_approval_or_to_other_projects_or_disconnected_drives(): void
    {
        $other = Project::create(['nama_proyek' => 'Proyek B', 'kode_proyek' => 'PB']);
        $this->connection->update(['status' => DriveConnection::STATUS_DISCONNECTED]);
        $this->connection($other);

        $sk = $this->customer('770001', 'Budi');
        $sk->forceFill(['notes' => 'x'])->save();         // not approved yet
        $this->approve($sk);                              // approved, but its project's Drive is disconnected

        $this->assertSame([], $this->sent);
        $this->assertSame(0, DriveUpload::count());
    }

    public function test_sync_after_reconnect_sends_only_what_is_missing(): void
    {
        $this->approve($this->customer('770001', 'Budi'));
        $this->connection->update(['status' => DriveConnection::STATUS_DISCONNECTED]);
        $this->approve($this->customer('770002', 'Sari'));         // missed while disconnected
        $this->sent = [];

        $this->connection->update(['status' => DriveConnection::STATUS_ACTIVE]);
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('super_admin');
        $this->actingAs($admin)->post("/admin/drive-connections/{$this->connection->id}/sync")->assertSessionHas('success');

        $this->assertSame([
            '01. SK/'.$this->day().'_Sari_770002/Isometric_SK_Sari_770002.pdf',
            '01. SK/'.$this->day().'_Sari_770002/Valve_SK_Sari_770002.jpg',
        ], $this->uploadedPaths());
        $this->assertCount(2, collect($this->sent)->where('action', 'sheet')->last()['payload']['sheets'][1]['rows']);
    }

    public function test_failed_files_are_logged_and_sent_again(): void
    {
        $sk = $this->customer('770001', 'Budi');
        $this->scriptFails = true;
        try {
            $this->approve($sk);
        } catch (\RuntimeException) {
            // the sync queue rethrows the job's failure
        }
        $this->assertSame(2, DriveUpload::where('status', DriveUpload::STATUS_FAILED)->where('module', 'sk')->count());
        $this->assertSame('Drive penuh', DriveUpload::where('module', 'sk')->first()->error);

        $this->scriptFails = false;
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $admin->projects()->attach($this->project->id);
        $this->actingAs($admin)->post("/admin/drive-connections/{$this->connection->id}/retry")->assertSessionHas('success');

        $this->assertSame(0, DriveUpload::where('status', DriveUpload::STATUS_FAILED)->count());
        $this->assertCount(2, $this->uploadedPaths());
    }

    public function test_a_new_cgp_approval_sends_the_files_again(): void
    {
        $sk = $this->customer('770001', 'Budi');
        $this->approve($sk);
        $this->sent = [];

        $this->travel(5)->minutes();
        $sk->forceFill(['cgp_approved_at' => null])->save();
        $this->approve($sk);

        $this->assertCount(2, $this->uploadedPaths());
    }
}
