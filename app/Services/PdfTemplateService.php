<?php

namespace App\Services;

use App\Models\BaSignature;
use App\Models\CalonPelanggan;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use setasign\Fpdi\Fpdi;

/**
 * Service untuk generate PDF dari template dengan mapping koordinat
 */
class PdfTemplateService
{
    protected string $templatesPath;

    protected string $outputPath;

    public function __construct()
    {
        $this->templatesPath = storage_path('app/templates');
        $this->outputPath = storage_path('app/generated');

        if (! file_exists($this->outputPath)) {
            mkdir($this->outputPath, 0755, true);
        }
    }

    /**
     * Generate Berita Acara MGRT dari template PDF
     * Menerima CalonPelanggan langsung (tidak perlu SR data)
     *
     * @param  CalonPelanggan  $customer
     */
    public function generateBaMgrt($customer, bool $requireSignature = true): array
    {
        try {
            if (! $customer) {
                throw new \Exception('Data pelanggan tidak ditemukan');
            }

            // Wajib tanda tangan pelanggan khusus BA MGRT (kecuali mode preview sebelum TTD)
            $sigService = app(BaSignatureService::class);
            $customerSignature = $requireSignature
                ? $sigService->requireSignature($customer->reff_id_pelanggan, BaSignature::BA_MGRT)
                : $sigService->getSignature($customer->reff_id_pelanggan, BaSignature::BA_MGRT);

            if ($requireSignature) {
                app(BaReviewService::class)->ensureReviewForGeneratedBa($customer->reff_id_pelanggan, BaSignature::BA_MGRT);
            }

            $templateFile = $this->templatesPath.'/BERITA ACARA MGRT.pdf';

            if (! file_exists($templateFile)) {
                throw new \Exception('Template PDF tidak ditemukan: '.$templateFile);
            }

            // Create FPDI instance
            $pdf = new Fpdi;

            // Define font path if not already defined
            if (! defined('FPDF_FONTPATH')) {
                define('FPDF_FONTPATH', storage_path('fonts'));
            }

            // Import first page from template
            $pageCount = $pdf->setSourceFile($templateFile);
            $templateId = $pdf->importPage(1);

            // Get template size
            $size = $pdf->getTemplateSize($templateId);

            // Add page with same size as template
            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);

            // Use template as background
            $pdf->useTemplate($templateId, 0, 0, $size['width'], $size['height']);

            // Set font for writing text
            $pdf->SetFont('Arial', '', 9);
            $pdf->SetTextColor(0, 0, 0);

            $loc = $customer->documentLocation();
            $area = $this->baArea($customer);

            // Ganti logo Kian Santang di pojok kanan atas header dengan logo PGN Solution (tetap jaga border sel)
            $pdf->SetFillColor(255, 255, 255);
            $pdf->Rect(165.0, 5.2, 36.2, 12.6, 'F');
            $pgnSolutionLogo = $this->prepareLogoForFpdf(public_path('assets/PGN_Solution_Logo.png'));
            if ($pgnSolutionLogo) {
                $logoInfo = @getimagesize($pgnSolutionLogo);
                $boxX = 164.63;
                $boxY = 4.87;
                $boxW = 37.00;
                $boxH = 13.33;
                $maxW = 31.0;
                $maxH = 9.5;
                if ($logoInfo && $logoInfo[0] > 0 && $logoInfo[1] > 0) {
                    $ratio = $logoInfo[0] / $logoInfo[1];
                    $drawW = $maxW;
                    $drawH = $drawW / $ratio;
                    if ($drawH > $maxH) {
                        $drawH = $maxH;
                        $drawW = $drawH * $ratio;
                    }
                    $drawX = $boxX + ($boxW - $drawW) / 2;
                    $drawY = $boxY + ($boxH - $drawH) / 2;
                    $pdf->Image($pgnSolutionLogo, $drawX, $drawY, $drawW, $drawH);
                }
            }

            // Kosongkan isi kolom SPK No pada header (tetap jaga border sel), lalu isi Nomor SPK proyek jika tersedia
            $pdf->Rect(48.5, 34.5, 115.5, 5.6, 'F');
            $customer->loadMissing('project');
            $projectSpkNo = trim((string) ($customer->project?->nomor_spk ?? ''));
            if ($projectSpkNo !== '') {
                $pdf->SetFont('Arial', 'B', 8.5);
                $this->fitCell($pdf, 49.5, 35.3, 113.5, 4.5, 'SPK No : '.$projectSpkNo, 8.5, 6, 'L');
            }

            // Ganti Area "Sleman" bawaan template pada header dengan area proyek (lihat baArea)
            $pdf->Rect(165.0, 34.5, 36.2, 5.6, 'F');
            $pdf->SetFont('Arial', 'B', 8.5);
            $this->fitCell($pdf, 165.0, 35.3, 36.2, 4.5, $area, 8.5, 6, 'C');

            // Ganti "Sleman" pada kalimat "... Rumah Tangga Di Area Sleman" dengan area proyek
            $pdf->SetFont('Arial', '', 9);
            $pdf->Rect(166.2, 55.2, 36.0, 4.5, 'F');
            $this->fitCell($pdf, 165.8, 55.45, 35.8, 4.0, $area, 9);

            // Hari, tanggal, bulan, tahun = tanggal pemasangan SR (MGRT dipasang saat SR).
            // Tanpa data SR: hanya tahun cetak, sisanya diisi manual.
            $sr = $customer->srData;
            $tgl = $this->tanggalParts($sr?->tanggal_pemasangan);
            if ($tgl) {
                $this->fitCell($pdf, 38, 44, 13, 5, $tgl['hari'], 9);
                $pdf->SetXY(66, 44);
                $pdf->Cell(9, 5, $tgl['tanggal'], 0, 0, 'C');
                $this->fitCell($pdf, 87, 44, 22, 5, $tgl['bulan'], 9);
                $pdf->SetXY(120, 44);
                $pdf->Cell(19, 5, $tgl['tahun'], 0, 0, 'C');
            } else {
                $pdf->SetXY(126, 44);
                $pdf->Cell(30, 5, Carbon::now()->format('Y'));
            }

            // No Seri Meter Gas (dari data SR)
            $pdf->SetXY(67, 115);
            $pdf->Cell(120, 5, $sr?->no_seri_mgrt ?? '');

            // =========================================
            // MAPPING KOORDINAT - SESUAIKAN DENGAN PDF
            // Format: $pdf->SetXY(X, Y); $pdf->Cell(width, height, 'text');
            // Koordinat (0,0) = pojok kiri atas, satuan mm
            // =========================================

            // No Reff ID
            $pdf->SetXY(67, 69.5);
            $pdf->Cell(60, 5, $this->formatReffId($customer->reff_id_pelanggan));

            // Nama Calon Pelanggan (jarak ~7mm dari reff id)
            $pdf->SetXY(67, 81);
            $pdf->Cell(100, 5, $customer->nama_pelanggan ?? '');

            // Alamat: baris 1 = alamat, padukuhan, RT/RW; baris 2 = kecamatan s.d. provinsi
            $this->fitCell($pdf, 67, 90.5, 120, 4, $loc['alamat_baris'], 9);
            $this->fitCell($pdf, 67, 94.5, 120, 4, implode(', ', array_filter([
                $loc['kecamatan'] ? 'Kec. '.$loc['kecamatan'] : null,
                $loc['kota_kabupaten'] ? 'Kota/Kab. '.$loc['kota_kabupaten'] : null,
                $loc['provinsi'] ? 'Prov. '.$loc['provinsi'] : null,
            ])), 9);

            // Kelurahan (jarak ~7mm dari alamat)
            $pdf->SetXY(67, 104);
            $pdf->Cell(80, 5, $loc['kelurahan'] ?? '');

            // Ganti nama PT di bawah "Dibuat oleh," menjadi PT PGAS Solution
            $pdf->SetFillColor(255, 255, 255);
            $pdf->Rect(114.0, 193.6, 60.0, 4.8, 'F');
            $pdf->SetFont('Arial', '', 9);
            $pdf->SetXY(114.0, 193.9);
            $pdf->Cell(59.0, 4.0, 'PT PGAS Solution', 0, 0, 'C');

            // =========================================
            // TANDA TANGAN - Gambar & Nama Customer (Center Aligned)
            // =========================================
            if ($customerSignature) {
                $this->drawSignatureInBox($pdf, $customerSignature->getAbsolutePath(), 41.0, 198.0, 50.0, 16.5);
            }
            $pdf->SetXY(41, 215.5);  // Koordinat area tanda tangan (sesuaikan!)
            $pdf->Cell(50, 5, '( '.($customerSignature?->signer_name ?: ($customer->nama_pelanggan ?? '                                              ')).' )', 0, 0, 'C');

            // =========================================
            // TANDA TANGAN KANAN - "Dibuat oleh," (PT PGAS Solution)
            // =========================================
            $officerSignature = $sigService->getSignature($customer->reff_id_pelanggan, BaSignature::BA_MGRT, BaSignature::ROLE_PETUGAS);
            if ($officerSignature) {
                $this->drawSignatureInBox($pdf, $officerSignature->getAbsolutePath(), 118.5, 198.0, 50.0, 16.5);
            }
            $officerName = $officerSignature?->signer_name
                ?: $customerSignature?->signedBy?->full_name
                ?: $customerSignature?->signedBy?->name;
            if ($officerName) {
                $pdf->SetFillColor(255, 255, 255);
                $pdf->Rect(114.0, 215.0, 60.0, 5.5, 'F');
                $this->fitCell($pdf, 114.0, 215.5, 59.0, 5.0, '( '.$officerName.' )', 9, 6.5, 'C');
            }

            // If there are more pages in template, import them
            for ($i = 2; $i <= $pageCount; $i++) {
                $templateId = $pdf->importPage($i);
                $size = $pdf->getTemplateSize($templateId);
                $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $pdf->useTemplate($templateId, 0, 0, $size['width'], $size['height']);
            }

            // Generate filename
            // Sanitize Reff ID to remove invalid filename characters
            $safeReffId = str_replace(['/', '\\', ':', '*', '?', '"', '<', '>', '|'], '_', $customer->reff_id_pelanggan);
            $filename = sprintf(
                'BA_MGRT_%s_%s_%s.pdf',
                str_replace('.', '_', $safeReffId),
                $customer->id,
                Carbon::now()->format('Ymd_His')
            );
            $outputFile = $this->outputPath.'/'.$filename;

            // Output PDF
            $pdf->Output($outputFile, 'F');

            return [
                'success' => true,
                'filename' => $filename,
                'path' => $outputFile,
            ];

        } catch (\Exception $e) {
            Log::error('Failed to generate BA MGRT from PDF template', [
                'customer_id' => $customer->reff_id_pelanggan ?? null,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Generate Isometrik SR dari template PDF
     * Menerima CalonPelanggan langsung
     *
     * @param  CalonPelanggan  $customer
     */
    public function generateIsometrikSr($customer): array
    {
        try {
            if (! $customer) {
                throw new \Exception('Data pelanggan tidak ditemukan');
            }

            $templateFile = $this->templatesPath.'/ISOMETRIK SR.pdf';

            if (! file_exists($templateFile)) {
                throw new \Exception('Template PDF tidak ditemukan: '.$templateFile);
            }

            // Define font path if not already defined
            if (! defined('FPDF_FONTPATH')) {
                define('FPDF_FONTPATH', storage_path('fonts'));
            }

            // Create FPDI instance
            $pdf = new Fpdi;

            // Add custom fonts
            $pdf->AddFont('Calibri', '', 'calibri.php');
            $pdf->AddFont('Calibri', 'B', 'calibrib.php');

            // Import first page from template
            $pageCount = $pdf->setSourceFile($templateFile);
            $templateId = $pdf->importPage(1);

            // Get template size
            $size = $pdf->getTemplateSize($templateId);

            // Add page with same size as template
            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);

            // Use template as background
            $pdf->useTemplate($templateId, 0, 0, $size['width'], $size['height']);

            // Set font for writing text
            $pdf->SetFont('Calibri', '', 10);
            $pdf->SetTextColor(0, 0, 0);

            // Ganti "Sleman" pada "... Rumah Tangga Area Sleman" (kotak judul, Calibri Bold 9) dengan area proyek
            $this->replaceTemplateWord($pdf, 'Sleman', $this->baArea($customer), 269.9, 175.3, 16.0, 'Calibri', 9);
            $pdf->SetFont('Calibri', '', 10);

            // =========================================
            // MAPPING KOORDINAT ISOMETRIK SR
            // Silakan sesuaikan X dan Y berdasarkan template
            // =========================================

            // NO REG (Reff_id)
            $pdf->SetXY(226, 14.5); // Placeholder coordinate
            $pdf->Cell(60, 5, $this->formatReffId($customer->reff_id_pelanggan));

            // NAMA
            $pdf->SetXY(226, 23.75); // Placeholder coordinate
            $pdf->MultiCell(58, 3.5, $customer->nama_pelanggan ?? '');

            // ALAMAT
            $pdf->SetXY(226, 31.25); // Coordinate
            // Angka 58 = Lebar text area
            // Angka 3.5 = Tinggi per baris (Spasi antar baris). Ubah angka ini untuk mengatur kerapatan.
            $pdf->MultiCell(58, 3.5, $customer->alamat ?? '', 0, 'L');

            // SEKTOR (Padukuhan)
            $pdf->SetXY(226, 38.5); // Placeholder coordinate
            $pdf->Cell(80, 5, $customer->padukuhan ?? '');

            // RT
            $pdf->SetXY(261.5, 38.5); // Placeholder coordinate
            $pdf->Cell(30, 5, $customer->rt ?? '');

            // RW
            $pdf->SetXY(276, 38.5); // Placeholder coordinate
            $pdf->Cell(30, 5, $customer->rw ?? '');

            // KELURAHAN
            $pdf->SetXY(226, 42.75); // Placeholder coordinate
            $pdf->Cell(80, 5, $customer->kelurahan ?? '');

            // NO METER + BILL OF MATERIAL SR dari data SR
            $sr = $customer->srData;
            if ($sr) {
                $pdf->SetXY(226, 18.6);
                $pdf->Cell(60, 5, $sr->no_seri_mgrt ?? '');

                // Urutan sama dengan baris 1-16 di template
                $this->writeQtyColumn($pdf, [
                    $sr->qty_tapping_saddle,
                    $sr->qty_coupler_20mm,
                    $sr->panjang_pipa_pe_20mm_m,
                    $sr->qty_elbow_90x20,
                    $sr->qty_transition_fitting,
                    $sr->panjang_pondasi_tiang_sr_m,
                    $sr->panjang_pipa_galvanize_3_4_m,
                    $sr->qty_klem_pipa,
                    $sr->qty_ball_valve_3_4,
                    $sr->qty_double_nipple_3_4,
                    $sr->qty_long_elbow_3_4,
                    $sr->qty_regulator_service,
                    $sr->qty_coupling_mgrt,
                    $sr->qty_meter_gas_rumah_tangga,
                    $sr->panjang_casing_1_inch_m,
                    $sr->qty_sealtape,
                ], 262.5, 12.5, array_map(fn ($i) => 58.2 + $i * 4.3, range(0, 15)), 3.6, true);
            }

            // If there are more pages in template, import them
            for ($i = 2; $i <= $pageCount; $i++) {
                $templateId = $pdf->importPage($i);
                $size = $pdf->getTemplateSize($templateId);
                $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $pdf->useTemplate($templateId, 0, 0, $size['width'], $size['height']);
            }

            // Generate filename
            // Sanitize Reff ID to remove invalid filename characters
            $safeReffId = str_replace(['/', '\\', ':', '*', '?', '"', '<', '>', '|'], '_', $customer->reff_id_pelanggan);
            $filename = sprintf(
                'ISOMETRIK_SR_%s_%s_%s.pdf',
                str_replace('.', '_', $safeReffId),
                $customer->id,
                Carbon::now()->format('Ymd_His')
            );
            $outputFile = $this->outputPath.'/'.$filename;

            // Output PDF
            $pdf->Output($outputFile, 'F');

            return [
                'success' => true,
                'filename' => $filename,
                'path' => $outputFile,
            ];

        } catch (\Exception $e) {
            Log::error('Failed to generate Isometrik SR', [
                'customer_id' => $customer->reff_id_pelanggan ?? null,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Generate Berita Acara SK dari template PDF
     * Data yang dimasukkan SAMA PERSIS dengan BA MGRT (sesuai request user)
     *
     * @param  CalonPelanggan  $customer
     */
    public function generateBaSk($customer, bool $requireSignature = true): array
    {
        try {
            if (! $customer) {
                throw new \Exception('Data pelanggan tidak ditemukan');
            }

            // Note: Typos in filename as found in storage
            $templateFile = $this->templatesPath.'/BERTIA ACARA SK.pdf';

            if (! file_exists($templateFile)) {
                // Fallback check if user fixed the typo
                $templateFileFixed = $this->templatesPath.'/BERITA ACARA SK.pdf';
                if (file_exists($templateFileFixed)) {
                    $templateFile = $templateFileFixed;
                } else {
                    throw new \Exception('Template PDF tidak ditemukan: '.$templateFile);
                }
            }

            // Create FPDI instance
            $pdf = new Fpdi;

            // Define font path if not already defined
            if (! defined('FPDF_FONTPATH')) {
                define('FPDF_FONTPATH', storage_path('fonts'));
            }

            // Import first page from template
            $pageCount = $pdf->setSourceFile($templateFile);
            $templateId = $pdf->importPage(1);

            // Get template size
            $size = $pdf->getTemplateSize($templateId);

            // Add page with same size as template
            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);

            // Use template as background
            $pdf->useTemplate($templateId, 0, 0, $size['width'], $size['height']);

            // Set font for writing text - Menggunakan Arial seperti BA MGRT
            $pdf->SetFont('Arial', '', 12);
            $pdf->SetTextColor(0, 0, 0);

            // Ganti "Area SLEMAN" pada kop (Arial Bold 10) dengan area proyek
            $this->replaceTemplateWord($pdf, 'Area SLEMAN', 'Area '.mb_strtoupper($this->baArea($customer)), 52.8, 20.4, 90.0, 'Arial', 10);
            $pdf->SetFont('Arial', '', 12);

            // Hari, tanggal, bulan, tahun = tanggal instalasi SK.
            // Tanpa data SK: hanya tahun cetak, sisanya diisi manual.
            $sk = $customer->skData;
            $tgl = $this->tanggalParts($sk?->tanggal_instalasi);
            if ($tgl) {
                $this->fitCell($pdf, 44, 41.5, 20, 5, $tgl['hari'], 12);
                $pdf->SetXY(88, 41.5);
                $pdf->Cell(30, 5, $tgl['tanggal'], 0, 0, 'C');
                $pdf->SetXY(140, 41.5);
                $pdf->Cell(38, 5, $tgl['bulan'], 0, 0, 'C');
                $pdf->SetXY(32, 47);
                $pdf->Cell(30, 5, $tgl['tahun']);
            } else {
                $pdf->SetXY(32, 47);
                $pdf->Cell(30, 5, Carbon::now()->format('Y'));
            }

            // NIK (No KTP) dan e-Mail dari data pelanggan
            $pdf->SetXY(39, 63);
            $pdf->Cell(100, 5, $customer->no_ktp ?? '', 0, 0, 'C');
            $this->fitCell($pdf, 113, 85, 65, 5, $customer->email ?? '', 12);

            // Tabel Kebutuhan Sambungan Kompor: baris 1 Pipa Instalasi -> Panjang (meter)
            $panjangPipa = $this->formatQty($sk?->panjang_pipa_gl_medium_m);
            if ($panjangPipa !== null) {
                $pdf->SetXY(75, 118.5);
                $pdf->Cell(31, 5, $panjangPipa, 0, 0, 'C');
            }

            // Tabel Kebutuhan konversi peralatan Gas: baris 1 Kompor -> Jumlah Tungku (opsional)
            $jumlahTungku = $this->formatQty($sk?->jumlah_tungku);
            if ($jumlahTungku !== null) {
                $pdf->SetXY(103, 150.2);
                $pdf->Cell(35, 5, $jumlahTungku, 0, 0, 'C');
            }

            // =========================================
            // MAPPING KOORDINAT - DATA SAMA DENGAN BA MGRT
            // =========================================

            // No Reff ID
            $pdf->SetXY(57, 90.75);
            $pdf->Cell(60, 5, $this->formatReffId($customer->reff_id_pelanggan), 0, 0, 'C');

            // Nama Calon Pelanggan
            $pdf->SetXY(39, 57);
            $pdf->Cell(100, 5, $customer->nama_pelanggan ?? '', 0, 0, 'C');

            // Alamat (sesuai KTP), dua baris titik-titik di template:
            // baris 1 = alamat, padukuhan, RT/RW; baris 2 = kelurahan s.d. provinsi
            $loc = $customer->documentLocation();
            $this->fitCell($pdf, 57, 73.5, 120, 5.5, $loc['alamat_baris'], 12);
            $this->fitCell($pdf, 57, 79, 120, 5.5, $loc['wilayah'], 12);

            // No Telepon
            $pdf->SetXY(50.25, 85);
            $pdf->Cell(80, 5, $customer->no_telepon ?? '');

            // =========================================
            // TANDA TANGAN - Nama Customer (Center Aligned)
            // =========================================
            $pdf->SetXY(42, 230.5);
            $signatureText = '( '.($customer->nama_pelanggan ?? '............................................').' )';

            // Dynamic Font Sizing Logic
            $signatureFontSize = 12; // Start with default size
            $pdf->SetFont('Arial', '', $signatureFontSize);
            $maxWidth = 95; // Max width in mm

            while ($pdf->GetStringWidth($signatureText) > $maxWidth && $signatureFontSize > 9) {
                $signatureFontSize -= 0.5;
                $pdf->SetFont('Arial', '', $signatureFontSize);
            }

            $pdf->Cell(50, 5, $signatureText, 0, 0, 'C');

            // =========================================
            // TANDA TANGAN KIRI - label sesuai status validasi
            // ("Pelanggan," jika sudah divalidasi, "Calon Pelanggan," jika belum)
            // menggantikan "Calon Pelanggan/Pelanggan," bawaan template
            // =========================================
            $pdf->SetFillColor(255, 255, 255);
            $pdf->Rect(35.5, 203.3, 59.5, 6.2, 'F');
            $pdf->SetFont('Arial', '', 12);
            $pdf->SetXY(40.2, 203.9);
            $pdf->Cell(50, 5, $customer->customerSignatureLabel().',', 0, 0, 'C');

            // Wajib tanda tangan pelanggan khusus BA SK (kecuali mode preview sebelum TTD)
            $sigService = app(BaSignatureService::class);
            $customerSignature = $requireSignature
                ? $sigService->requireSignature($customer->reff_id_pelanggan, BaSignature::BA_SK)
                : $sigService->getSignature($customer->reff_id_pelanggan, BaSignature::BA_SK);
            if ($requireSignature) {
                app(BaReviewService::class)->ensureReviewForGeneratedBa($customer->reff_id_pelanggan, BaSignature::BA_SK);
            }
            if ($customerSignature) {
                $this->drawSignatureInBox($pdf, $customerSignature->getAbsolutePath(), 40.2, 210.5, 50.0, 18.0);
            }

            // =========================================
            // TANDA TANGAN KANAN - "Pelaksana Tugas," + tanda tangan & nama pelaksana tugas
            // (menggantikan "Petugas," dan "(.......)" bawaan template)
            // =========================================
            $officerSignature = $sigService->getSignature($customer->reff_id_pelanggan, BaSignature::BA_SK, BaSignature::ROLE_PETUGAS);
            if ($officerSignature) {
                $this->drawSignatureInBox($pdf, $officerSignature->getAbsolutePath(), 119.5, 210.5, 50.0, 18.0);
            }

            $pelaksana = $officerSignature?->signer_name
                ?: ($customerSignature?->signedBy?->full_name ?: $customerSignature?->signedBy?->name)
                ?: (auth()->user()?->full_name ?: auth()->user()?->name);
            if ($pelaksana) {
                $pdf->SetFillColor(255, 255, 255);
                $pdf->Rect(135.3, 203.6, 19.2, 5.8, 'F');   // "Petugas,"
                $pdf->Rect(116.8, 230.4, 56.0, 5.4, 'F');   // "(..........)"

                $pdf->SetFont('Arial', '', 12);
                $pdf->SetXY(117.5, 203.9);
                $pdf->Cell(54, 5, 'Pelaksana Tugas,', 0, 0, 'C');

                $pelaksanaText = '( '.$pelaksana.' )';
                $pelaksanaSize = 12;
                while ($pdf->GetStringWidth($pelaksanaText) > 54 && $pelaksanaSize > 8) {
                    $pelaksanaSize -= 0.5;
                    $pdf->SetFont('Arial', '', $pelaksanaSize);
                }
                $pdf->SetXY(117.5, 230.7);
                $pdf->Cell(54, 5, $pelaksanaText, 0, 0, 'C');
            }

            // If there are more pages in template, import them
            for ($i = 2; $i <= $pageCount; $i++) {
                $templateId = $pdf->importPage($i);
                $size = $pdf->getTemplateSize($templateId);
                $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $pdf->useTemplate($templateId, 0, 0, $size['width'], $size['height']);
            }

            // Generate filename
            $safeReffId = str_replace(['/', '\\', ':', '*', '?', '"', '<', '>', '|'], '_', $customer->reff_id_pelanggan);

            // Format Filename: BA_SK_{ReffID}_{ID}_{Timestamp}.pdf
            $filename = sprintf(
                'BA_SK_%s_%s_%s.pdf',
                str_replace('.', '_', $safeReffId),
                $customer->id,
                Carbon::now()->format('Ymd_His')
            );
            $outputFile = $this->outputPath.'/'.$filename;

            // Output PDF
            $pdf->Output($outputFile, 'F');

            return [
                'success' => true,
                'filename' => $filename,
                'path' => $outputFile,
            ];

        } catch (\Exception $e) {
            Log::error('Failed to generate BA SK from PDF template', [
                'customer_id' => $customer->reff_id_pelanggan ?? null,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Generate Isometrik SK dari template PDF
     * Data yang dimasukkan SAMA dengan Isometrik SR
     *
     * @param  CalonPelanggan  $customer
     */
    public function generateIsometrikSk($customer): array
    {
        try {
            if (! $customer) {
                throw new \Exception('Data pelanggan tidak ditemukan');
            }

            $templateFile = $this->templatesPath.'/ISOMETRIK SK.pdf';

            if (! file_exists($templateFile)) {
                throw new \Exception('Template PDF tidak ditemukan: '.$templateFile);
            }

            // Define font path if not already defined
            if (! defined('FPDF_FONTPATH')) {
                define('FPDF_FONTPATH', storage_path('fonts'));
            }

            // Create FPDI instance
            $pdf = new Fpdi;

            // Add custom fonts
            $pdf->AddFont('Calibri', '', 'calibri.php');
            $pdf->AddFont('Calibri', 'B', 'calibrib.php');

            // Import first page from template
            $pageCount = $pdf->setSourceFile($templateFile);
            $templateId = $pdf->importPage(1);

            // Get template size
            $size = $pdf->getTemplateSize($templateId);

            // Add page with same size as template
            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);

            // Use template as background
            $pdf->useTemplate($templateId, 0, 0, $size['width'], $size['height']);

            // Set font for writing text
            $pdf->SetFont('Calibri', '', 7.5);
            $pdf->SetTextColor(0, 0, 0);

            // Ganti "Sleman" pada "... Rumah Tangga di Sleman" (kotak judul, Arial Bold 7.6) dengan area proyek
            $this->replaceTemplateWord($pdf, 'Sleman', $this->baArea($customer), 265.9, 169.8, 19.5, 'Arial', 7.6);
            $pdf->SetFont('Calibri', '', 7.5);

            // =========================================
            // MAPPING KOORDINAT ISOMETRIK SK (Same as SR)
            // =========================================

            // NO REG (Reff_id)
            $pdf->SetXY(219, 28.75);
            $pdf->Cell(60, 5, $this->formatReffId($customer->reff_id_pelanggan));

            // NAMA
            $pdf->SetXY(219, 37.5);
            $pdf->MultiCell(65, 3.5, $customer->nama_pelanggan ?? '');

            // ALAMAT
            $pdf->SetXY(219, 44.75);
            $pdf->MultiCell(65, 3.5, $customer->alamat ?? '', 0, 'L');

            // SEKTOR (Padukuhan)
            $pdf->SetXY(219, 52);
            $pdf->Cell(80, 5, $customer->padukuhan ?? '');

            // RT
            $pdf->SetXY(259, 52);
            $pdf->Cell(30, 5, $customer->rt ?? '');

            // RW
            $pdf->SetXY(275, 52);
            $pdf->Cell(30, 5, $customer->rw ?? '');

            // KELURAHAN
            $pdf->SetXY(219, 56);
            $pdf->Cell(80, 5, $customer->kelurahan ?? '');

            // NO METER dari data SR (jika MGRT sudah terpasang)
            $sr = $customer->srData;
            if ($sr?->no_seri_mgrt) {
                $pdf->SetXY(219, 32.7);
                $pdf->Cell(60, 5, $sr->no_seri_mgrt);
            }

            // DAFTAR MATERIAL SAMBUNGAN KOMPOR dari data SK
            $sk = $customer->skData;
            if ($sk) {
                // Urutan sama dengan baris 1-11 di template
                $this->writeQtyColumn($pdf, [
                    $sk->panjang_pipa_gl_medium_m,
                    $sk->qty_elbow_1_2_galvanis,
                    $sk->qty_sockdraft_galvanis_1_2,
                    $sk->qty_ball_valve_1_2,
                    $sk->qty_nipel_selang_1_2,
                    $sk->qty_elbow_reduce_3_4_1_2,
                    $sk->qty_long_elbow_3_4_male_female,
                    $sk->qty_klem_pipa_1_2,
                    $sk->qty_double_nipple_1_2,
                    $sk->qty_seal_tape,
                    $sk->qty_tee_1_2,
                ], 254.5, 15.5, [70.25, 74.15, 78.1, 82.05, 86.0, 89.95, 93.85, 97.8, 101.75, 105.7, 109.2], 3.5, false);

                // TANGGAL (kolom KSM) = tanggal instalasi SK
                $tglSk = $this->tanggalParts($sk->tanggal_instalasi);
                if ($tglSk) {
                    $pdf->SetXY(219, 124.0);
                    $pdf->Cell(18.5, 3.3, $tglSk['lengkap'], 0, 0, 'C');
                }
            }

            // If there are more pages in template, import them
            for ($i = 2; $i <= $pageCount; $i++) {
                $templateId = $pdf->importPage($i);
                $size = $pdf->getTemplateSize($templateId);
                $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $pdf->useTemplate($templateId, 0, 0, $size['width'], $size['height']);
            }

            // Generate filename
            $safeReffId = str_replace(['/', '\\', ':', '*', '?', '"', '<', '>', '|'], '_', $customer->reff_id_pelanggan);
            $filename = sprintf(
                'ISOMETRIK_SK_%s_%s_%s.pdf',
                str_replace('.', '_', $safeReffId),
                $customer->id,
                Carbon::now()->format('Ymd_His')
            );
            $outputFile = $this->outputPath.'/'.$filename;

            // Output PDF
            $pdf->Output($outputFile, 'F');

            return [
                'success' => true,
                'filename' => $filename,
                'path' => $outputFile,
            ];

        } catch (\Exception $e) {
            Log::error('Failed to generate Isometrik SK', [
                'customer_id' => $customer->reff_id_pelanggan ?? null,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Get coordinate mapping configuration for debugging/adjustment
     */
    public function getCoordinateConfig(): array
    {
        return [
            'tanggal' => ['x' => 45, 'y' => 52],
            'nama_pelanggan' => ['x' => 45, 'y' => 68],
            'alamat' => ['x' => 45, 'y' => 75],
            'kelurahan' => ['x' => 45, 'y' => 82],
            'no_seri_mgrt' => ['x' => 45, 'y' => 95],
            'reff_id_pelanggan' => ['x' => 45, 'y' => 102],
        ];
    }

    /**
     * Format a material quantity for print: null stays null, whole numbers
     * lose their decimals ("2.00" -> "2"), others keep up to 2 decimals ("1.50" -> "1.5").
     */
    protected function formatQty($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value)) {
            return (string) $value;
        }

        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }

    /**
     * Indonesian day / date / month / year parts of a date, or null when there is no date.
     *
     * @return array{hari: string, tanggal: string, bulan: string, tahun: string, lengkap: string}|null
     */
    protected function tanggalParts($date): ?array
    {
        if (! $date) {
            return null;
        }

        $d = Carbon::parse($date)->locale('id');

        return [
            'hari' => $d->translatedFormat('l'),
            'tanggal' => $d->format('j'),
            'bulan' => $d->translatedFormat('F'),
            'tahun' => $d->format('Y'),
            'lengkap' => $d->translatedFormat('d/m/Y'),
        ];
    }

    /**
     * Write material quantities into a template's QTY column.
     * Rows with no data keep whatever the template prints; rows with data
     * get the template's printed default blanked out first, so the PDF
     * always shows the recorded quantity.
     *
     * @param  array<int, mixed>  $values  quantities in row order
     * @param  array<int, float>  $rowCenters  vertical centre (mm) of each template row, same order
     */
    protected function writeQtyColumn($pdf, array $values, float $x, float $width, array $rowCenters, float $cellHeight, bool $coverTemplate): void
    {
        foreach (array_values($values) as $i => $value) {
            $text = $this->formatQty($value);
            if ($text === null) {
                continue;
            }

            if (! isset($rowCenters[$i])) {
                break;
            }

            $y = $rowCenters[$i] - $cellHeight / 2;
            if ($coverTemplate) {
                $pdf->SetFillColor(255, 255, 255);
                $pdf->Rect($x + 0.3, $y + 0.1, $width - 0.6, $cellHeight - 0.2, 'F');
            }
            $pdf->SetXY($x, $y);
            $pdf->Cell($width, $cellHeight, $text, 0, 0, 'C');
        }
    }

    /**
     * Write one line of text at (x, y), shrinking the font (down to $minSize)
     * so it fits in $width instead of wrapping over the next template field.
     * Restores the given base font size afterwards.
     */
    /**
     * Area printed on every BA / isometric PDF: the project's area (project form),
     * else the customer's kota/kabupaten, else "-".
     */
    protected function baArea($customer): string
    {
        $customer->loadMissing('project');
        $area = trim((string) ($customer->project?->area ?? ''));
        if ($area !== '') {
            return $area;
        }

        return $customer->documentLocation()['kota_kabupaten'] ?? '-';
    }

    /**
     * Covers a word printed in the template (white box over it) and writes another in its place,
     * bold, left-aligned on the same baseline; a longer text shrinks to fit $maxWidth.
     * $x / $baseline are the word's position in mm from the top-left of the page.
     */
    protected function replaceTemplateWord($pdf, string $old, string $new, float $x, float $baseline, float $maxWidth, string $font, float $size): void
    {
        $pdf->SetFont($font, 'B', $size);
        $sizeMm = $size * 25.4 / 72;
        $pdf->SetFillColor(255, 255, 255);
        // From cap height to just below the baseline, so nearby lines and borders stay.
        $pdf->Rect($x - 0.3, $baseline - $sizeMm * 0.8, $pdf->GetStringWidth($old) + 0.8, $sizeMm * 1.05, 'F');

        // Cell() pads text by its cell margin (FPDF default 1 mm) and puts the baseline at
        // y + h/2 + 0.3 x font size: shift so the new text sits where the old one was.
        $height = $sizeMm * 1.2;
        $this->fitCell($pdf, $x - 1.0, $baseline - $height / 2 - $sizeMm * 0.3, $maxWidth, $height, $new, $size, 5, 'L');
    }

    protected function fitCell($pdf, float $x, float $y, float $width, float $height, ?string $text, float $size, float $minSize = 6, string $align = 'L'): void
    {
        $text = (string) ($text ?? '');
        $fontSize = $size;
        $pdf->SetFontSize($fontSize);
        while ($fontSize > $minSize && $pdf->GetStringWidth($text) > $width) {
            $fontSize -= 0.5;
            $pdf->SetFontSize($fontSize);
        }

        $pdf->SetXY($x, $y);
        $pdf->Cell($width, $height, $text, 0, 0, $align);
        $pdf->SetFontSize($size);
    }

    /**
     * FPDF tidak mendukung PNG dengan alpha channel (RGBA).
     * Flatten ke background putih menggunakan GD lalu cache di storage/app/generated.
     */
    protected function prepareLogoForFpdf(string $sourcePath): ?string
    {
        if (! file_exists($sourcePath)) {
            return null;
        }

        if (! function_exists('imagecreatefrompng')) {
            return $sourcePath;
        }

        $cachePath = $this->outputPath.'/fpdf_'.md5($sourcePath).'.png';
        if (file_exists($cachePath) && filemtime($cachePath) >= filemtime($sourcePath)) {
            return $cachePath;
        }

        $src = @imagecreatefrompng($sourcePath);
        if (! $src) {
            return $sourcePath;
        }

        $w = imagesx($src);
        $h = imagesy($src);
        $dst = imagecreatetruecolor($w, $h);
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefilledrectangle($dst, 0, 0, $w, $h, $white);
        imagealphablending($dst, true);
        imagecopy($dst, $src, 0, 0, 0, 0, $w, $h);
        imagepng($dst, $cachePath, 6);

        return file_exists($cachePath) ? $cachePath : $sourcePath;
    }

    /**
     * Gambar PNG tanda tangan secara proporsional di dalam area kotak (mm) pada FPDF/FPDI.
     */
    protected function drawSignatureInBox(Fpdi $pdf, string $sourcePath, float $boxX, float $boxY, float $boxW, float $boxH): void
    {
        $prepared = $this->prepareLogoForFpdf($sourcePath);
        if (! $prepared || ! is_file($prepared)) {
            return;
        }

        $info = @getimagesize($prepared);
        if (! $info || $info[0] <= 0 || $info[1] <= 0) {
            return;
        }

        $ratio = $info[0] / $info[1];
        $drawW = $boxW;
        $drawH = $drawW / $ratio;
        if ($drawH > $boxH) {
            $drawH = $boxH;
            $drawW = $drawH * $ratio;
        }

        $drawX = $boxX + ($boxW - $drawW) / 2;
        $drawY = $boxY + ($boxH - $drawH) / 2;

        $pdf->Image($prepared, $drawX, $drawY, $drawW, $drawH);
    }

    /**
     * Format Reff ID dengan leading zeros
     */
    protected function formatReffId($reffId): string
    {
        if (is_numeric($reffId) && strlen($reffId) < 8) {
            return str_pad($reffId, 8, '0', STR_PAD_LEFT);
        }

        return $reffId ?? '';
    }

    /**
     * Format tanggal dalam Bahasa Indonesia
     */
    protected function formatTanggalIndonesia(Carbon $date): string
    {
        $months = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        return sprintf('%d %s %d', $date->day, $months[$date->month], $date->year);
    }

    /**
     * Cleanup old generated files (older than 24 hours)
     */
    public function cleanupOldFiles(): int
    {
        $count = 0;
        $files = glob($this->outputPath.'/*.pdf');
        $threshold = Carbon::now()->subHours(24)->timestamp;

        foreach ($files as $file) {
            if (filemtime($file) < $threshold) {
                unlink($file);
                $count++;
            }
        }

        return $count;
    }
}
