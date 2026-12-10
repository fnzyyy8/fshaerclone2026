<?php

namespace App\Http\Controllers;

use App\Exports\PilotComparisonExport;
use App\Models\CalonPelanggan;
use App\Models\GasInData;
use App\Models\PhotoApproval;
use App\Models\Pilot;
use App\Models\PilotComparison;
use App\Models\SkData;
use App\Models\SrData;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class PilotComparisonController extends Controller
{
    /**
     * Display index page with list of pilot upload batches
     */
    public function index(Request $request)
    {
        $query = Pilot::query()
            ->select('batch_id', 'uploaded_by', 'created_at')
            ->selectRaw('COUNT(*) as total_records')
            ->with('uploader')
            ->groupBy('batch_id', 'uploaded_by', 'created_at')
            ->orderBy('created_at', 'desc');

        $batches = $query->paginate(10);

        return view('pilot-comparison.index', compact('batches'));
    }

    /**
     * Display upload form
     */
    public function create()
    {
        return view('pilot-comparison.create');
    }

    /**
     * Preview uploaded PILOT file before comparison
     */
    public function preview(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'pilot_file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        try {
            $file = $request->file('pilot_file');

            // Parse Excel/CSV file
            $pilotData = $this->parsePilotFile($file);

            // Store file temporarily for later use
            $tempPath = $file->store('temp_pilot_uploads');

            // Store preview data in session
            session(['pilot_preview' => [
                'data' => $pilotData,
                'temp_path' => $tempPath,
                'original_name' => $file->getClientOriginalName(),
            ]]);

            return redirect()->route('pilot-comparison.preview-view');

        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', 'Terjadi kesalahan saat membaca file: '.$e->getMessage())
                ->withInput();
        }
    }

    /**
     * Display preview of PILOT data
     */
    public function previewView()
    {
        $previewData = session('pilot_preview');

        if (! $previewData) {
            return redirect()->route('pilot-comparison.create')
                ->with('error', 'Tidak ada data preview. Silakan upload file terlebih dahulu.');
        }

        // Read data from temporary file
        if (isset($previewData['temp_file']) && file_exists($previewData['temp_file'])) {
            $pilotData = json_decode(file_get_contents($previewData['temp_file']), true);
        } else {
            // Fallback to old method (data in session)
            $pilotData = $previewData['data'] ?? [];
        }

        $fileName = $previewData['original_name'];

        // Get column names from first record, exclude raw_data
        $columns = ! empty($pilotData) ? array_keys($pilotData[0]) : [];
        $columns = array_filter($columns, function ($col) {
            return $col !== 'raw_data';
        });

        return view('pilot-comparison.preview', compact('pilotData', 'fileName', 'columns'));
    }

    /**
     * Handle file upload and run comparison
     */
    public function store(Request $request)
    {
        // Check if coming from preview
        if ($request->has('from_preview') && session()->has('pilot_preview')) {
            $previewData = session('pilot_preview');

            // Read data from temporary file
            if (isset($previewData['temp_file']) && file_exists($previewData['temp_file'])) {
                $pilotData = json_decode(file_get_contents($previewData['temp_file']), true);
            } else {
                // Fallback to old method (data in session)
                $pilotData = $previewData['data'] ?? [];
            }

            try {
                // Validate date parsing before saving
                $dateIssues = $this->validateDateParsing($pilotData);

                DB::beginTransaction();

                $batchId = Str::uuid()->toString();
                $userId = auth()->id();

                // Save all PILOT data to database
                $savedCount = 0;
                foreach ($pilotData as $pilot) {
                    // Remove temporary debug fields before saving
                    unset($pilot['_original_tanggal_sk']);
                    unset($pilot['_original_tanggal_sr']);
                    unset($pilot['_original_tanggal_gas_in']);

                    $pilot['batch_id'] = $batchId;
                    $pilot['uploaded_by'] = $userId;
                    Pilot::create($pilot);
                    $savedCount++;
                }

                DB::commit();

                // Delete temporary file if exists
                if (isset($previewData['temp_file']) && file_exists($previewData['temp_file'])) {
                    @unlink($previewData['temp_file']);
                }

                // Clear session
                session()->forget('pilot_preview');

                // Prepare success message with warnings if any
                $successMessage = 'Data PILOT berhasil diupload! Total: '.$savedCount.' records';

                if (count($dateIssues) > 0) {
                    $successMessage .= '<br><br><strong>Peringatan:</strong> '.count($dateIssues).' tanggal gagal di-parse dan disimpan sebagai NULL:';
                    $successMessage .= '<ul>';
                    foreach (array_slice($dateIssues, 0, 10) as $issue) {
                        $successMessage .= '<li>Row '.$issue['row'].' - '.$issue['nama'].' ('.$issue['id_reff'].'): '.$issue['field'].' = "'.$issue['original_value'].'"</li>';
                    }
                    if (count($dateIssues) > 10) {
                        $successMessage .= '<li>... dan '.(count($dateIssues) - 10).' lainnya</li>';
                    }
                    $successMessage .= '</ul>';
                }

                return redirect()
                    ->route('pilot-comparison.index')
                    ->with('success', $successMessage);

            } catch (\Exception $e) {
                DB::rollBack();

                // Delete temporary file if exists
                if (isset($previewData['temp_file']) && file_exists($previewData['temp_file'])) {
                    @unlink($previewData['temp_file']);
                }

                return redirect()->back()
                    ->with('error', 'Terjadi kesalahan: '.$e->getMessage());
            }
        }

        // Normal upload (direct comparison without preview)
        $validator = Validator::make($request->all(), [
            'pilot_file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        try {
            DB::beginTransaction();

            $file = $request->file('pilot_file');
            $batchId = Str::uuid()->toString();

            // Parse Excel/CSV file
            $pilotData = $this->parsePilotFile($file);

            // Run comparison
            $results = $this->compareWithDatabase($pilotData, $batchId);

            DB::commit();

            return redirect()
                ->route('pilot-comparison.show', ['batch' => $batchId])
                ->with('success', 'Data PILOT berhasil diupload dan dibandingkan dengan database!');

        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()
                ->with('error', 'Terjadi kesalahan: '.$e->getMessage())
                ->withInput();
        }
    }

    /**
     * Display comparison results for a specific batch
     */
    public function show(Request $request, string $batch)
    {
        // Get ALL data for client-side rendering (no pagination)
        // This allows instant search, sort, and pagination without page reload
        $allPilots = Pilot::query()
            ->where('batch_id', $batch)
            ->get()
            ->map(function ($pilot) {
                // Create searchable string for fast filtering
                $pilot->search_text = strtolower(implode(' ', array_filter([
                    $pilot->id, $pilot->id_reff, $pilot->nama,
                    $pilot->nomor_kartu_identitas, $pilot->nomor_ponsel,
                    $pilot->alamat, $pilot->rt, $pilot->rw,
                    $pilot->id_kota_kab, $pilot->id_kecamatan, $pilot->id_kelurahan,
                    $pilot->padukuhan, $pilot->penetrasi_pengembangan,
                    $pilot->keterangan, $pilot->batal, $pilot->keterangan_batal,
                    $pilot->anomali, $pilot->tanggal_terpasang_sk,
                    $pilot->tanggal_terpasang_sr, $pilot->tanggal_terpasang_gas_in,
                ])));

                return $pilot;
            });

        // Get batch summary
        $summary = (object) [
            'total' => $allPilots->count(),
        ];

        return view('pilot-comparison.show', compact('allPilots', 'batch', 'summary'));
    }

    /**
     * Run comparison between pilot data and database
     */
    public function compare(Request $request, string $batch)
    {
        try {
            DB::beginTransaction();

            // Get all pilots for this batch
            $pilots = Pilot::where('batch_id', $batch)->get();

            $results = [
                'without_reff_id' => [],           // 1. Belum ada reff_id
                'new_customers' => [],              // 2. Reff ID ada di pilot tapi belum di database
                'incomplete_installation' => [],    // 3. Instalasi belum lengkap (gabungan SK, SR, Gas In)
                'date_differences' => [],           // 4. Perbedaan tanggal antara pilot dan database
            ];

            foreach ($pilots as $pilot) {
                // Category 1: Data yang belum ada reff_id
                if (empty($pilot->id_reff)) {
                    $results['without_reff_id'][] = [
                        'pilot_id' => $pilot->id,
                        'nama' => $pilot->nama,
                        'alamat' => $pilot->alamat,
                        'status' => 'Perlu generate reff_id',
                        'action_needed' => 'Generate reff_id baru',
                    ];

                    continue;
                }

                // Check if exists in database
                $existsInDb = CalonPelanggan::where('reff_id_pelanggan', $pilot->id_reff)->exists();

                // Category 2: Reff ID ada di pilot tapi belum ada di database
                if (! $existsInDb) {
                    $results['new_customers'][] = [
                        'pilot_id' => $pilot->id,
                        'reff_id' => $pilot->id_reff,
                        'nama' => $pilot->nama,
                        'alamat' => $pilot->alamat,
                        'tanggal_sk' => $pilot->tanggal_terpasang_sk,
                        'tanggal_sr' => $pilot->tanggal_terpasang_sr,
                        'tanggal_gas_in' => $pilot->tanggal_terpasang_gas_in,
                        'status' => 'Pelanggan baru, belum ada di database',
                        'action_needed' => 'Insert ke calon_pelanggan',
                    ];

                    // SKIP incomplete installation check untuk pelanggan baru
                    // Category 3 hanya untuk reff_id yang ADA di database
                } else {
                    // Category 3 & 4: Exists in database - check for incomplete installation & date differences
                    // Syarat: Reff_id ADA di database DAN minimal ada 1 tanggal di pilot
                    $hasPilotDate = ! empty($pilot->tanggal_terpasang_sk) ||
                                    ! empty($pilot->tanggal_terpasang_sr) ||
                                    ! empty($pilot->tanggal_terpasang_gas_in);

                    // Skip jika tidak ada tanggal sama sekali di pilot
                    if (! $hasPilotDate) {
                        continue;
                    }

                    $pelanggan = CalonPelanggan::where('reff_id_pelanggan', $pilot->id_reff)->first();
                    $skData = SkData::where('reff_id_pelanggan', $pilot->id_reff)->first();
                    $srData = SrData::where('reff_id_pelanggan', $pilot->id_reff)->first();
                    $gasInData = GasInData::where('reff_id_pelanggan', $pilot->id_reff)->first();

                    // Build incomplete data with status for each field
                    $incompleteData = [
                        'reff_id' => $pilot->id_reff,
                        'nama' => $pilot->nama,
                        'tanggal_sk' => $pilot->tanggal_terpasang_sk,
                        'tanggal_sr' => $pilot->tanggal_terpasang_sr,
                        'tanggal_gas_in' => $pilot->tanggal_terpasang_gas_in,
                        'sk_status' => null,      // 'complete', 'missing_db', 'different'
                        'sr_status' => null,
                        'gas_in_status' => null,
                        'db_tanggal_sk' => null,
                        'db_tanggal_sr' => null,
                        'db_tanggal_gas_in' => null,
                    ];

                    $hasIssue = false;

                    // Check SK
                    if (! empty($pilot->tanggal_terpasang_sk)) {
                        if (! $skData || empty($skData->tanggal_instalasi)) {
                            // Ada di pilot tapi belum ada di database
                            $incompleteData['sk_status'] = 'missing_db';
                            $hasIssue = true;
                        } elseif ($skData->tanggal_instalasi != $pilot->tanggal_terpasang_sk) {
                            // Ada di kedua tempat tapi berbeda
                            $incompleteData['sk_status'] = 'different';
                            $incompleteData['db_tanggal_sk'] = $skData->tanggal_instalasi;
                            $hasIssue = true;
                        } else {
                            // Sama persis
                            $incompleteData['sk_status'] = 'complete';
                            $incompleteData['db_tanggal_sk'] = $skData->tanggal_instalasi;
                        }
                    }

                    // Check SR
                    if (! empty($pilot->tanggal_terpasang_sr)) {
                        if (! $srData || empty($srData->tanggal_pemasangan)) {
                            // Ada di pilot tapi belum ada di database
                            $incompleteData['sr_status'] = 'missing_db';
                            $hasIssue = true;
                        } elseif ($srData->tanggal_pemasangan != $pilot->tanggal_terpasang_sr) {
                            // Ada di kedua tempat tapi berbeda
                            $incompleteData['sr_status'] = 'different';
                            $incompleteData['db_tanggal_sr'] = $srData->tanggal_pemasangan;
                            $hasIssue = true;
                        } else {
                            // Sama persis
                            $incompleteData['sr_status'] = 'complete';
                            $incompleteData['db_tanggal_sr'] = $srData->tanggal_pemasangan;
                        }
                    }

                    // Check Gas In
                    if (! empty($pilot->tanggal_terpasang_gas_in)) {
                        if (! $gasInData || empty($gasInData->tanggal_gas_in)) {
                            // Ada di pilot tapi belum ada di database
                            $incompleteData['gas_in_status'] = 'missing_db';
                            $hasIssue = true;
                        } elseif ($gasInData->tanggal_gas_in != $pilot->tanggal_terpasang_gas_in) {
                            // Ada di kedua tempat tapi berbeda
                            $incompleteData['gas_in_status'] = 'different';
                            $incompleteData['db_tanggal_gas_in'] = $gasInData->tanggal_gas_in;
                            $hasIssue = true;
                        } else {
                            // Sama persis
                            $incompleteData['gas_in_status'] = 'complete';
                            $incompleteData['db_tanggal_gas_in'] = $gasInData->tanggal_gas_in;
                        }
                    }

                    // Tambahkan ke incomplete jika ada yang belum lengkap atau berbeda
                    if ($hasIssue || empty($pilot->tanggal_terpasang_sk) || empty($pilot->tanggal_terpasang_sr) || empty($pilot->tanggal_terpasang_gas_in)) {
                        $results['incomplete_installation'][] = $incompleteData;

                        // Count date differences for summary
                        if ($incompleteData['sk_status'] === 'different' ||
                            $incompleteData['sr_status'] === 'different' ||
                            $incompleteData['gas_in_status'] === 'different') {
                            $results['date_differences'][] = $incompleteData;
                        }
                    }
                }
            }

            // Sort incomplete by earliest date across all three fields
            usort($results['incomplete_installation'], function ($a, $b) {
                // Get earliest date from each record
                $aDates = array_filter([$a['tanggal_sk'], $a['tanggal_sr'], $a['tanggal_gas_in']]);
                $bDates = array_filter([$b['tanggal_sk'], $b['tanggal_sr'], $b['tanggal_gas_in']]);

                $aEarliest = ! empty($aDates) ? min($aDates) : null;
                $bEarliest = ! empty($bDates) ? min($bDates) : null;

                if (empty($aEarliest) && empty($bEarliest)) {
                    return 0;
                }
                if (empty($aEarliest)) {
                    return 1;
                }
                if (empty($bEarliest)) {
                    return -1;
                }

                return strcmp($aEarliest, $bEarliest);
            });

            // Save comparison results
            PilotComparison::where('batch_id', $batch)->delete(); // Clear old comparisons

            $comparisonData = [
                'batch_id' => $batch,
                'comparison_results' => json_encode($results),
                'total_records' => $pilots->count(),
                'without_reff_id' => count($results['without_reff_id']),
                'new_customers' => count($results['new_customers']),
                'incomplete_installation' => count($results['incomplete_installation']),
                'ready_to_insert' => 0, // Not used anymore
                'compared_at' => now(),
            ];

            PilotComparison::create($comparisonData);

            // Get evidence incomplete data untuk reff_id yang ADA di database
            $evidenceIncompleteData = $this->getEvidenceIncompleteData($batch);
            $results['evidence_incomplete'] = $evidenceIncompleteData['records'];
            $results['evidence_incomplete_count'] = $evidenceIncompleteData['total_missing_evidence'];

            DB::commit();

            return redirect()
                ->route('pilot-comparison.show', $batch)
                ->with('success', 'Comparison berhasil! Ditemukan '.count($results['new_customers']).' pelanggan baru, '.count($results['date_differences']).' perbedaan tanggal.')
                ->with('comparison_results', $results);

        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()
                ->with('error', 'Terjadi kesalahan saat comparison: '.$e->getMessage());
        }
    }

    /**
     * Get evidence incomplete data for reff_id yang sudah ada SK/SR/Gas In di database
     * Tapi evidence-nya belum lengkap (similar to SK/SR/Gas In index status foto column)
     */
    private function getEvidenceIncompleteData(string $batch): array
    {
        $pilots = Pilot::where('batch_id', $batch)->whereNotNull('id_reff')->get();
        $evidenceIncomplete = [];

        foreach ($pilots as $pilot) {
            $reffId = $pilot->id_reff;
            if (empty($reffId)) {
                continue;
            }

            // Check if exists in database
            $pelanggan = CalonPelanggan::where('reff_id_pelanggan', $reffId)->first();
            if (! $pelanggan) {
                continue;
            } // Skip pelanggan baru

            // Get SK/SR/Gas In data
            $skData = SkData::where('reff_id_pelanggan', $reffId)->first();
            $srData = SrData::where('reff_id_pelanggan', $reffId)->first();
            $gasInData = GasInData::where('reff_id_pelanggan', $reffId)->first();

            $hasAnyModule = $skData || $srData || $gasInData;
            if (! $hasAnyModule) {
                continue;
            } // Skip jika tidak ada modul sama sekali

            // Prepare record data
            $record = [
                'reff_id' => $reffId,
                'nama' => $pelanggan->nama_pelanggan,
                'alamat' => $pelanggan->alamat,
                'has_sk' => (bool) $skData,
                'has_sr' => (bool) $srData,
                'has_gas_in' => (bool) $gasInData,
                'sk_missing_evidence' => [],
                'sr_missing_evidence' => [],
                'gas_in_missing_evidence' => [],
            ];

            // Get uploaded photos from photo_approvals (any status, yang penting sudah terupload)
            $uploadedPhotos = PhotoApproval::where('reff_id_pelanggan', $reffId)
                ->get()
                ->groupBy('module_name')
                ->map(fn ($items) => $items->pluck('photo_field_name')->toArray())
                ->toArray();

            // Define required evidence fields for each module (using slot names from config/aergas_photos.php)
            $skRequiredFields = [
                'berita_acara' => 'BA Pasang',
                'pneumatic_start' => 'Pneum Start',
                'pneumatic_finish' => 'Pneum Finish',
                'valve' => 'Valve SK',
                'isometrik_scan' => 'Isometrik',
            ];

            $srRequiredFields = [
                'pneumatic_start' => 'Pneum Start',
                'pneumatic_finish' => 'Pneum Finish',
                'jenis_tapping' => 'Jns Tapping',
                'mgrt' => 'MGRT',
                'pondasi' => 'Pondasi',
                'isometrik_scan' => 'Isometrik',
            ];

            $gasInRequiredFields = [
                'ba_gas_in' => 'BA Gas In',
                'foto_bubble_test' => 'Bubble Test',
                'foto_regulator' => 'Regulator',
                'foto_kompor_menyala' => 'Kompor',
            ];

            // Check SK Evidence - compare with uploaded photos
            if ($skData) {
                $skUploaded = $uploadedPhotos['sk'] ?? [];
                foreach ($skRequiredFields as $fieldName => $label) {
                    if (! in_array($fieldName, $skUploaded)) {
                        $record['sk_missing_evidence'][] = $label;
                    }
                }
            }

            // Check SR Evidence - compare with uploaded photos
            if ($srData) {
                $srUploaded = $uploadedPhotos['sr'] ?? [];
                foreach ($srRequiredFields as $fieldName => $label) {
                    if (! in_array($fieldName, $srUploaded)) {
                        $record['sr_missing_evidence'][] = $label;
                    }
                }
            }

            // Check Gas In Evidence - compare with uploaded photos
            if ($gasInData) {
                $gasInUploaded = $uploadedPhotos['gas_in'] ?? [];
                foreach ($gasInRequiredFields as $fieldName => $label) {
                    if (! in_array($fieldName, $gasInUploaded)) {
                        $record['gas_in_missing_evidence'][] = $label;
                    }
                }
            }

            // Only add if there's at least one missing evidence
            $hasIncomplete = ! empty($record['sk_missing_evidence']) ||
                           ! empty($record['sr_missing_evidence']) ||
                           ! empty($record['gas_in_missing_evidence']);

            if ($hasIncomplete) {
                $evidenceIncomplete[] = $record;
            }
        }

        // Calculate total missing evidence count
        $totalMissingEvidence = 0;
        foreach ($evidenceIncomplete as $record) {
            $totalMissingEvidence += count($record['sk_missing_evidence']);
            $totalMissingEvidence += count($record['sr_missing_evidence']);
            $totalMissingEvidence += count($record['gas_in_missing_evidence']);
        }

        return [
            'records' => $evidenceIncomplete,
            'total_missing_evidence' => $totalMissingEvidence,
        ];
    }

    /**
     * Delete a pilot upload batch
     */
    public function destroy(string $batch)
    {
        try {
            DB::beginTransaction();

            // Delete all pilots with this batch_id
            $deletedPilotsCount = Pilot::where('batch_id', $batch)->delete();

            // Delete all pilot comparisons with this batch_id (if any exist)
            $deletedComparisonsCount = PilotComparison::where('batch_id', $batch)->delete();

            DB::commit();

            $message = "Batch PILOT berhasil dihapus! ({$deletedPilotsCount} data PILOT";
            if ($deletedComparisonsCount > 0) {
                $message .= ", {$deletedComparisonsCount} data comparison";
            }
            $message .= ')';

            return redirect()
                ->route('pilot-comparison.index')
                ->with('success', $message);
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()
                ->with('error', 'Terjadi kesalahan: '.$e->getMessage());
        }
    }

    /**
     * Export comparison results to Excel
     */
    public function export(string $batch)
    {
        $comparisons = PilotComparison::where('batch_id', $batch)->get();

        return Excel::download(
            new PilotComparisonExport($comparisons),
            'pilot-comparison-'.$batch.'.xlsx'
        );
    }

    /**
     * Parse PILOT file (Excel or CSV)
     * Expected columns: reff_id_pelanggan, nama_pelanggan, alamat, tanggal_sk, tanggal_sr, tanggal_gas_in, status_sk, status_sr, status_gas_in
     */
    private function parsePilotFile($file): array
    {
        $spreadsheet = IOFactory::load($file->getPathname());
        $worksheet = $spreadsheet->getActiveSheet();
        $rows = $worksheet->toArray();

        // Assume first row is header
        $headers = array_map('strtolower', array_map('trim', $rows[0]));
        $data = [];

        for ($i = 1; $i < count($rows); $i++) {
            $row = $rows[$i];

            // Skip empty rows
            if (empty($row[0])) {
                continue;
            }

            $record = array_combine($headers, $row);
            $data[] = [
                'reff_id_pelanggan' => $this->cleanReffId($record['reff_id_pelanggan'] ?? $record['reff_id'] ?? ''),
                'nama_pelanggan' => $record['nama_pelanggan'] ?? $record['nama'] ?? null,
                'alamat' => $record['alamat'] ?? null,
                'tanggal_sk' => $this->parseDate($record['tanggal_sk'] ?? null),
                'tanggal_sr' => $this->parseDate($record['tanggal_sr'] ?? null),
                'tanggal_gas_in' => $this->parseDate($record['tanggal_gas_in'] ?? $record['tanggal_gasin'] ?? null),
                'status_sk' => $record['status_sk'] ?? null,
                'status_sr' => $record['status_sr'] ?? null,
                'status_gas_in' => $record['status_gas_in'] ?? $record['status_gasin'] ?? null,
                'raw_data' => $record, // Keep original data
            ];
        }

        return $data;
    }

    /**
     * Clean and normalize reff_id_pelanggan
     */
    private function cleanReffId($reffId): string
    {
        // Remove any whitespace
        $reffId = trim($reffId);

        // If it starts with "00" and is 8 digits, remove the "00" prefix
        if (preg_match('/^00(\d{6})$/', $reffId, $matches)) {
            return $matches[1];
        }

        return $reffId;
    }

    /**
     * Parse date from various formats
     */
    private function parseDate($dateValue): ?string
    {
        if (empty($dateValue)) {
            return null;
        }

        try {
            // If it's an Excel date serial number
            if (is_numeric($dateValue)) {
                $date = Date::excelToDateTimeObject($dateValue);

                return $date->format('Y-m-d');
            }

            // Normalize the date string
            $dateValue = trim((string) $dateValue);

            // Convert Indonesian month names to English
            $monthMap = [
                // Standard Indonesian months
                'januari' => 'January',
                'februari' => 'February',
                'maret' => 'March',
                'april' => 'April',
                'mei' => 'May',
                'juni' => 'June',
                'juli' => 'July',
                'agustus' => 'August',
                'september' => 'September',
                'oktober' => 'October',
                'november' => 'November',
                'desember' => 'December',

                // Common typos and variations
                'octob' => 'October',
                'nopember' => 'November',
                'des' => 'December',
                'okt' => 'October',
                'nov' => 'November',
                'sept' => 'September',
                'ags' => 'August',
                'peb' => 'February',
                'feb' => 'February',
                'mar' => 'March',
                'apr' => 'April',
                'jun' => 'June',
                'jul' => 'July',
                'aug' => 'August',
                'sep' => 'September',
                'oct' => 'October',
                'dec' => 'December',

                // Abbreviated Indonesian
                'jan' => 'January',
                'agt' => 'August',

                // Common misspellings
                'okteber' => 'October',
                'nopembar' => 'November',
                'desembar' => 'December',
                'agustu' => 'August',
            ];

            // Convert to lowercase for matching
            $dateValueLower = mb_strtolower($dateValue);

            // Replace Indonesian/typo month names with English
            foreach ($monthMap as $indonesian => $english) {
                if (stripos($dateValueLower, $indonesian) !== false) {
                    $dateValue = preg_replace('/\b'.$indonesian.'\b/i', $english, $dateValue);
                    break;
                }
            }

            // Try common date formats
            $formats = [
                'd-m-Y',
                'd/m/Y',
                'Y-m-d',
                'd M Y',
                'd F Y',
                'j F Y',
                'j M Y',
                'd-M-Y',
                'd/M/Y',
                'Y/m/d',
                'd.m.Y',
            ];

            foreach ($formats as $format) {
                $parsedDate = \DateTime::createFromFormat($format, $dateValue);
                if ($parsedDate !== false) {
                    return $parsedDate->format('Y-m-d');
                }
            }

            // Fallback: Try Carbon parse
            $date = Carbon::parse($dateValue);

            return $date->format('Y-m-d');
        } catch (\Exception $e) {
            // Log the failed date parsing for debugging
            \Log::warning('Failed to parse date: '.$dateValue.' - Error: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Parse integer value from cell
     */
    private function parseInteger($value): ?int
    {
        if (empty($value) || ! is_numeric($value)) {
            return null;
        }

        return (int) $value;
    }

    /**
     * Validate and report date parsing issues
     */
    private function validateDateParsing(array $records): array
    {
        $issues = [];
        $dateFields = [
            'tanggal_terpasang_sk' => '_original_tanggal_sk',
            'tanggal_terpasang_sr' => '_original_tanggal_sr',
            'tanggal_terpasang_gas_in' => '_original_tanggal_gas_in',
        ];

        foreach ($records as $index => $record) {
            $rowNumber = $index + 1;
            foreach ($dateFields as $parsedField => $originalField) {
                $originalValue = $record[$originalField] ?? null;
                $parsedValue = $record[$parsedField] ?? null;

                // Check if original has value but parsed is null
                if (! empty($originalValue) && is_null($parsedValue)) {
                    $issues[] = [
                        'row' => $rowNumber,
                        'id_reff' => $record['id_reff'] ?? 'Unknown',
                        'nama' => $record['nama'] ?? 'Unknown',
                        'field' => $parsedField,
                        'original_value' => $originalValue,
                        'error' => 'Failed to parse date',
                    ];
                }
            }
        }

        return $issues;
    }

    /**
     * Compare PILOT data with database records
     */
    private function compareWithDatabase(array $pilotData, string $batchId): array
    {
        $results = [];
        $userId = auth()->id();

        foreach ($pilotData as $pilot) {
            $reffId = $pilot['reff_id_pelanggan'];

            // Find in database
            $pelanggan = CalonPelanggan::where('reff_id_pelanggan', $reffId)->first();

            if (! $pelanggan) {
                // Not found in database
                $results[] = PilotComparison::create([
                    'batch_id' => $batchId,
                    'reff_id_pelanggan' => $reffId,
                    'nama_pelanggan' => $pilot['nama_pelanggan'],
                    'alamat' => $pilot['alamat'],
                    'pilot_tanggal_sk' => $pilot['tanggal_sk'],
                    'pilot_tanggal_sr' => $pilot['tanggal_sr'],
                    'pilot_tanggal_gas_in' => $pilot['tanggal_gas_in'],
                    'pilot_status_sk' => $pilot['status_sk'],
                    'pilot_status_sr' => $pilot['status_sr'],
                    'pilot_status_gas_in' => $pilot['status_gas_in'],
                    'pilot_raw_data' => $pilot['raw_data'],
                    'comparison_status' => PilotComparison::STATUS_MISSING_IN_DB,
                    'differences' => ['missing' => 'Data tidak ditemukan di database'],
                    'uploaded_by' => $userId,
                ]);

                continue;
            }

            // Get module data
            $skData = $pelanggan->skData;
            $srData = $pelanggan->srData;
            $gasInData = $pelanggan->gasInData;

            // Extract database dates and status
            $dbDates = [
                'sk' => $skData?->tanggal_instalasi?->format('Y-m-d'),
                'sr' => $srData?->tanggal_pemasangan?->format('Y-m-d'),
                'gas_in' => $gasInData?->tanggal_gas_in?->format('Y-m-d'),
            ];

            $dbStatus = [
                'sk' => $skData?->status,
                'sr' => $srData?->status,
                'gas_in' => $gasInData?->status,
            ];

            // Compare dates and status
            $differences = [];
            $hasDifferences = false;

            // Compare SK
            if ($pilot['tanggal_sk'] && $dbDates['sk'] && $pilot['tanggal_sk'] !== $dbDates['sk']) {
                $differences['tanggal_sk'] = [
                    'pilot' => $pilot['tanggal_sk'],
                    'db' => $dbDates['sk'],
                ];
                $hasDifferences = true;
            }

            // Compare SR
            if ($pilot['tanggal_sr'] && $dbDates['sr'] && $pilot['tanggal_sr'] !== $dbDates['sr']) {
                $differences['tanggal_sr'] = [
                    'pilot' => $pilot['tanggal_sr'],
                    'db' => $dbDates['sr'],
                ];
                $hasDifferences = true;
            }

            // Compare GAS IN
            if ($pilot['tanggal_gas_in'] && $dbDates['gas_in'] && $pilot['tanggal_gas_in'] !== $dbDates['gas_in']) {
                $differences['tanggal_gas_in'] = [
                    'pilot' => $pilot['tanggal_gas_in'],
                    'db' => $dbDates['gas_in'],
                ];
                $hasDifferences = true;
            }

            // Determine comparison status
            $comparisonStatus = $hasDifferences
                ? PilotComparison::STATUS_DATE_MISMATCH
                : PilotComparison::STATUS_MATCH;

            // Create comparison record
            $results[] = PilotComparison::create([
                'batch_id' => $batchId,
                'reff_id_pelanggan' => $reffId,
                'nama_pelanggan' => $pelanggan->nama_pelanggan,
                'alamat' => $pelanggan->alamat,
                'pilot_tanggal_sk' => $pilot['tanggal_sk'],
                'pilot_tanggal_sr' => $pilot['tanggal_sr'],
                'pilot_tanggal_gas_in' => $pilot['tanggal_gas_in'],
                'pilot_status_sk' => $pilot['status_sk'],
                'pilot_status_sr' => $pilot['status_sr'],
                'pilot_status_gas_in' => $pilot['status_gas_in'],
                'pilot_raw_data' => $pilot['raw_data'],
                'db_tanggal_sk' => $dbDates['sk'],
                'db_tanggal_sr' => $dbDates['sr'],
                'db_tanggal_gas_in' => $dbDates['gas_in'],
                'db_status_sk' => $dbStatus['sk'],
                'db_status_sr' => $dbStatus['sr'],
                'db_status_gas_in' => $dbStatus['gas_in'],
                'comparison_status' => $comparisonStatus,
                'differences' => $differences,
                'uploaded_by' => $userId,
            ]);
        }

        return $results;
    }
}
