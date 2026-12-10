<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Converts Word documents to PDF through the Gotenberg container (LibreOffice).
 *
 * Gotenberg has no authentication: it only listens on the compose network,
 * so this service is the only way the app talks to it.
 */
class GotenbergService
{
    public function __construct(
        private ?string $baseUrl = null,
        private ?int $timeout = null,
    ) {
        $this->baseUrl = rtrim($baseUrl ?? (string) config('services.gotenberg.url'), '/');
        $this->timeout = $timeout ?? (int) config('services.gotenberg.timeout', 60);
    }

    /**
     * Convert a .docx file to PDF and return the PDF bytes.
     *
     * @throws RuntimeException when the file is missing or Gotenberg fails
     */
    public function docxToPdf(string $docxPath): string
    {
        if (! is_file($docxPath)) {
            throw new RuntimeException("File Word tidak ditemukan: {$docxPath}");
        }

        $response = Http::timeout($this->timeout)
            ->attach('files', file_get_contents($docxPath), 'document.docx')
            ->post($this->baseUrl.'/forms/libreoffice/convert');

        if (! $response->successful()) {
            throw new RuntimeException(sprintf(
                'Konversi PDF gagal (HTTP %d): %s',
                $response->status(),
                mb_substr($response->body(), 0, 200)
            ));
        }

        if (! str_starts_with($response->body(), '%PDF')) {
            throw new RuntimeException('Konversi PDF gagal: respons bukan file PDF');
        }

        return $response->body();
    }

    /**
     * True when Gotenberg answers its health check.
     */
    public function isHealthy(): bool
    {
        try {
            return Http::timeout(5)->get($this->baseUrl.'/health')->successful();
        } catch (\Throwable) {
            return false;
        }
    }
}
