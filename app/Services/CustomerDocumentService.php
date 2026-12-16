<?php

namespace App\Services;

use App\Exceptions\DocumentUnavailableException;
use App\Http\Controllers\Web\IsometricDrawingController;
use App\Models\BaArchive;
use App\Models\BaSignature;
use App\Models\CalonPelanggan;
use App\Support\Modules\ModuleFileName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use ZipArchive;

/**
 * The PDF documents of a customer, wherever they are opened: BA signature, Tugas Anda, the
 * customers list (one or in bulk) and the module pages. Berita Acara are filled from the
 * project's Word template (BaTemplateService); isometric sheets come from the drawing
 * (IsometricDrawingController::buildPdf).
 *
 * Once every signature of a document is in, its PDF is frozen (BaArchive) and from then on
 * served as stored, so a new template or changed data does not alter a signed document.
 * Cancelling one of its signatures removes the frozen copy (BaSignatureService).
 */
class CustomerDocumentService
{
    /** Document keys of the customers list (User::allowedDocumentTypes) and their BA type. */
    public const DOC_TYPES = [
        'gas_in' => BaSignature::BA_GAS_IN,
        'mgrt' => BaSignature::BA_MGRT,
        'ba_sr' => BaSignature::BA_SR,
        'ba_sk' => BaSignature::BA_SK,
        'isometrik_sk' => BaSignature::ISO_SK,
        'isometrik_sr' => BaSignature::ISO_SR,
    ];

    public function __construct(private readonly BaTemplateService $templates) {}

    /**
     * The frozen copy when there is one; otherwise a fresh render, frozen right away when the
     * document is already fully signed.
     *
     * @return array{pdf: string, filename: string, empty: list<string>, frozen_at: ?string}
     *
     * @throws DocumentUnavailableException when the template is missing or cannot be rendered
     */
    public function render(CalonPelanggan $customer, string $baType): array
    {
        $filename = $this->filename($customer, $baType);
        $archive = BaArchive::where('reff_id_pelanggan', $customer->reff_id_pelanggan)->where('ba_type', $baType)->first();
        $content = $archive?->content();
        if ($content !== null) {
            return ['pdf' => $content, 'filename' => $filename, 'empty' => $archive->empty_fields ?? [], 'frozen_at' => $archive->created_at?->toIso8601String()];
        }

        $document = $this->build($customer, $baType) + ['filename' => $filename];
        $archive = $this->isFullySigned($customer->reff_id_pelanggan, $baType) ? $this->store($customer, $baType, $document) : null;

        return [
            'pdf' => $document['pdf'],
            'filename' => $filename,
            'empty' => $document['empty'],
            'frozen_at' => $archive?->created_at?->toIso8601String(),
        ];
    }

    /**
     * Freezes the document if it is fully signed and not frozen yet. Called after signing;
     * a missing template or a failed render is left for the next time it is opened.
     */
    public function freezeIfSigned(string $reffId, string $baType): void
    {
        if (! $this->isFullySigned($reffId, $baType)
            || BaArchive::where('reff_id_pelanggan', $reffId)->where('ba_type', $baType)->exists()) {
            return;
        }
        $customer = CalonPelanggan::find($reffId);
        if (! $customer) {
            return;
        }

        try {
            $this->store($customer, $baType, $this->build($customer, $baType));
        } catch (\Throwable $e) {
            Log::info('Document not frozen yet', ['reff_id' => $reffId, 'ba_type' => $baType, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Removes the frozen copies, so they are made again from the template.
     *
     * @param  list<string>|null  $baTypes  null for every document of the customer
     */
    public function unfreeze(string $reffId, ?array $baTypes = null): void
    {
        BaArchive::where('reff_id_pelanggan', $reffId)
            ->when($baTypes, fn ($q) => $q->whereIn('ba_type', $baTypes))
            ->get()
            ->each->delete();
    }

    /** Customer signed, and the officer too when the document has an officer signature. */
    public function isFullySigned(string $reffId, string $baType): bool
    {
        $roles = BaSignature::isOfficerSignable($baType)
            ? [BaSignature::ROLE_PELANGGAN, BaSignature::ROLE_PETUGAS]
            : [BaSignature::ROLE_PELANGGAN];
        $signatures = BaSignature::where('reff_id_pelanggan', $reffId)->where('ba_type', $baType)
            ->whereIn('signer_role', $roles)->get();

        return $signatures->count() === count($roles) && $signatures->every(fn (BaSignature $s) => $s->fileExists());
    }

    /**
     * @param  array{pdf: string, empty: list<string>, template_id?: ?int}  $document
     */
    private function store(CalonPelanggan $customer, string $baType, array $document): BaArchive
    {
        $safeReff = preg_replace('/[^A-Za-z0-9_\-]/', '_', $customer->reff_id_pelanggan);
        $path = "ba-archives/{$safeReff}/{$baType}_".now()->format('YmdHis').'.pdf';
        Storage::disk('local')->put($path, $document['pdf']);

        return BaArchive::updateOrCreate(
            ['reff_id_pelanggan' => $customer->reff_id_pelanggan, 'ba_type' => $baType],
            ['path' => $path, 'size' => strlen($document['pdf']), 'empty_fields' => $document['empty'], 'ba_template_id' => $document['template_id'] ?? null],
        );
    }

    private function filename(CalonPelanggan $customer, string $baType): string
    {
        return ModuleFileName::document($baType, (string) $customer->nama_pelanggan, (string) $customer->reff_id_pelanggan);
    }

    /**
     * A fresh render: the project's template for a BA, the drawing for an isometric sheet.
     *
     * @return array{pdf: string, empty: list<string>, template_id: ?int}
     *
     * @throws DocumentUnavailableException
     */
    private function build(CalonPelanggan $customer, string $baType): array
    {
        if (in_array($baType, [BaSignature::ISO_SK, BaSignature::ISO_SR], true)) {
            [$pdf] = app(IsometricDrawingController::class)
                ->buildPdf($customer->reff_id_pelanggan, $baType === BaSignature::ISO_SK ? 'sk' : 'sr');

            return ['pdf' => $pdf->output(), 'empty' => [], 'template_id' => null];
        }

        $template = $this->templates->templateFor($customer, $baType);
        if (! $template) {
            throw new DocumentUnavailableException($this->templates->missingMessage($customer, $baType), missingTemplate: true);
        }

        try {
            $pdf = $this->templates->render($template, $customer, $empty);
        } catch (\Throwable $e) {
            report($e);

            throw new DocumentUnavailableException('Berita Acara gagal dibuat dari template. Coba lagi beberapa saat.');
        }

        return ['pdf' => $pdf, 'empty' => $empty, 'template_id' => $template->id];
    }

    /**
     * The document as an HTTP response: inline, or as a file with ?download=1. When it cannot
     * be made: JSON (409 for a missing template, read by PdfPagesViewer) or back with an error.
     */
    public function response(Request $request, CalonPelanggan $customer, string $baType): Response|JsonResponse|RedirectResponse
    {
        try {
            $document = $this->render($customer, $baType);
        } catch (DocumentUnavailableException $e) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'missing_template' => $e->missingTemplate, 'message' => $e->getMessage()], $e->missingTemplate ? 409 : 503)
                : back()->with('error', $e->getMessage());
        }

        return response($document['pdf'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.$document['filename'].'"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            // Placeholders without data, shown as a reminder by PdfPagesViewer.
            'X-Document-Empty-Fields' => rawurlencode(json_encode($document['empty'])),
        ] + ($document['frozen_at'] ? ['X-Document-Frozen-At' => $document['frozen_at']] : []));
    }

    /**
     * One PDF per customer and document, in a ZIP with a folder per document key.
     *
     * @param  Collection<int, CalonPelanggan>  $customers
     * @param  list<string>  $docTypes  keys of DOC_TYPES
     * @return array{path: string, filename: string}|null null when no document could be made
     */
    public function zip(Collection $customers, array $docTypes): ?array
    {
        $files = [];
        foreach ($this->each($customers, $docTypes) as [$docType, $document]) {
            $files[$docType.'/'.$document['filename']] = $document['pdf'];
        }
        if (! $files) {
            return null;
        }

        return $this->zipOf($files, 'Documents_'.implode('_', $docTypes).'_'.date('Ymd_His').'.zip');
    }

    /**
     * One PDF per document key with the pages of every customer; a ZIP when there are several.
     *
     * @param  Collection<int, CalonPelanggan>  $customers
     * @param  list<string>  $docTypes  keys of DOC_TYPES
     * @return array{path: string, filename: string}|null null when no document could be made
     */
    public function merged(Collection $customers, array $docTypes): ?array
    {
        $merged = [];
        foreach ($this->each($customers, $docTypes) as [$docType, $document]) {
            $pdf = $merged[$docType] ??= new Fpdi;
            try {
                $pages = $pdf->setSourceFile(StreamReader::createByString($document['pdf']));
                for ($page = 1; $page <= $pages; $page++) {
                    $template = $pdf->importPage($page);
                    $size = $pdf->getTemplateSize($template);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($template);
                }
            } catch (\Throwable $e) {
                Log::warning('Document could not be merged', ['file' => $document['filename'], 'error' => $e->getMessage()]);
            }
        }

        $files = [];
        foreach ($merged as $docType => $pdf) {
            if ($pdf->PageNo() > 0) {
                $label = str_replace(' ', '_', BaSignature::shortLabelFor(self::DOC_TYPES[$docType]));
                $files[$label.'_Merged_'.date('Ymd_His').'.pdf'] = $pdf->Output('S');
            }
        }

        if (! $files) {
            return null;
        }
        if (count($files) === 1) {
            $path = $this->tempPath(array_key_first($files));
            file_put_contents($path, reset($files));

            return ['path' => $path, 'filename' => array_key_first($files)];
        }

        return $this->zipOf($files, 'Documents_Merged_'.date('Ymd_His').'.zip');
    }

    /**
     * Every document that can be made, per customer in the given order; a missing template or
     * a failed render skips that one document.
     *
     * @return \Generator<int, array{0: string, 1: array{pdf: string, filename: string, empty: list<string>, frozen_at: ?string}}>
     */
    private function each(Collection $customers, array $docTypes): \Generator
    {
        foreach ($customers as $customer) {
            foreach ($docTypes as $docType) {
                // Bulk download: only documents of a module approved by the tracer and then CGP.
                if (! isset(self::DOC_TYPES[$docType]) || ! CustomerDownloadService::documentReady($customer, $docType)) {
                    continue;
                }
                try {
                    yield [$docType, $this->render($customer, self::DOC_TYPES[$docType])];
                } catch (\Throwable $e) {
                    Log::warning('Document skipped in bulk download', [
                        'reff_id' => $customer->reff_id_pelanggan,
                        'doc_type' => $docType,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }
    }

    /**
     * @param  array<string, string>  $files  path inside the ZIP => content
     * @return array{path: string, filename: string}
     */
    private function zipOf(array $files, string $filename): array
    {
        $path = $this->tempPath($filename);
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal membuat file ZIP.');
        }
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return ['path' => $path, 'filename' => $filename];
    }

    private function tempPath(string $filename): string
    {
        $dir = storage_path('app/temp');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        return $dir.'/'.uniqid().'_'.$filename;
    }
}
