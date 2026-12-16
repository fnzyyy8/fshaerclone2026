<?php

namespace Tests\Feature;

use App\Events\CustomersChanged;
use App\Models\CalonPelanggan;
use App\Models\Project;
use App\Models\ProjectRegion;
use App\Models\User;
use App\Services\ExcelService;
use App\Support\Customers\CustomerSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Import Calon Pelanggan (CustomerImportService): new and known ID Reff, and every anomaly
 * that refuses a row (duplicates, other project, region outside the coverage, bad values).
 */
class CustomerImportTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $admin;

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::create(['nama_proyek' => 'Proyek Sleman', 'kode_proyek' => 'SLM']);
        ProjectRegion::create([
            'project_id' => $this->project->id, 'provinsi' => 'DI Yogyakarta', 'kota_kabupaten' => 'Sleman',
            'kecamatan' => 'Depok', 'kelurahan' => 'Caturtunggal', 'padukuhan' => null,
        ]);
        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');
        $this->admin->projects()->attach($this->project->id);
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    /** A row in CustomerSheet order from column => value. */
    private function row(array $values): array
    {
        return array_values(array_merge(array_fill_keys(array_keys(CustomerSheet::COLUMNS), null), $values));
    }

    private function valid(string $reff, array $override = []): array
    {
        return $this->row([
            'reff_id_pelanggan' => $reff, 'nama_pelanggan' => "Pelanggan {$reff}", 'no_telepon' => '081234567890',
            'alamat' => 'Jl. Uji', 'kelurahan' => 'caturtunggal', 'kecamatan' => 'DEPOK', 'kota_kabupaten' => 'Sleman',
            'jenis_pelanggan' => 'Penetrasi', ...$override,
        ]);
    }

    private function upload(array $rows): UploadedFile
    {
        $excel = new ExcelService;
        $book = $excel->newBook();
        $excel->addSheet($book, 'Data Pelanggan', CustomerSheet::headings(), $rows, CustomerSheet::textIndexes());
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        (new Xlsx($book))->save($path);
        $this->files[] = $path;

        return new UploadedFile($path, 'pelanggan.xlsx', null, null, true);
    }

    private function import(array $rows, string $mode = 'commit'): array
    {
        $this->actingAs($this->admin)
            ->post('/imports/calon-pelanggan', ['file' => $this->upload($rows), 'mode' => $mode, 'project_id' => $this->project->id])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        return session('customer_import_results');
    }

    private function errorsOf(array $results, string $reff): string
    {
        return implode(' ', collect($results['failed'])->firstWhere('reff', $reff)['errors'] ?? []);
    }

    public function test_valid_rows_are_created_in_the_project_with_the_coverage_spelling(): void
    {
        $results = $this->import([$this->valid('442142'), $this->valid('ABC01', ['latitude' => '-7.76', 'longitude' => '110.38'])]);

        $this->assertSame(2, $results['created']);
        $this->assertSame([], $results['failed']);
        $customer = CalonPelanggan::withoutGlobalScopes()->find('00442142');
        $this->assertSame($this->project->id, (int) $customer->project_id);
        $this->assertSame('Caturtunggal', $customer->kelurahan);
        $this->assertSame('Depok', $customer->kecamatan);
        $this->assertSame('DI Yogyakarta', $customer->provinsi);
        $this->assertSame('penetrasi', $customer->jenis_pelanggan);
        $this->assertSame('081234567890', $customer->no_telepon);
        $this->assertSame('lanjut', $customer->status);
        $this->assertSame('excel_import', CalonPelanggan::withoutGlobalScopes()->find('ABC01')->coordinate_source);
    }

    public function test_an_import_broadcasts_one_change_for_the_whole_file(): void
    {
        Event::fake([CustomersChanged::class]);

        $this->import([$this->valid('00000011'), $this->valid('00000012'), $this->valid('00000013')]);

        Event::assertDispatchedTimes(CustomersChanged::class, 1);
        Event::assertDispatched(CustomersChanged::class, fn (CustomersChanged $e) => $e->action === 'bulk');

        // A single save afterwards broadcasts again as usual.
        CalonPelanggan::withoutGlobalScopes()->find('00000011')->update(['alamat' => 'Jl. Lain']);
        Event::assertDispatchedTimes(CustomersChanged::class, 2);
    }

    public function test_a_dry_run_broadcasts_nothing(): void
    {
        Event::fake([CustomersChanged::class]);

        $this->import([$this->valid('00000014')], 'dry-run');

        Event::assertNotDispatched(CustomersChanged::class);
    }

    public function test_dry_run_saves_nothing(): void
    {
        $results = $this->import([$this->valid('00000001')], 'dry-run');

        $this->assertSame(1, $results['created']);
        $this->assertDatabaseCount('calon_pelanggan', 0);
    }

    public function test_a_known_reff_is_updated_and_empty_cells_keep_the_saved_value(): void
    {
        $this->import([$this->valid('00000002', ['no_ktp' => '3404010000000001'])]);

        $results = $this->import([$this->row(['reff_id_pelanggan' => '00000002', 'alamat' => 'Jl. Baru'])]);

        $this->assertSame(1, $results['updated']);
        $customer = CalonPelanggan::withoutGlobalScopes()->find('00000002');
        $this->assertSame('Jl. Baru', $customer->alamat);
        $this->assertSame('3404010000000001', $customer->no_ktp);
        $this->assertSame('Pelanggan 00000002', $customer->nama_pelanggan);
    }

    public function test_rows_with_anomalies_are_refused_and_not_saved(): void
    {
        $other = Project::create(['nama_proyek' => 'Proyek Lain', 'kode_proyek' => 'LAIN']);
        CalonPelanggan::withoutGlobalScopes()->create([
            'reff_id_pelanggan' => '00000099', 'project_id' => $other->id, 'nama_pelanggan' => 'Lain', 'alamat' => 'X',
            'no_telepon' => '0811', 'no_ktp' => '3404019999999999', 'status' => 'lanjut', 'progress_status' => 'validasi',
        ]);

        $results = $this->import([
            $this->valid('00000010'),
            $this->valid('00000010'),                                              // duplicate ID Reff
            $this->valid('00000011', ['no_ktp' => '3404011111111111']),
            $this->valid('00000012', ['no_ktp' => '3404011111111111']),          // duplicate No KTP
            $this->valid('00000013', ['no_ktp' => '3404019999999999']),          // KTP of another customer
            $this->valid('00000099'),                                              // ID Reff of another project
            $this->valid('00000014', ['kelurahan' => 'Condongcatur']),           // outside the coverage
            $this->valid('00000015', ['jenis_pelanggan' => 'Industri']),         // unknown jenis
            $this->valid('00000016', ['no_telepon' => '08-abc', 'latitude' => '-7.7']),
            $this->valid('00000017', ['nama_pelanggan' => null]),                  // required for a new customer
            $this->valid('00000018'),                                              // the only valid row
        ]);

        $this->assertSame(1, $results['created']);
        $this->assertCount(10, $results['failed']);
        $this->assertStringContainsString('ID Reff 00000010 ganda', $this->errorsOf($results, '00000010'));
        $this->assertStringContainsString('No KTP 3404011111111111 ganda', $this->errorsOf($results, '00000012'));
        $this->assertStringContainsString('sudah dipakai pelanggan 00000099', $this->errorsOf($results, '00000013'));
        $this->assertStringContainsString('proyek lain', $this->errorsOf($results, '00000099'));
        $this->assertStringContainsString('tidak termasuk cakupan proyek', $this->errorsOf($results, '00000014'));
        $this->assertStringContainsString('Jenis pelanggan "Industri"', $this->errorsOf($results, '00000015'));
        $this->assertStringContainsString('No Telepon', $this->errorsOf($results, '00000016'));
        $this->assertStringContainsString('Latitude dan Longitude', $this->errorsOf($results, '00000016'));
        $this->assertStringContainsString('Nama Pelanggan wajib diisi', $this->errorsOf($results, '00000017'));

        $this->assertSame(['00000018', '00000099'], CalonPelanggan::withoutGlobalScopes()->orderBy('reff_id_pelanggan')->pluck('reff_id_pelanggan')->all());
    }

    public function test_without_a_coverage_list_an_inconsistent_kelurahan_is_refused(): void
    {
        ProjectRegion::query()->delete();

        $results = $this->import([
            $this->valid('00000020'),
            $this->valid('00000021', ['kecamatan' => 'Mlati']),
            $this->valid('00000022', ['kelurahan' => 'Sinduadi', 'kecamatan' => 'Mlati']),
        ]);

        $this->assertSame(1, $results['created']);
        $this->assertStringContainsString('Kelurahan', $this->errorsOf($results, '00000021'));
        $this->assertStringContainsString('wilayah induk yang berbeda', $this->errorsOf($results, '00000020'));
    }

    public function test_project_is_required_and_must_be_accessible(): void
    {
        $other = Project::create(['nama_proyek' => 'Proyek Lain', 'kode_proyek' => 'LAIN']);

        $this->actingAs($this->admin)
            ->post('/imports/calon-pelanggan', ['file' => $this->upload([$this->valid('1')]), 'mode' => 'commit'])
            ->assertSessionHasErrors('project_id');
        $this->actingAs($this->admin)
            ->post('/imports/calon-pelanggan', ['file' => $this->upload([$this->valid('1')]), 'mode' => 'commit', 'project_id' => $other->id])
            ->assertForbidden();
    }

    public function test_a_file_without_the_id_reff_column_is_refused(): void
    {
        $excel = new ExcelService;
        $book = $excel->newBook();
        $excel->addSheet($book, 'Sheet', ['Nama', 'Alamat'], [['Budi', 'Jl. A']]);
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        (new Xlsx($book))->save($path);
        $this->files[] = $path;

        $this->actingAs($this->admin)->post('/imports/calon-pelanggan', [
            'file' => new UploadedFile($path, 'x.xlsx', null, null, true), 'mode' => 'commit', 'project_id' => $this->project->id,
        ]);

        $this->assertStringContainsString('ID Reff', session('customer_import_results')['error']);
    }

    public function test_template_and_export_use_the_import_columns(): void
    {
        $template = $this->actingAs($this->admin)->get('/imports/calon-pelanggan/template?project_id='.$this->project->id)->assertOk();
        $book = IOFactory::load($template->baseResponse->getFile()->getPathname());
        $this->assertSame(['Data Pelanggan', 'Petunjuk', 'Cakupan Wilayah'], $book->getSheetNames());
        $this->assertSame(CustomerSheet::headings(), $book->getSheet(0)->rangeToArray('A1:Q1')[0]);
        $this->assertSame('00442142', $book->getSheet(0)->getCell('A2')->getValue());

        $this->import([$this->valid('00000030', ['no_ktp' => '3404010000000030'])]);
        $export = $this->actingAs($this->admin)->get('/customers/export')->assertOk();
        $sheet = IOFactory::load($export->baseResponse->getFile()->getPathname())->getSheetByName('Data Pelanggan');
        $this->assertSame(CustomerSheet::headings(), $sheet->rangeToArray('A1:Q1')[0]);
        $this->assertSame('00000030', $sheet->getCell('A2')->getValue());
        $this->assertSame('Penetrasi', $sheet->getCell('N2')->getValue());
    }
}
