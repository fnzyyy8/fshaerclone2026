<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Imports\CoordinateImport;
use App\Models\CalonPelanggan;
use App\Models\Project;
use App\Services\CustomerImportService;
use App\Services\ExcelService;
use App\Support\Customers\CustomerSheet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Facades\Excel;

class ImportController extends Controller
{
    /** Import Calon Pelanggan: one project per file, rows with anomalies are refused (CustomerImportService). */
    public function formCalonPelanggan(Request $request): InertiaResponse
    {
        $projects = $request->user()->accessibleProjects();

        return Inertia::render('imports/CustomerImport', [
            'projects' => $projects->map(fn (Project $p) => ['id' => $p->id, 'nama_proyek' => $p->nama_proyek, 'kode_proyek' => $p->kode_proyek])->values(),
            'templateUrl' => route('imports.calon-pelanggan.template'),
            'importUrl' => route('imports.calon-pelanggan.import'),
            'columns' => CustomerSheet::headings(),
            'jenis' => array_values(CustomerSheet::JENIS),
            'results' => session('customer_import_results'),
        ]);
    }

    /**
     * One page (imports/SimpleImport) for the plain "file + mode" imports.
     */
    private function renderSimpleImport(string $title, string $templateUrl, string $importUrl, ?array $results, ?string $reportPath): InertiaResponse
    {
        return Inertia::render('imports/SimpleImport', [
            'title' => $title,
            'templateUrl' => $templateUrl,
            'importUrl' => $importUrl,
            'results' => $results,
            'reportUrl' => $reportPath ? route('imports.report.download', ['path' => $reportPath]) : null,
        ]);
    }

    public function importCalonPelanggan(Request $request, CustomerImportService $service)
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240'],
            'mode' => ['required', 'in:dry-run,commit'],
            'project_id' => ['required', 'integer', 'exists:projects,id'],
        ], ['project_id.required' => 'Pilih proyek tujuan import.']);

        $project = Project::findOrFail($data['project_id']);
        abort_unless($request->user()->canAccessProject($project->id), 403, 'Anda tidak memiliki akses ke proyek ini.');

        @set_time_limit(0);
        DB::connection()->disableQueryLog();

        $commit = $data['mode'] === 'commit';
        $results = $service->import($request->file('file')->getRealPath(), $project, $commit);

        Log::info('Calon pelanggan import', [
            'mode' => $data['mode'], 'project_id' => $project->id, 'user_id' => $request->user()->id,
            'total' => $results['total'], 'created' => $results['created'], 'updated' => $results['updated'], 'failed' => count($results['failed']),
        ]);

        return back()->with('customer_import_results', [
            ...$results,
            'mode' => $data['mode'],
            'project' => $project->nama_proyek,
            'file' => $request->file('file')->getClientOriginalName(),
        ]);
    }

    // opsional: download file report json
    public function downloadReport(Request $request)
    {
        $path = $request->query('path');
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response()->download(Storage::disk('local')->path($path), basename($path), [
            'Content-Type' => 'application/json',
        ]);
    }

    /** Template: the CustomerSheet columns, a guide, and the project coverage when ?project_id is given. */
    public function downloadTemplateCalonPelanggan(Request $request, ExcelService $excel)
    {
        $book = $excel->newBook();
        $example = [
            'reff_id_pelanggan' => '00442142', 'nama_pelanggan' => 'Budi Santoso', 'no_telepon' => '081234567890',
            'no_ktp' => '3404012345678901', 'email' => '', 'alamat' => 'Jl. Kaliurang Km 5 No. 10', 'rt' => '001', 'rw' => '002',
            'padukuhan' => 'Karangwuni', 'kelurahan' => 'Caturtunggal', 'kecamatan' => 'Depok', 'kota_kabupaten' => 'Sleman',
            'provinsi' => 'DI Yogyakarta', 'jenis_pelanggan' => 'Pengembangan', 'latitude' => '', 'longitude' => '', 'keterangan' => '',
        ];
        $excel->addSheet($book, 'Data Pelanggan', CustomerSheet::headings(), [array_values(array_merge(array_fill_keys(array_keys(CustomerSheet::COLUMNS), ''), $example))], CustomerSheet::textIndexes());

        $excel->addSheet($book, 'Petunjuk', ['Aturan'], array_map(fn ($line) => [$line], [
            'Isi data di sheet "Data Pelanggan", satu baris per pelanggan. Hapus baris contoh sebelum import.',
            'Wajib untuk pelanggan baru: ID Reff, Nama Pelanggan, No Telepon, Alamat, Kelurahan, Kecamatan, Kota/Kabupaten.',
            'ID Reff yang sudah ada di proyek yang sama akan diperbarui; sel kosong tidak mengubah data tersimpan.',
            'Baris ditolak bila: ID Reff atau No KTP ganda di file, ID Reff terdaftar di proyek lain, No KTP milik pelanggan lain,',
            'wilayah di luar cakupan proyek, atau kelurahan/kecamatan tercatat di wilayah induk berbeda.',
            'Jenis Pelanggan: '.implode(', ', CustomerSheet::JENIS).' (kosong = Pengembangan).',
            'Latitude dan Longitude diisi berdua (contoh -7.7650486 dan 110.3845224).',
        ]));

        $project = $request->integer('project_id') ? Project::with('regions')->find($request->integer('project_id')) : null;
        if ($project && $project->regions->isNotEmpty() && $request->user()->canAccessProject($project->id)) {
            $excel->addSheet($book, 'Cakupan Wilayah', ['Provinsi', 'Kota/Kabupaten', 'Kecamatan', 'Kelurahan', 'Padukuhan'],
                $project->regions->map(fn ($r) => [$r->provinsi, $r->kota_kabupaten, $r->kecamatan, $r->kelurahan, $r->padukuhan]));
        }

        return $excel->download($book, 'template_import_calon_pelanggan'.($project ? '_'.$project->kode_proyek : '').'.xlsx');
    }

    // =============== COORDINATE IMPORT METHODS ===============

    public function formCoordinates(): InertiaResponse
    {
        $r = session('coordinate_import_results');

        return $this->renderSimpleImport(
            title: 'Import Koordinat Pelanggan',
            templateUrl: route('imports.coordinates.template'),
            importUrl: route('imports.coordinates.import'),
            results: $r ? [
                ['label' => 'Berhasil', 'value' => $r['success'], 'color' => 'green'],
                ['label' => 'Diperbarui', 'value' => $r['updated'], 'color' => 'blue'],
                ['label' => 'Tidak ditemukan', 'value' => $r['not_found'], 'color' => 'yellow'],
                ['label' => 'Gagal', 'value' => count($r['failed']), 'color' => 'red'],
            ] : null,
            reportPath: $r['report_path'] ?? null,
        );
    }

    public function importCoordinates(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv'],
            'mode' => ['required', 'in:dry-run,commit'],
            'heading_row' => ['nullable', 'integer', 'min:1'],
            'save_report' => ['nullable', 'boolean'],
        ]);

        // Anti-timeout & memory optimization
        @ini_set('max_execution_time', '0');
        @set_time_limit(0);
        DB::connection()->disableQueryLog();

        $dryRun = $request->input('mode') === 'dry-run';
        $headingRow = (int) $request->input('heading_row', 1);

        $import = new CoordinateImport($dryRun, $headingRow);
        $read = fn () => Excel::import($import, $request->file('file'));
        // One realtime broadcast for the whole file (see CalonPelanggan::broadcastingOnce).
        $dryRun ? $read() : CalonPelanggan::broadcastingOnce($read);

        $results = $import->getResults();

        if ($request->boolean('save_report')) {
            $path = 'import-reports/coordinates-'.now()->format('Ymd_His').'.json';
            Storage::disk('local')->put($path, json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            $results['report_path'] = $path;
        }

        return back()->with('coordinate_import_results', $results);
    }

    public function downloadTemplateCoordinates()
    {
        $templateData = [
            [
                'reff_id',
                'lat',
                'lng',
            ],
            [
                '437024',
                '-7.7650486',
                '110.3845224',
            ],
            [
                '437039',
                '-7.7670702',
                '110.3853741',
            ],
            [
                '437032',
                '-7.7668456',
                '110.3854718',
            ],
        ];

        return Excel::download(new class($templateData) implements FromArray, WithHeadings
        {
            private $data;

            public function __construct($data)
            {
                $this->data = $data;
            }

            public function array(): array
            {
                return array_slice($this->data, 1);
            }

            public function headings(): array
            {
                return $this->data[0];
            }
        }, 'template_import_coordinates.xlsx');
    }
}
