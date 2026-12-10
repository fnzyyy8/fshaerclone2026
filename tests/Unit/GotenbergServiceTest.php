<?php

namespace Tests\Unit;

use App\Services\GotenbergService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class GotenbergServiceTest extends TestCase
{
    private string $docx;

    protected function setUp(): void
    {
        parent::setUp();

        $this->docx = tempnam(sys_get_temp_dir(), 'ba').'.docx';
        file_put_contents($this->docx, 'fake-docx-bytes');
    }

    protected function tearDown(): void
    {
        @unlink($this->docx);

        parent::tearDown();
    }

    private function service(): GotenbergService
    {
        return new GotenbergService('http://gotenberg:3000/', 30);
    }

    public function test_docx_is_posted_to_libreoffice_route_and_pdf_returned(): void
    {
        Http::fake([
            'gotenberg:3000/forms/libreoffice/convert' => Http::response('%PDF-1.7 fake', 200),
        ]);

        $pdf = $this->service()->docxToPdf($this->docx);

        $this->assertSame('%PDF-1.7 fake', $pdf);
        Http::assertSent(function (Request $request) {
            return $request->url() === 'http://gotenberg:3000/forms/libreoffice/convert'
                && $request->isMultipart()
                && collect($request->data())->contains(
                    fn ($part) => $part['name'] === 'files' && $part['filename'] === 'document.docx'
                );
        });
    }

    public function test_gotenberg_error_is_reported(): void
    {
        Http::fake(['*' => Http::response('LibreOffice failed', 500)]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Konversi PDF gagal (HTTP 500)');

        $this->service()->docxToPdf($this->docx);
    }

    public function test_non_pdf_response_is_rejected(): void
    {
        Http::fake(['*' => Http::response('<html>proxy error</html>', 200)]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('bukan file PDF');

        $this->service()->docxToPdf($this->docx);
    }

    public function test_missing_file_is_rejected_without_calling_gotenberg(): void
    {
        Http::fake();

        try {
            $this->service()->docxToPdf('/tidak/ada.docx');
            $this->fail('Expected RuntimeException');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('tidak ditemukan', $e->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_health_check(): void
    {
        Http::fake(['gotenberg:3000/health' => Http::response(['status' => 'up'], 200)]);
        $this->assertTrue($this->service()->isHealthy());

        Http::fake(['*' => fn () => throw new ConnectionException('down')]);
        $this->assertFalse($this->service()->isHealthy());
    }
}
