<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>As Built Isometric {{ strtoupper($module) }} - {{ $customer->reff_id_pelanggan }}</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 5mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: "DejaVu Sans", Arial, sans-serif;
            font-size: 6.2pt;
            color: #111827;
            margin: 0;
            padding: 0;
        }

        /* Exact A4 Landscape Frame (286mm x 196mm) using absolute positioning (100% reliable in DomPDF) */
        .sheet {
            position: relative;
            width: 286mm;
            height: 196mm;
            border: 1.1pt solid #111827;
            background: #ffffff;
            overflow: hidden;
        }

        /* 4 Corner Boxes */
        .corner {
            position: absolute;
            width: 5mm;
            height: 4.5mm;
            background: #ffffff;
            z-index: 4;
        }
        .corner-tl { top: 0; left: 0; border-right: 0.7pt solid #111827; border-bottom: 0.7pt solid #111827; }
        .corner-tr { top: 0; right: 0; border-left: 0.7pt solid #111827; border-bottom: 0.7pt solid #111827; }
        .corner-bl { bottom: 0; left: 0; border-right: 0.7pt solid #111827; border-top: 0.7pt solid #111827; }
        .corner-br { bottom: 0; right: 0; border-left: 0.7pt solid #111827; border-top: 0.7pt solid #111827; }

        /* Top & Bottom Zone Strips (1..11) */
        .zone-top {
            position: absolute;
            top: 0;
            left: 5mm;
            width: 276mm;
            height: 4.5mm;
            border-bottom: 0.8pt solid #111827;
            z-index: 3;
            background: #ffffff;
        }
        .zone-bottom {
            position: absolute;
            bottom: 0;
            left: 5mm;
            width: 276mm;
            height: 4.5mm;
            border-top: 0.8pt solid #111827;
            z-index: 3;
            background: #ffffff;
        }
        .zone-h-tbl {
            width: 276mm;
            height: 4.5mm;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .zone-h-tbl td {
            border-right: 0.5pt solid #111827;
            text-align: center;
            vertical-align: middle;
            font-size: 5.6pt;
            color: #111827;
            padding: 0;
            height: 4.5mm;
        }
        .zone-h-tbl td:last-child {
            border-right: none;
        }

        /* Left & Right Zone Strips (A..K) */
        .zone-left {
            position: absolute;
            top: 4.5mm;
            left: 0;
            width: 5mm;
            height: 187mm;
            border-right: 0.8pt solid #111827;
            z-index: 3;
            background: #ffffff;
        }
        .zone-right {
            position: absolute;
            top: 4.5mm;
            right: 0;
            width: 5mm;
            height: 187mm;
            border-left: 0.8pt solid #111827;
            z-index: 3;
            background: #ffffff;
        }
        .zone-v-item {
            width: 5mm;
            height: 10.4mm;
            padding-top: 6.5mm;
            line-height: 1;
            text-align: center;
            font-size: 5.6pt;
            color: #111827;
            border-bottom: 0.5pt solid #111827;
        }
        .zone-v-item:last-child {
            border-bottom: none;
        }

        /* Left Isometric Drawing Canvas (Zones 1..8 = 192mm wide) */
        .drawing-col {
            position: absolute;
            top: 4.5mm;
            left: 5mm;
            width: 192mm;
            height: 187mm;
            border-right: 0.9pt solid #111827;
            overflow: hidden;
            background: #ffffff;
            z-index: 1;
        }
        .grid-bg {
            position: absolute;
            top: 0;
            left: 0;
            width: 192mm;
            height: 187mm;
            z-index: 0;
        }
        .north-badge {
            position: absolute;
            top: 4mm;
            left: 5mm;
            z-index: 2;
        }
        .drawing-wrap {
            position: absolute;
            top: 8mm;
            left: 4mm;
            width: 184mm;
            height: 171mm;
            z-index: 1;
            text-align: center;
        }
        .drawing-wrap img {
            max-width: 182mm;
            max-height: 169mm;
            width: auto;
            height: auto;
        }
        .empty-note {
            margin-top: 66mm;
            padding: 6mm 8mm;
            border: 0.9pt dashed #475569;
            background: rgba(255, 255, 255, 0.92);
            color: #334155;
            font-size: 7.5pt;
            display: inline-block;
        }

        /* Right Official Company Info & Material Panel (Zones 9..11 = 84mm wide) */
        .panel-col {
            position: absolute;
            top: 4.5mm;
            left: 197mm;
            width: 84mm;
            height: 187mm;
            background: #ffffff;
            overflow: hidden;
            z-index: 2;
        }
        table.panel-tbl {
            width: 84mm;
            border-collapse: collapse;
            table-layout: fixed;
            background: #ffffff;
        }
        table.panel-tbl td,
        table.panel-tbl th {
            border: 0.6pt solid #111827;
            padding: 1.3px 2.8px;
            vertical-align: middle;
            line-height: 1.15;
            word-wrap: break-word;
            overflow: hidden;
        }
        .panel-title {
            text-align: center;
            font-weight: bold;
            font-size: 6.8pt;
            padding: 2.5px 3px !important;
            letter-spacing: 0.2px;
        }
        .section-title {
            text-align: center;
            font-weight: bold;
            font-size: 6.1pt;
            padding: 2px 3px !important;
            letter-spacing: 0.15px;
        }
        .lbl {
            font-size: 5.7pt;
            font-weight: bold;
            color: #111827;
        }
        .val {
            font-size: 6.1pt;
            font-weight: bold;
            color: #0f172a;
        }
        .val-sm {
            font-size: 5.6pt;
            color: #0f172a;
        }
        .mat-head {
            text-align: center;
            font-weight: bold;
            font-size: 5.7pt;
            padding: 1.8px 2px !important;
        }
        .mat-row td {
            font-size: {{ $module === 'sr' ? '5.1pt' : '5.8pt' }};
            padding: {{ $module === 'sr' ? '1.1px 2.5px' : '2.1px 3px' }} !important;
        }
        .sig-box {
            height: {{ $module === 'sr' ? '10.5mm' : '15mm' }};
            text-align: center;
            vertical-align: middle !important;
            padding: 1.5px !important;
        }
        .sig-box img {
            max-height: {{ $module === 'sr' ? '9.5mm' : '13.5mm' }};
            max-width: 20mm;
            width: auto;
            height: auto;
        }
        .sig-small {
            font-size: 5.2pt;
            text-align: center;
            padding: {{ $module === 'sr' ? '1.3px 1.5px' : '1.8px 1.5px' }} !important;
        }
        .disclaimer {
            font-size: 4.8pt;
            line-height: 1.28;
            padding: {{ $module === 'sr' ? '2px 3px' : '3px 3.5px' }} !important;
            color: #1e293b;
            text-align: left;
        }
        .logo-row td {
            padding: 2px 3px !important;
            height: {{ $module === 'sr' ? '6.8mm' : '8.8mm' }};
        }
        .logo-img {
            max-height: {{ $module === 'sr' ? '5.6mm' : '7.2mm' }};
            max-width: 23mm;
            width: auto;
            height: auto;
            display: block;
            margin: 0 auto;
        }
        .company-name {
            font-size: 5.9pt;
            font-weight: normal;
            text-align: center;
            color: #111827;
        }
        .proj-cell {
            padding: {{ $module === 'sr' ? '2px 3.5px' : '3px 4px' }} !important;
            vertical-align: top !important;
            height: {{ $module === 'sr' ? '9.5mm' : '11.5mm' }};
        }
        .title-cell {
            padding: {{ $module === 'sr' ? '2px 3.5px' : '3px 4px' }} !important;
            vertical-align: top !important;
            height: {{ $module === 'sr' ? '8.5mm' : '10.5mm' }};
        }
        .panel-footer-wrap {
            width: 84mm;
            margin-top: -0.6pt;
            background: #ffffff;
        }
        .proj-lbl {
            font-size: 5.5pt;
            color: #111827;
            display: block;
            margin-bottom: 1px;
        }
        .proj-val {
            font-size: 6.3pt;
            font-weight: bold;
            color: #111827;
            line-height: 1.2;
        }
        .title-val {
            font-size: 5.9pt;
            font-weight: normal;
            color: #111827;
            line-height: 1.2;
        }
        .tc { text-align: center; }
        .tl { text-align: left; }
    </style>
</head>
<body>
@php
    $isSk = $module === 'sk';
    $panelHeader = $isSk ? 'ISOMETRIK SAMBUNGAN KOMPOR' : 'ISOMETRIK SAMBUNGAN RUMAH';
    $matHeader = $isSk ? 'DAFTAR MATERIAL SAMBUNGAN KOMPOR' : 'DAFTAR MATERIAL SAMBUNGAN RUMAH';
    $titleDesc = $isSk
        ? 'As Built Isometric Drawing Sambungan Kompor (SK)'
        : 'As Built Isometric Drawing Sambungan Rumah (SR)';
    $modShort = $isSk ? 'SK' : 'SR';

    $dateFormatted = $moduleData?->tanggal_instalasi
        ? $moduleData->tanggal_instalasi->format('d.m.Y')
        : ($moduleData?->tanggal_pemasangan
            ? $moduleData->tanggal_pemasangan->format('d.m.Y')
            : now()->format('d.m.Y'));

    $officerDateFormatted = !empty($officerSignedAt)
        ? \Carbon\Carbon::parse($officerSignedAt)->format('d.m.Y')
        : (!empty($officerSignature) ? $dateFormatted : '');

    $customerDateFormatted = !empty($customerSignedAt)
        ? \Carbon\Carbon::parse($customerSignedAt)->format('d.m.Y')
        : (!empty($customerSignature) ? $dateFormatted : '');

    $cgpDateFormatted = $moduleData?->cgp_approved_at
        ? \Carbon\Carbon::parse($moduleData->cgp_approved_at)->format('d.m.Y')
        : '';

    $rev = $drawing?->revision ?? '0';
    $northAngle = (int) ($drawing?->north_angle ?? 0);
    $lineNo = trim((string) ($lineNumber ?? ($drawing?->drawing_json['line_number'] ?? '')));
    if ($lineNo === '-') $lineNo = '';
    $dwgNo = trim((string) ($drawingNumber ?? ''));
    if ($dwgNo === '-') $dwgNo = '';
    $projectName = trim((string) ($project?->nama_proyek ?? '')) ?: 'Pembangunan Jaringan Gas Rumah Tangga';
    $projectSpk = trim((string) ($project?->nomor_spk ?? ''));
    $noMeter = trim((string) ($customer->srData?->no_seri_mgrt ?? ''));

    // Build lookup of quantities from moduleData first, then drawing->bom_json
    $drawingQtyMap = [];
    if (is_array($drawing?->bom_json)) {
        foreach ($drawing->bom_json as $item) {
            if (is_array($item) && !empty($item['field'])) {
                $drawingQtyMap[$item['field']] = (float) ($item['qty'] ?? 0);
            }
        }
    }

    $getQty = function (string $field) use ($moduleData, $drawingQtyMap): string {
        $val = null;
        if ($moduleData && isset($moduleData->{$field}) && $moduleData->{$field} !== null && $moduleData->{$field} !== '') {
            $val = (float) $moduleData->{$field};
        } elseif (array_key_exists($field, $drawingQtyMap)) {
            $val = (float) $drawingQtyMap[$field];
        }
        if ($val === null || $val <= 0) {
            return '';
        }
        return rtrim(rtrim(number_format($val, 2, '.', ''), '0'), '.');
    };

    // Exact official material rows matching company sheet
    $officialMaterials = $isSk ? [
        ['no' => 1,  'field' => 'panjang_pipa_gl_medium_m',       'label' => 'Pipa 1/2" GL Medium',            'unit' => 'M'],
        ['no' => 2,  'field' => 'qty_elbow_1_2_galvanis',         'label' => 'Elbow 1/2" Galvanis',            'unit' => 'Pcs'],
        ['no' => 3,  'field' => 'qty_sockdraft_galvanis_1_2',     'label' => 'SockDraft, Galvanis Dia 1/2"',   'unit' => 'Pcs'],
        ['no' => 4,  'field' => 'qty_ball_valve_1_2',             'label' => 'Ball Valve 1/2"',                'unit' => 'Pcs'],
        ['no' => 5,  'field' => 'qty_nipel_selang_1_2',           'label' => 'Nipel Selang 1/2"',              'unit' => 'Pcs'],
        ['no' => 6,  'field' => 'qty_elbow_reduce_3_4_1_2',       'label' => 'Elbow Reduce 3/4" x 1/2"',       'unit' => 'Pcs'],
        ['no' => 7,  'field' => 'qty_long_elbow_3_4_male_female', 'label' => 'Long Elbow 3/4" Male Female',    'unit' => 'Pcs'],
        ['no' => 8,  'field' => 'qty_klem_pipa_1_2',              'label' => 'Klem Pipa 1/2"',                 'unit' => 'Pcs'],
        ['no' => 9,  'field' => 'qty_double_nipple_1_2',          'label' => 'Double Nipple 1/2"',             'unit' => 'Pcs'],
        ['no' => 10, 'field' => 'qty_seal_tape',                  'label' => 'Seal Tape',                      'unit' => 'Pcs'],
        ['no' => 11, 'field' => 'qty_tee_1_2',                    'label' => 'Tee 1/2"',                       'unit' => 'Pcs'],
    ] : [
        ['no' => 1,  'field' => 'qty_tapping_saddle',             'label' => 'Tapping Saddle',                 'unit' => 'Pcs'],
        ['no' => 2,  'field' => 'qty_coupler_20mm',               'label' => 'Coupler 20 mm',                  'unit' => 'Pcs'],
        ['no' => 3,  'field' => 'panjang_pipa_pe_20mm_m',         'label' => 'Pipa PE 20 mm',                  'unit' => 'M'],
        ['no' => 4,  'field' => 'qty_elbow_90x20',                'label' => 'Elbow 90 x 20 mm',               'unit' => 'Pcs'],
        ['no' => 5,  'field' => 'qty_transition_fitting',         'label' => 'Transition Fitting',             'unit' => 'Pcs'],
        ['no' => 6,  'field' => 'panjang_pondasi_tiang_sr_m',     'label' => 'Pondasi Tiang SR',               'unit' => 'M'],
        ['no' => 7,  'field' => 'panjang_pipa_galvanize_3_4_m',   'label' => 'Pipa Galvanize 3/4"',            'unit' => 'M'],
        ['no' => 8,  'field' => 'qty_klem_pipa',                  'label' => 'Klem Pipa',                      'unit' => 'Pcs'],
        ['no' => 9,  'field' => 'qty_ball_valve_3_4',             'label' => 'Ball Valve 3/4"',                'unit' => 'Pcs'],
        ['no' => 10, 'field' => 'qty_double_nipple_3_4',          'label' => 'Double Nipple 3/4"',             'unit' => 'Pcs'],
        ['no' => 11, 'field' => 'qty_long_elbow_3_4',             'label' => 'Long Elbow 3/4"',                'unit' => 'Pcs'],
        ['no' => 12, 'field' => 'qty_regulator_service',          'label' => 'Regulator Service',              'unit' => 'Pcs'],
        ['no' => 13, 'field' => 'qty_coupling_mgrt',              'label' => 'Coupling MGRT',                  'unit' => 'Pcs'],
        ['no' => 14, 'field' => 'qty_meter_gas_rumah_tangga',     'label' => 'Meter Gas Rumah Tangga (MGRT)',  'unit' => 'Pcs'],
        ['no' => 15, 'field' => 'panjang_casing_1_inch_m',        'label' => 'Casing 1"',                      'unit' => 'M'],
        ['no' => 16, 'field' => 'qty_sealtape',                   'label' => 'Seal Tape',                      'unit' => 'Pcs'],
    ];

    // Isometric diamond grid SVG for left canvas (30-deg / 150-deg crisp grid)
    $gw = 726;
    $gh = 706;
    $stepY = 20.0;
    $gridLines = [];
    for ($i = -24; $i <= 52; $i++) {
        $yStart = round($i * $stepY, 1);
        $yEndDown = round($yStart + $gw * 0.57735, 1);
        $yEndUp = round($yStart - $gw * 0.57735, 1);
        $gridLines[] = "<line x1=\"0\" y1=\"{$yStart}\" x2=\"{$gw}\" y2=\"{$yEndDown}\" stroke=\"#94a3b8\" stroke-width=\"0.45\"/>";
        $gridLines[] = "<line x1=\"0\" y1=\"{$yStart}\" x2=\"{$gw}\" y2=\"{$yEndUp}\" stroke=\"#94a3b8\" stroke-width=\"0.45\"/>";
    }
    $gridSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $gw . ' ' . $gh . '" width="' . $gw . '" height="' . $gh . '">' . implode('', $gridLines) . '</svg>';
    $gridDataUri = 'data:image/svg+xml;base64,' . base64_encode($gridSvg);

    // Compact North Arrow SVG
    $northSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="-36 -24 72 48" width="72" height="48">'
        . '<g transform="rotate(' . $northAngle . ')">'
        . '<line x1="-28" y1="16" x2="28" y2="-16" stroke="#111827" stroke-width="1.2"/>'
        . '<line x1="-28" y1="-16" x2="28" y2="16" stroke="#111827" stroke-width="0.9"/>'
        . '<ellipse cx="0" cy="0" rx="20" ry="14" fill="#ffffff" stroke="#111827" stroke-width="1.2"/>'
        . '<text x="0" y="6" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="18" font-weight="bold" fill="#111827">N</text>'
        . '</g></svg>';
    $northDataUri = 'data:image/svg+xml;base64,' . base64_encode($northSvg);

    $pertaminaUri = (isset($pertaminaLogoPath) && file_exists($pertaminaLogoPath))
        ? 'data:image/png;base64,' . base64_encode(file_get_contents($pertaminaLogoPath))
        : null;
    $pgnSolUri = (isset($pgnSolutionLogoPath) && file_exists($pgnSolutionLogoPath))
        ? 'data:image/png;base64,' . base64_encode(file_get_contents($pgnSolutionLogoPath))
        : null;

    $zonesH = range(1, 11);
    $zonesV = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K'];
@endphp

<div class="sheet">
    <!-- 4 Corner Boxes -->
    <div class="corner corner-tl"></div>
    <div class="corner corner-tr"></div>
    <div class="corner corner-bl"></div>
    <div class="corner corner-br"></div>

    <!-- Top Zone Bar: 1..11 -->
    <div class="zone-top">
        <table class="zone-h-tbl">
            <tr>
                @foreach($zonesH as $num)
                    <td>{{ $num }}</td>
                @endforeach
            </tr>
        </table>
    </div>

    <!-- Bottom Zone Bar: 1..11 -->
    <div class="zone-bottom">
        <table class="zone-h-tbl">
            <tr>
                @foreach($zonesH as $num)
                    <td>{{ $num }}</td>
                @endforeach
            </tr>
        </table>
    </div>

    <!-- Left Zone Bar: A..K -->
    <div class="zone-left">
        @foreach($zonesV as $ch)
            <div class="zone-v-item">{{ $ch }}</div>
        @endforeach
    </div>

    <!-- Right Zone Bar: A..K -->
    <div class="zone-right">
        @foreach($zonesV as $ch)
            <div class="zone-v-item">{{ $ch }}</div>
        @endforeach
    </div>

    <!-- LEFT DRAWING CANVAS (Zones 1..8 = 192mm) -->
    <div class="drawing-col">
        <img src="{{ $gridDataUri }}" class="grid-bg" alt="">
        <div class="north-badge">
            <img src="{{ $northDataUri }}" style="width: 16mm; height: 11mm;" alt="N">
        </div>
        <div class="drawing-wrap">
            @if($svgDataUri)
                <img src="{{ $svgDataUri }}" alt="Isometric Drawing">
            @else
                <div class="empty-note">
                    <strong>BELUM ADA GAMBAR ISOMETRIK</strong><br>
                    Gambar jalur pipa di halaman Edit {{ $modShort }} untuk menampilkan isometrik di sini.
                </div>
            @endif
        </div>
    </div>

    <!-- RIGHT OFFICIAL COMPANY PANEL (Zones 9..11 = 84mm) -->
    <div class="panel-col">
        <table class="panel-tbl">
            <colgroup>
                <col style="width: 7mm;">
                <col style="width: 15mm;">
                <col style="width: 21mm;">
                <col style="width: 15mm;">
                <col style="width: 14mm;">
                <col style="width: 12mm;">
            </colgroup>

            <!-- Title -->
            <tr>
                <td colspan="6" class="panel-title">{{ $panelHeader }}</td>
            </tr>

            <!-- Customer Info Rows -->
            <tr>
                <td colspan="2" class="lbl">NO REG</td>
                <td colspan="4" class="val">{{ $customer->reff_id_pelanggan }}</td>
            </tr>
            <tr>
                <td colspan="2" class="lbl">NO METER</td>
                <td colspan="4" class="val">{{ $noMeter }}</td>
            </tr>
            <tr>
                <td colspan="2" class="lbl">NAMA</td>
                <td colspan="4" class="val">{{ strtoupper($customer->nama_pelanggan) }}</td>
            </tr>
            <tr>
                <td colspan="2" class="lbl">ALAMAT</td>
                <td colspan="4" class="val-sm">{{ strtoupper($customer->alamat ?? '-') }}</td>
            </tr>
            <tr>
                <td colspan="2" class="lbl">SEKTOR</td>
                <td class="val-sm">{{ strtoupper($customer->padukuhan ?? '') }}</td>
                <td class="val-sm">RT {{ $customer->rt ?? '' }}</td>
                <td colspan="2" class="val-sm">RW {{ $customer->rw ?? '' }}</td>
            </tr>
            <tr>
                <td colspan="2" class="lbl">KELURAHAN</td>
                <td colspan="4" class="val">{{ strtoupper($customer->kelurahan ?? '-') }}</td>
            </tr>

            <!-- Material List Header -->
            <tr>
                <td colspan="6" class="section-title">{{ $matHeader }}</td>
            </tr>
            <tr>
                <td class="mat-head">No</td>
                <td colspan="3" class="mat-head">DESKRIPSI</td>
                <td colspan="2" class="mat-head">QTY</td>
            </tr>

            <!-- Material Rows -->
            @foreach($officialMaterials as $m)
                <tr class="mat-row">
                    <td class="tc">{{ $m['no'] }}</td>
                    <td colspan="3" class="tl">{{ $m['label'] }}</td>
                    <td class="tc" style="font-weight: bold;">{{ $getQty($m['field']) }}</td>
                    <td class="tc">{{ $m['unit'] }}</td>
                </tr>
            @endforeach
        </table>

        <!-- Equal-Width 3-Party Signature Table (PGAS | PELANGGAN | CGP) -->
        <table class="panel-tbl" style="margin-top: -0.6pt;">
            <colgroup>
                <col style="width: 18mm;">
                <col style="width: 22mm;">
                <col style="width: 22mm;">
                <col style="width: 22mm;">
            </colgroup>
            <tr>
                <td class="lbl tc">TANDA<br>TANGAN</td>
                <td class="sig-box">
                    @if(!empty($officerSignature))
                        <img src="{{ $officerSignature }}" alt="TTD PGAS">
                    @endif
                </td>
                <td class="sig-box">
                    @if(!empty($customerSignature))
                        <img src="{{ $customerSignature }}" alt="TTD Pelanggan">
                    @endif
                </td>
                <td class="sig-box"></td>
            </tr>
            <tr>
                <td class="lbl tc">NAMA</td>
                <td class="sig-small" style="font-weight: bold;">{{ $officerSignerName ?: '' }}</td>
                <td class="sig-small" style="font-weight: bold;">{{ $customerSignerName ?: '' }}</td>
                <td class="sig-small" style="font-weight: bold;">{{ $approvedByName ?: '' }}</td>
            </tr>
            <tr>
                <td class="lbl tc">TANGGAL</td>
                <td class="sig-small">{{ $officerDateFormatted }}</td>
                <td class="sig-small">{{ $customerDateFormatted }}</td>
                <td class="sig-small">{{ $cgpDateFormatted }}</td>
            </tr>
            <tr>
                <td rowspan="2" class="lbl tc">PIHAK</td>
                <td class="sig-small" style="font-weight: bold;">PGAS</td>
                <td class="sig-small" style="font-weight: bold;">PELANGGAN*)</td>
                <td class="sig-small" style="font-weight: bold;">CGP</td>
            </tr>
            <tr>
                <td class="sig-small">Dibuat</td>
                <td class="sig-small">Disetujui</td>
                <td class="sig-small">Disetujui</td>
            </tr>
        </table>

        <!-- Disclaimer + Logos + Project + Title + Footer (docked cleanly to bottom of panel) -->
        <div class="panel-footer-wrap">
        <table class="panel-tbl">
            <colgroup>
                <col style="width: 16mm;">
                <col style="width: 14mm;">
                <col style="width: 15mm;">
                <col style="width: 15mm;">
                <col style="width: 12mm;">
                <col style="width: 12mm;">
            </colgroup>
            <!-- Disclaimer -->
            <tr>
                <td colspan="6" class="disclaimer">
                    *) Pelanggan/Perwakilan Pelanggan menyetujui instalasi {{ $modShort }} yang terpasang. Apabila terdapat perubahan dari instalasi {{ $modShort }} terpasang karena permintaan Pelanggan, maka Pelanggan bersedia menanggung biaya perubahan instalasi {{ $modShort }}.
                </td>
            </tr>

            <!-- Company Logos -->
            <tr class="logo-row">
                <td colspan="2" class="tc">
                    @if($pertaminaUri)
                        <img src="{{ $pertaminaUri }}" class="logo-img" alt="Pertamina Gas Negara">
                    @endif
                </td>
                <td colspan="4" class="company-name">PT. PERUSAHAAN GAS NEGARA Tbk.</td>
            </tr>
            <tr class="logo-row">
                <td colspan="2" class="tc">
                    @if($pgnSolUri)
                        <img src="{{ $pgnSolUri }}" class="logo-img" alt="PGN Solution">
                    @endif
                </td>
                <td colspan="4" class="company-name">PT. PGAS SOLUTION</td>
            </tr>

            <!-- Project -->
            <tr>
                <td colspan="6" class="proj-cell">
                    <span class="proj-lbl">Project :</span>
                    <div class="proj-val">{{ $projectName }}</div>
                    @if($projectSpk !== '')
                        <div style="font-size: 5.2pt; color: #334155; margin-top: 1px;">SPK: {{ $projectSpk }}</div>
                    @endif
                </td>
            </tr>

            <!-- Title -->
            <tr>
                <td colspan="6" class="title-cell">
                    <span class="proj-lbl">Title :</span>
                    <div class="title-val">{{ $titleDesc }}</div>
                    @if($lineNo !== '')
                        <div style="font-size: 5.2pt; color: #334155; margin-top: 1px;">Line No: <b>{{ $lineNo }}</b></div>
                    @endif
                </td>
            </tr>

            <!-- Drawing No & Rev -->
            <tr>
                <td colspan="5" style="font-size: 5.8pt; padding: 2.2px 3.5px;">
                    Drawing No: <b>{{ $dwgNo }}</b>
                </td>
                <td class="tc" style="font-size: 5.6pt; padding: 2.2px 2px;">Rev. {{ $rev }}</td>
            </tr>

            <!-- Sheet No & Scale -->
            <tr>
                <td colspan="2" class="tc" style="font-size: 5.6pt; padding: 2.2px 2px;">Sheet No</td>
                <td class="tc" style="font-size: 5.6pt; font-weight: bold; padding: 2.2px 2px;">1 Of 1</td>
                <td class="tc" style="font-size: 5.6pt; padding: 2.2px 2px;">Scale</td>
                <td class="tc" style="font-size: 5.6pt; font-weight: bold; padding: 2.2px 2px;">NTS</td>
                <td></td>
            </tr>
        </table>
        </div>
    </div>
</div>
</body>
</html>
