<?php

namespace App\Services;

use App\Models\ProjectConversionItem;
use App\Models\SkConversionValue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Font;

class ComprehensiveExportService
{
    public function __construct(private ExcelService $excel) {}

    /**
     * Generate spreadsheet from customer collection
     *
     * @param  Collection  $customers
     */
    public function generateSpreadsheet($customers): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();

        $conversions = $this->conversionColumns($customers);
        $headers = [...$this->getExportHeaders(), ...$conversions['headings']];
        $this->setHeaders($sheet, $headers);
        $this->fillData($sheet, $customers, $conversions);
        $this->applyStyles($sheet, $headers, $customers->count());

        return $spreadsheet;
    }

    /**
     * The report as plain values (Drive spreadsheet of DriveSyncService). Without photo links
     * the "... - Foto ..." columns are left out.
     *
     * @return array{headings: list<string>, rows: list<list<string>>}
     */
    public function table($customers, bool $photoLinks = true): array
    {
        $conversions = $this->conversionColumns($customers);
        $headers = [...$this->getExportHeaders(), ...$conversions['headings']];
        $keep = array_keys(array_filter($headers, fn (string $h) => $photoLinks || ! str_contains($h, ' - Foto ')));

        return [
            'headings' => array_values(array_intersect_key($headers, array_flip($keep))),
            'rows' => $customers->map(function ($customer) use ($keep, $conversions) {
                $data = [...$this->mapCustomerData($customer, photos: false), ...$this->conversionCells($customer, $conversions)];

                return array_map(fn (int $i) => (string) ($data[$i] ?? ''), $keep);
            })->values()->all(),
        ];
    }

    // SK conversion appliances (kompor, water heater, ...) of the customers' projects, one column per
    // kode after the fixed columns, so the column indexes above stay. Empty = not filled.
    private function conversionColumns($customers): array
    {
        $projectIds = $customers->pluck('project_id')->filter()->unique()->values();
        $items = ProjectConversionItem::whereIn('project_id', $projectIds)
            ->orderBy('urutan')
            ->orderBy('id')
            ->get()
            ->unique('kode');

        $skIds = $customers->map(fn ($customer) => $customer->skData?->id)->filter()->values();
        $values = [];
        if ($items->isNotEmpty() && $skIds->isNotEmpty()) {
            foreach ($skIds->chunk(1000) as $chunk) {
                SkConversionValue::with('item:id,kode')->whereIn('sk_data_id', $chunk)->get()
                    ->each(function (SkConversionValue $value) use (&$values) {
                        if ($value->item) {
                            $values[$value->sk_data_id][$value->item->kode] = $value->jumlah;
                        }
                    });
            }
        }

        return [
            'kodes' => $items->pluck('kode')->values()->all(),
            'headings' => $items->map(fn (ProjectConversionItem $item) => "SK Konversi - {$item->nama} ({$item->satuan})")->values()->all(),
            'values' => $values,
        ];
    }

    private function conversionCells($customer, array $conversions): array
    {
        $counts = $conversions['values'][$customer->skData?->id] ?? [];

        return array_map(fn (string $kode) => $counts[$kode] ?? '', $conversions['kodes']);
    }

    private function setHeaders($sheet, array $headers): void
    {
        $col = 'A';
        foreach ($headers as $header) {
            $sheet->setCellValue($col.'1', $header);
            $col++;
        }

        $this->excel->styleHeader($sheet, count($headers));
    }

    private function fillData($sheet, $customers, array $conversions): void
    {
        // Photo link column indexes (0-based)
        // SK Photos: columns 23-27 (after 8 customer + 15 SK data)
        // SR Photos: columns 52-57 (after 8 customer + 15 SK + 5 SK photos + 24 SR data)
        // GasIn Photos: columns 61-64 (after all above + 3 GasIn data)
        $photoColumns = [
            23,
            24,
            25,
            26,
            27,  // SK photos
            52,
            53,
            54,
            55,
            56,
            57,  // SR photos
            61,
            62,
            63,
            64,  // GasIn photos
        ];

        $row = 2;
        foreach ($customers as $customer) {
            $data = [...$this->mapCustomerData($customer), ...$this->conversionCells($customer, $conversions)];
            $col = 'A';

            foreach ($data as $index => $value) {
                $cellRef = $col.$row;

                // Check if this is a photo column with valid URL
                if (in_array($index, $photoColumns) && $value && $value !== '-' && str_starts_with($value, 'http')) {
                    // Set hyperlink
                    $sheet->setCellValue($cellRef, 'Lihat Foto');
                    $sheet->getCell($cellRef)->getHyperlink()->setUrl($value);

                    // Style hyperlink (blue, underlined)
                    $sheet->getStyle($cellRef)->applyFromArray([
                        'font' => [
                            'color' => ['rgb' => '0563C1'],
                            'underline' => Font::UNDERLINE_SINGLE,
                        ],
                    ]);
                } else {
                    $sheet->setCellValue($cellRef, $value ?? '');
                }

                $col++;
            }
            $row++;
        }

        Log::info('Excel data filled', ['total_rows' => $row - 2]);
    }

    private function applyStyles($sheet, array $headers, int $dataCount): void
    {
        if ($dataCount === 0) {
            return;
        }

        $lastCol = Coordinate::stringFromColumnIndex(count($headers));
        $lastDataRow = $dataCount + 1;

        // Borders
        $sheet->getStyle('A1:'.$lastCol.$lastDataRow)->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => 'DDDDDD'],
                ],
            ],
        ]);

        // Zebra striping
        for ($i = 2; $i <= $lastDataRow; $i++) {
            if ($i % 2 == 0) {
                $sheet->getStyle('A'.$i.':'.$lastCol.$i)->applyFromArray([
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'F9FAFB'],
                    ],
                ]);
            }
        }

        // Auto-size columns
        for ($i = 1; $i <= count($headers); $i++) {
            $columnID = Coordinate::stringFromColumnIndex($i);
            $sheet->getColumnDimension($columnID)->setAutoSize(true);
        }

        // Freeze panes
        $sheet->freezePane('B2');
        $sheet->setSelectedCells('A1');
    }

    private function getExportHeaders(): array
    {
        return [
            // Customer Info (8 columns)
            'Reff ID',
            'Nama Pelanggan',
            'Alamat',
            'No Telepon',
            'Kecamatan',
            'Kelurahan',
            'Padukuhan',
            'Jenis Pelanggan',
            'Tgl Registrasi',

            // SK Data (15 columns + 5 photo links)
            'SK - Tgl Instalasi',
            'SK - Pipa GL Medium (m)',
            'SK - Elbow 1/2"',
            'SK - SockDraft 1/2"',
            'SK - Ball Valve 1/2"',
            'SK - Nipel Selang 1/2"',
            'SK - Elbow Reduce 3/4"x1/2"',
            'SK - Long Elbow 3/4"',
            'SK - Klem Pipa 1/2"',
            'SK - Double Nipple 1/2"',
            'SK - Seal Tape',
            'SK - Tee 1/2"',
            'SK - Total Fitting (pcs)',
            'SK - Status',
            'SK - Tgl CGP Approval',
            'SK - Foto Pneumatic Start',
            'SK - Foto Pneumatic Finish',
            'SK - Foto Valve',
            'SK - Foto Isometrik Scan',
            'SK - Foto Berita Acara',

            // SR Data (24 columns + 6 photo links)
            'SR - Tgl Pemasangan',
            'SR - Tapping Saddle',
            'SR - Coupler 20mm',
            'SR - Pipa PE 20mm (m)',
            'SR - Elbow 90x20',
            'SR - Transition Fitting',
            'SR - Pondasi Tiang (m)',
            'SR - Pipa Galvanize 3/4" (m)',
            'SR - Klem Pipa',
            'SR - Ball Valve 3/4"',
            'SR - Double Nipple 3/4"',
            'SR - Long Elbow 3/4"',
            'SR - Regulator Service',
            'SR - Coupling MGRT',
            'SR - MGRT',
            'SR - Casing 1" (m)',
            'SR - Sealtape',
            'SR - Jenis Tapping',
            'SR - No Seri MGRT',
            'SR - Merk MGRT',
            'SR - Total Items (pcs)',
            'SR - Total Lengths (m)',
            'SR - Status',
            'SR - Tgl CGP Approval',
            'SR - Foto Pneumatic Start',
            'SR - Foto Pneumatic Finish',
            'SR - Foto Jenis Tapping',
            'SR - Foto MGRT',
            'SR - Foto Pondasi',
            'SR - Foto Isometrik Scan',

            // GasIn Data (3 columns + 4 photo links)
            'GasIn - Tgl Gas In',
            'GasIn - Status',
            'GasIn - Tgl CGP Approval',
            'GasIn - Foto BA Gas In',
            'GasIn - Foto Bubble Test',
            'GasIn - Foto Regulator',
            'GasIn - Foto Kompor Menyala',
        ];
    }

    private function mapCustomerData($customer, bool $photos = true): array
    {
        // Without photos (table()) the photo columns are dropped: do not load the photos.
        $photo = $photos ? fn ($module, string $field) => $this->getPhotoUrl($module, $field) : fn () => '';
        $sk = $customer->skData;
        $sr = $customer->srData;
        $gasIn = $customer->gasInData;

        $jenisMap = [
            'pengembangan' => 'Pengembangan',
            'penetrasi' => 'Penetrasi',
            'on_the_spot_penetrasi' => 'On The Spot Penetrasi',
            'on_the_spot_pengembangan' => 'On The Spot Pengembangan',
        ];

        return [
            // Customer Info
            // Prepend 00 to match original format
            '00'.$customer->reff_id_pelanggan,
            $customer->nama_pelanggan,
            $customer->alamat,
            $customer->no_telepon,
            $customer->kelurahan,
            $customer->kecamatan,
            $customer->padukuhan,
            $jenisMap[$customer->jenis_pelanggan] ?? $customer->jenis_pelanggan,
            $customer->tanggal_registrasi?->format('Y-m-d'),

            // SK Data
            $sk?->tanggal_instalasi?->format('Y-m-d'),
            $sk?->panjang_pipa_gl_medium_m ?? 0,
            $sk?->qty_elbow_1_2_galvanis ?? 0,
            $sk?->qty_sockdraft_galvanis_1_2 ?? 0,
            $sk?->qty_ball_valve_1_2 ?? 0,
            $sk?->qty_nipel_selang_1_2 ?? 0,
            $sk?->qty_elbow_reduce_3_4_1_2 ?? 0,
            $sk?->qty_long_elbow_3_4_male_female ?? 0,
            $sk?->qty_klem_pipa_1_2 ?? 0,
            $sk?->qty_double_nipple_1_2 ?? 0,
            $sk?->qty_seal_tape ?? 0,
            $sk?->qty_tee_1_2 ?? 0,
            $sk?->getTotalFittingQty() ?? 0,
            $sk?->module_status ?? '-',
            $sk?->cgp_approved_at?->format('Y-m-d H:i'),

            // SK Photos
            $photo($sk, 'pneumatic_start'),
            $photo($sk, 'pneumatic_finish'),
            $photo($sk, 'valve'),
            $photo($sk, 'isometrik_scan'),
            $photo($sk, 'berita_acara'),

            // SR Data
            $sr?->tanggal_pemasangan?->format('Y-m-d'),
            $sr?->qty_tapping_saddle ?? 0,
            $sr?->qty_coupler_20mm ?? 0,
            $sr?->panjang_pipa_pe_20mm_m ?? 0,
            $sr?->qty_elbow_90x20 ?? 0,
            $sr?->qty_transition_fitting ?? 0,
            $sr?->panjang_pondasi_tiang_sr_m ?? 0,
            $sr?->panjang_pipa_galvanize_3_4_m ?? 0,
            $sr?->qty_klem_pipa ?? 0,
            $sr?->qty_ball_valve_3_4 ?? 0,
            $sr?->qty_double_nipple_3_4 ?? 0,
            $sr?->qty_long_elbow_3_4 ?? 0,
            $sr?->qty_regulator_service ?? 0,
            $sr?->qty_coupling_mgrt ?? 0,
            $sr?->qty_meter_gas_rumah_tangga ?? 0,
            $sr?->panjang_casing_1_inch_m ?? 0,
            $sr?->qty_sealtape ?? 0,
            $sr?->jenis_tapping ?? '-',
            $sr?->no_seri_mgrt ?? '-',
            $sr?->merk_brand_mgrt ?? '-',
            $sr?->getTotalItemQty() ?? 0,
            $sr?->getTotalLengthsQty() ?? 0,
            $sr?->module_status ?? '-',
            $sr?->cgp_approved_at?->format('Y-m-d H:i'),

            // SR Photos
            $photo($sr, 'pneumatic_start'),
            $photo($sr, 'pneumatic_finish'),
            $photo($sr, 'jenis_tapping'),
            $photo($sr, 'mgrt'),
            $photo($sr, 'pondasi'),
            $photo($sr, 'isometrik_scan'),

            // GasIn Data
            $gasIn?->tanggal_gas_in?->format('Y-m-d'),
            $gasIn?->module_status ?? '-',
            $gasIn?->cgp_approved_at?->format('Y-m-d H:i'),

            // GasIn Photos
            $photo($gasIn, 'ba_gas_in'),
            $photo($gasIn, 'foto_bubble_test'),
            $photo($gasIn, 'foto_regulator'),
            $photo($gasIn, 'foto_kompor_menyala'),
        ];
    }

    private function getPhotoUrl($moduleData, string $photoFieldName): string
    {
        if (! $moduleData || ! $moduleData->photoApprovals) {
            return '-';
        }

        $photo = $moduleData->photoApprovals->firstWhere('photo_field_name', $photoFieldName);

        if (! $photo || empty($photo->photo_url)) {
            return '-';
        }

        return str_starts_with($photo->photo_url, 'http')
            ? $photo->photo_url
            : asset('storage/'.ltrim($photo->photo_url, '/'));
    }
}
