<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Imports\CalonPelangganImport;
use App\Imports\CoordinateImport;
use App\Imports\SkBeritaAcaraImport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Maatwebsite\Excel\Facades\Excel;

class ImportController extends Controller
{
    public function formCalonPelanggan(): InertiaResponse
    {
        $r = session('import_results');

        return $this->renderSimpleImport(
            title: 'Import Calon Pelanggan',
            templateUrl: route('imports.calon-pelanggan.template'),
            importUrl: route('imports.calon-pelanggan.import'),
            results: $r ? [
                ['label' => 'Created', 'value' => $r['success'], 'color' => 'green'],
                ['label' => 'Updated', 'value' => $r['updated'], 'color' => 'blue'],
                ['label' => 'Failed', 'value' => count($r['failed']), 'color' => 'red'],
            ] : null,
            reportPath: $r['report_path'] ?? null,
        );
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

    public function importCalonPelanggan(Request $request)
    {
        $request->validate([
            'file'        => ['required','file','mimes:xlsx,xls,csv'],
            'mode'        => ['required','in:dry-run,commit'],
            'heading_row' => ['nullable','integer','min:1'],
            'save_report' => ['nullable','boolean'],
        ]);

        // anti-timeout & hemat memori
        @ini_set('max_execution_time', '0');
        @set_time_limit(0);
        DB::connection()->disableQueryLog();

        $dryRun     = $request->input('mode') === 'dry-run';
        $headingRow = (int) $request->input('heading_row', 1);

        $import = new CalonPelangganImport($dryRun, $headingRow);
        Excel::import($import, $request->file('file'));

        $results = $import->getResults();

        if ($request->boolean('save_report')) {
            $path = 'import-reports/calon-pelanggan-'.now()->format('Ymd_His').'.json';
            Storage::disk('local')->put($path, json_encode($results, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
            $results['report_path'] = $path;
        }

        return back()->with('import_results', $results);
    }

    // opsional: download file report json
    public function downloadReport(Request $request)
    {
        $path = $request->query('path');
        abort_unless($path && Storage::disk('local')->exists($path), 404);
        return response()->download(Storage::disk('local')->path($path), basename($path), [
            'Content-Type' => 'application/json'
        ]);
    }

    public function downloadTemplateCalonPelanggan()
    {
        $templateData = [
            [
                'ID Reff',
                'Nama',
                'Alamat',
                'RT',
                'RW',
                'Nomor Ponsel',
                'No KTP',
                'Kelurahan',
                'Kota/Kabupaten',
                'Kecamatan',
                'Padukuhan',
                'Jenis Calon Pelanggan'
            ],
            [
                '00442142',
                'John Doe',
                'Jl. Malioboro No. 123',
                '01',
                '02',
                '08123456789',
                '3374012345678901',
                'Caturtunggal',
                'Sleman',
                'Depok',
                'Mrican',
                'Pengembangan'
            ],
            [
                '00551234',
                'Jane Smith',
                'Jl. Solo No. 456',
                '02',
                '03',
                '08129876543',
                '3374019876543210',
                'Caturtunggal',
                'Sleman',
                'Depok',
                'Karanggayam',
                'Penetrasi'
            ]
        ];

        return Excel::download(new class($templateData) implements
            \Maatwebsite\Excel\Concerns\FromArray,
            \Maatwebsite\Excel\Concerns\WithHeadings
        {
            private $data;

            public function __construct($data) {
                $this->data = $data;
            }

            public function array(): array {
                return array_slice($this->data, 1);
            }

            public function headings(): array {
                return $this->data[0];
            }
        }, 'template_import_calon_pelanggan.xlsx');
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
            'file'        => ['required', 'file', 'mimes:xlsx,xls,csv'],
            'mode'        => ['required', 'in:dry-run,commit'],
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
        Excel::import($import, $request->file('file'));

        $results = $import->getResults();

        if ($request->boolean('save_report')) {
            $path = 'import-reports/coordinates-' . now()->format('Ymd_His') . '.json';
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
                'lng'
            ],
            [
                '437024',
                '-7.7650486',
                '110.3845224'
            ],
            [
                '437039',
                '-7.7670702',
                '110.3853741'
            ],
            [
                '437032',
                '-7.7668456',
                '110.3854718'
            ]
        ];

        return Excel::download(new class($templateData) implements
            \Maatwebsite\Excel\Concerns\FromArray,
            \Maatwebsite\Excel\Concerns\WithHeadings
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

    // =============== SK BERITA ACARA IMPORT METHODS (OLD - Keep for backward compatibility) ===============

    public function formSkBeritaAcara()
    {
        // Redirect to new evidence import form
        return redirect()->route('imports.evidence.form');
    }

    // =============== EVIDENCE IMPORT METHODS (SK/SR) ===============

    public function formEvidence(): InertiaResponse
    {
        return Inertia::render('imports/Evidence', [
            'templateUrl' => route('imports.evidence.template'),
            'importUrl' => route('imports.evidence.import'),
        ]);
    }

    public function importEvidence(Request $request)
    {
        $request->validate([
            'file'               => ['required', 'file', 'mimes:xlsx,xls,csv'],
            'drive_folder_link'  => ['required', 'string'],
            'module'             => ['required', 'in:SK,SR,GAS_IN'],
            'mode'               => ['required', 'in:dry-run,commit'],
            'evidence_type'      => ['required', 'string'],
            'force_update'       => ['nullable', 'boolean'],
            'heading_row'        => ['nullable', 'integer', 'min:1'],
            'save_report'        => ['nullable', 'boolean'],
        ]);

        // Get parameters
        $driveFolderLink = $request->input('drive_folder_link');
        $module = strtoupper($request->input('module')); // SK or SR
        $dryRun = $request->input('mode') === 'dry-run';
        $headingRow = (int) $request->input('heading_row', 1);
        $evidenceType = $request->input('evidence_type');
        $forceUpdate = $request->boolean('force_update');
        $userId = auth()->id() ?? 1;

        // Release session lock
        session()->save();
        if (function_exists('session_write_close')) {
            session_write_close();
        }
        ignore_user_abort(true);

        // Anti-timeout & memory optimization
        @ini_set('max_execution_time', '0');
        @set_time_limit(0);
        DB::connection()->disableQueryLog();

        try {
            $import = new \App\Imports\EvidenceImport(
                driveFolderLink: $driveFolderLink,
                module: $module,
                dryRun: $dryRun,
                headingRow: $headingRow,
                evidenceType: $evidenceType,
                forceUpdate: $forceUpdate,
                userId: $userId
            );
            Excel::import($import, $request->file('file'));

            $results = $import->getResults();

            if ($request->boolean('save_report')) {
                $path = 'import-reports/evidence-' . strtolower($module) . '-' . now()->format('Ymd_His') . '.json';
                Storage::disk('local')->put($path, json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                $results['report_path'] = $path;
            }

            // Return JSON for AJAX requests
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'results' => $results,
                    'message' => 'Import berhasil diproses'
                ]);
            }

            return back()->with('evidence_import_results', $results);

        } catch (\Throwable $e) {
            Log::error('Evidence import failed', [
                'module' => $module,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            // Return JSON for AJAX requests
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Import gagal: ' . $e->getMessage(),
                    'error' => $e->getMessage()
                ], 500);
            }

            return back()->withErrors([
                'import' => 'Import gagal: ' . $e->getMessage()
            ])->withInput();
        }
    }

    public function importSkBeritaAcara(Request $request)
    {
        $request->validate([
            'file'               => ['required', 'file', 'mimes:xlsx,xls,csv'],
            'drive_folder_link'  => ['required', 'string'],
            'mode'               => ['required', 'in:dry-run,commit'],
            'evidence_type'      => ['required', 'in:berita_acara,isometrik_scan,pneumatic_start,pneumatic_finish,valve'],
            'force_update'       => ['nullable', 'boolean'],
            'heading_row'        => ['nullable', 'integer', 'min:1'],
            'save_report'        => ['nullable', 'boolean'],
        ]);

        // Get Drive folder link and store user ID BEFORE closing session
        $driveFolderLink = $request->input('drive_folder_link');
        $dryRun = $request->input('mode') === 'dry-run';
        $headingRow = (int) $request->input('heading_row', 1);
        $evidenceType = $request->input('evidence_type', 'berita_acara');
        $forceUpdate = $request->boolean('force_update');
        $userId = auth()->id() ?? 1; // ⚠️ Get user ID BEFORE closing session

        // ✨ Attempt to release session lock (may not work on all environments)
        session()->save();
        if (function_exists('session_write_close')) {
            session_write_close();
        }
        ignore_user_abort(true);

        // Anti-timeout & memory optimization
        @ini_set('max_execution_time', '0');
        @set_time_limit(0);
        DB::connection()->disableQueryLog();

        try {
            $import = new SkBeritaAcaraImport(
                driveFolderLink: $driveFolderLink,
                dryRun: $dryRun,
                headingRow: $headingRow,
                evidenceType: $evidenceType,
                forceUpdate: $forceUpdate,
                userId: $userId // ✨ Pass user ID (session already closed!)
            );
            Excel::import($import, $request->file('file'));

            $results = $import->getResults();

            if ($request->boolean('save_report')) {
                $path = 'import-reports/sk-berita-acara-' . now()->format('Ymd_His') . '.json';
                Storage::disk('local')->put($path, json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                $results['report_path'] = $path;
            }

            // Return JSON for AJAX requests
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'results' => $results,
                    'message' => 'Import berhasil diproses'
                ]);
            }

            return back()->with('ba_import_results', $results);

        } catch (\Throwable $e) {
            Log::error('SK Berita Acara import failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            // Return JSON for AJAX requests
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Import gagal: ' . $e->getMessage(),
                    'error' => $e->getMessage()
                ], 500);
            }

            return back()->withErrors([
                'import' => 'Import gagal: ' . $e->getMessage()
            ])->withInput();
        }
    }

    public function downloadTemplateEvidence()
    {
        $templateData = [
            [
                'reff_id',
                'nama_file'
            ],
            [
                '442439',
                '442439'
            ],
            [
                '442432',
                '442432'
            ],
            [
                '442437',
                '442437'
            ]
        ];

        return Excel::download(new class($templateData) implements
            \Maatwebsite\Excel\Concerns\FromArray,
            \Maatwebsite\Excel\Concerns\WithHeadings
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
        }, 'template_import_evidence.xlsx');
    }

    public function downloadTemplateSkBeritaAcara()
    {
        // Redirect to new template download
        return $this->downloadTemplateEvidence();
    }

}
