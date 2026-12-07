<?php

namespace App\Services;

use App\Models\BaSignature;
use App\Models\GasInData;
use App\Models\SkData;
use App\Models\SrData;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class BeritaAcaraService
{
    public function __construct(
        protected ?BaSignatureService $signatureService = null
    ) {
        $this->signatureService = $signatureService ?? app(BaSignatureService::class);
    }

    /**
     * Generate Berita Acara SK (Sambungan Kompor dan Peralatan Gas)
     */
    public function generateSkBeritaAcara(SkData $sk, bool $requireSignature = true): array
    {
        try {
            $sk->loadMissing('calonPelanggan');

            if (! $sk->calonPelanggan) {
                throw new \Exception('Data pelanggan tidak ditemukan');
            }

            $signature = $requireSignature
                ? $this->signatureService->requireSignature($sk->reff_id_pelanggan, BaSignature::BA_SK)
                : $this->signatureService->getSignature($sk->reff_id_pelanggan, BaSignature::BA_SK);

            if ($requireSignature) {
                app(BaReviewService::class)->ensureReviewForGeneratedBa($sk->reff_id_pelanggan, BaSignature::BA_SK);
            }

            $officerSignature = $this->signatureService->getSignature(
                $sk->reff_id_pelanggan,
                BaSignature::BA_SK,
                BaSignature::ROLE_PETUGAS
            );

            $data = [
                'title' => 'Berita Acara Sambungan Kompor dan Peralatan Gas',
                'date' => $sk->tanggal_instalasi ? Carbon::parse($sk->tanggal_instalasi) : Carbon::now(),
                'customer' => $sk->calonPelanggan,
                'sk' => $sk,
                'type' => 'sk',
                'logo_path' => public_path('assets/PGN.png'),
                'customer_signature' => $signature?->getDataUri(),
                'customer_signer_name' => $signature?->signer_name,
                'officer_signature' => $officerSignature?->getDataUri(),
                'officer_signer_name' => $officerSignature?->signer_name
                    ?: ($signature?->signedBy?->full_name ?: $signature?->signedBy?->name),
            ];

            $pdf = Pdf::loadView('documents.berita-acara-sk', $data);
            $pdf->setPaper('A4', 'portrait');

            $filename = sprintf(
                'BA_SK_%s_%s.pdf',
                $sk->reff_id_pelanggan,
                Carbon::now()->format('Ymd_His')
            );

            return [
                'success' => true,
                'filename' => $filename,
                'pdf' => $pdf,
            ];

        } catch (\Exception $e) {
            Log::error('Failed to generate SK Berita Acara', [
                'sk_id' => $sk->id,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Generate Berita Acara SR (Service Regulator)
     */
    public function generateSrBeritaAcara(SrData $sr, bool $requireSignature = true): array
    {
        try {
            $sr->loadMissing('calonPelanggan');

            if (! $sr->calonPelanggan) {
                throw new \Exception('Data pelanggan tidak ditemukan');
            }

            $signature = $requireSignature
                ? $this->signatureService->requireSignature($sr->reff_id_pelanggan, BaSignature::BA_SR)
                : $this->signatureService->getSignature($sr->reff_id_pelanggan, BaSignature::BA_SR);

            if ($requireSignature) {
                app(BaReviewService::class)->ensureReviewForGeneratedBa($sr->reff_id_pelanggan, BaSignature::BA_SR);
            }

            $officerSignature = $this->signatureService->getSignature(
                $sr->reff_id_pelanggan,
                BaSignature::BA_SR,
                BaSignature::ROLE_PETUGAS
            );

            $data = [
                'title' => 'Berita Acara Service Regulator',
                'date' => $sr->tanggal_pemasangan ? Carbon::parse($sr->tanggal_pemasangan) : Carbon::now(),
                'customer' => $sr->calonPelanggan,
                'sr' => $sr,
                'type' => 'sr',
                'logo_path' => public_path('assets/PGN.png'),
                'customer_signature' => $signature?->getDataUri(),
                'customer_signer_name' => $signature?->signer_name,
                'officer_signature' => $officerSignature?->getDataUri(),
                'officer_signer_name' => $officerSignature?->signer_name
                    ?: ($signature?->signedBy?->full_name ?: $signature?->signedBy?->name),
            ];

            $pdf = Pdf::loadView('documents.berita-acara-sr', $data);
            $pdf->setPaper('A4', 'portrait');

            $filename = sprintf(
                'BA_SR_%s_%s.pdf',
                $sr->reff_id_pelanggan,
                Carbon::now()->format('Ymd_His')
            );

            return [
                'success' => true,
                'filename' => $filename,
                'pdf' => $pdf,
            ];

        } catch (\Exception $e) {
            Log::error('Failed to generate SR Berita Acara', [
                'sr_id' => $sr->id,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Generate Berita Acara Gas In
     */
    public function generateGasInBeritaAcara(GasInData $gasIn, bool $requireSignature = true): array
    {
        try {
            $gasIn->loadMissing('calonPelanggan');

            if (! $gasIn->calonPelanggan) {
                throw new \Exception('Data pelanggan tidak ditemukan');
            }

            $signature = $requireSignature
                ? $this->signatureService->requireSignature($gasIn->reff_id_pelanggan, BaSignature::BA_GAS_IN)
                : $this->signatureService->getSignature($gasIn->reff_id_pelanggan, BaSignature::BA_GAS_IN);

            if ($requireSignature) {
                app(BaReviewService::class)->ensureReviewForGeneratedBa($gasIn->reff_id_pelanggan, BaSignature::BA_GAS_IN);
            }

            $data = [
                'title' => 'Berita Acara Gas In',
                'date' => $gasIn->tanggal_gas_in ? Carbon::parse($gasIn->tanggal_gas_in) : null,
                'customer' => $gasIn->calonPelanggan,
                'gasIn' => $gasIn,
                'type' => 'gas_in',
                'logo_path' => public_path('assets/PGN.png'),
                'customer_signature' => $signature?->getDataUri(),
                'customer_signer_name' => $signature?->signer_name,
            ];

            $pdf = Pdf::loadView('documents.berita-acara-gas-in', $data);
            $pdf->setPaper('A4', 'portrait');

            $filename = sprintf(
                'BA_GasIn_%s_%s.pdf',
                $gasIn->reff_id_pelanggan,
                Carbon::now()->format('Ymd_His')
            );

            return [
                'success' => true,
                'filename' => $filename,
                'pdf' => $pdf,
            ];

        } catch (\Exception $e) {
            Log::error('Failed to generate Gas In Berita Acara', [
                'gas_in_id' => $gasIn->id,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Generate Berita Acara MGRT (Meter Gas Rumah Tangga) from SR data
     * Uses PDF template with coordinate mapping via PdfTemplateService
     */
    public function generateMgrtBeritaAcara(SrData $sr): array
    {
        try {
            $sr->loadMissing('calonPelanggan');
            $customer = $sr->calonPelanggan;

            if (! $customer) {
                throw new \Exception('Data pelanggan tidak ditemukan pada SR ini');
            }

            $pdfService = app(PdfTemplateService::class);
            $result = $pdfService->generateBaMgrt($customer);

            if (! $result['success']) {
                return $result;
            }

            // Read the generated PDF file content for streaming
            $pdfContent = file_get_contents($result['path']);

            // Create a response that can be streamed/downloaded
            return [
                'success' => true,
                'filename' => $result['filename'],
                'path' => $result['path'],
                'content' => $pdfContent,
            ];

        } catch (\Exception $e) {
            Log::error('Failed to generate MGRT Berita Acara', [
                'sr_id' => $sr->id,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Format Reff ID with leading zeros (pad to 8 digits)
     */
    private function formatReffId($reffId): string
    {
        if (is_numeric($reffId) && strlen($reffId) < 8) {
            return str_pad($reffId, 8, '0', STR_PAD_LEFT);
        }

        return $reffId ?? '-';
    }

    /**
     * Get Indonesian day name
     */
    public function getIndonesianDayName(Carbon $date): string
    {
        $days = [
            'Sunday' => 'Minggu',
            'Monday' => 'Senin',
            'Tuesday' => 'Selasa',
            'Wednesday' => 'Rabu',
            'Thursday' => 'Kamis',
            'Friday' => 'Jumat',
            'Saturday' => 'Sabtu',
        ];

        return $days[$date->format('l')] ?? $date->format('l');
    }

    /**
     * Get Indonesian month name
     */
    public function getIndonesianMonthName(Carbon $date): string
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

        return $months[$date->month] ?? $date->format('F');
    }

    /**
     * Format date for Berita Acara (Indonesian format)
     */
    public function formatDateIndonesian(Carbon $date): array
    {
        return [
            'day_name' => $this->getIndonesianDayName($date),
            'day' => $date->format('j'),
            'month' => $this->getIndonesianMonthName($date),
            'year' => $date->format('Y'),
            'full' => sprintf(
                '%s %d-%d-%d',
                $this->getIndonesianDayName($date),
                $date->format('j'),
                $date->format('n'),
                $date->format('Y')
            ),
        ];
    }
}
