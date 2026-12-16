<?php

namespace App\Services;

use App\Models\BaSignature;
use App\Models\CalonPelanggan;
use App\Models\DriveConnection;
use App\Models\PhotoApproval;
use App\Support\Customers\CustomerSheet;
use App\Support\Modules\ModuleFileName;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use ZipArchive;

/**
 * "Download Advance" of the customers list: for the chosen customers, any mix of
 *   - documents (BA / isometric PDF, CustomerDocumentService),
 *   - documentation photos and isometric scans / images per module slot (PhotoApproval files),
 *   - an Excel of the customer data (CustomerSheet columns),
 * arranged per customer ("00123 - Budi/…") or per kind ("Foto Valve SK/00123 - Budi.jpg"),
 * as separate files in a ZIP or merged into PDFs (one per customer or one per kind).
 * Documents and photos of a module are included only once the module is approved by the
 * tracer and then CGP (approvedModules); the data Excel has no such condition.
 */
class CustomerDownloadService
{
    /** PhotoApproval module_name => config key of aergas_photos.modules and label. */
    public const PHOTO_MODULES = [
        'sk' => ['config' => 'SK', 'label' => 'SK'],
        'sr' => ['config' => 'SR', 'label' => 'SR'],
        'gas_in' => ['config' => 'GAS_IN', 'label' => 'Gas In'],
    ];

    public const ISOMETRIC_SLOT = 'isometrik_scan';

    /** Document key (CustomerDocumentService::DOC_TYPES) => module it belongs to. */
    public const DOC_MODULES = [
        'gas_in' => 'gas_in',
        'mgrt' => 'sr',
        'ba_sr' => 'sr',
        'ba_sk' => 'sk',
        'isometrik_sk' => 'sk',
        'isometrik_sr' => 'sr',
    ];

    /**
     * Modules of the customer approved by the tracer and then CGP: only their documents and
     * photos may be downloaded in bulk.
     *
     * @return list<string> sk / sr / gas_in
     */
    public static function approvedModules(CalonPelanggan $customer): array
    {
        $records = ['sk' => $customer->skData, 'sr' => $customer->srData, 'gas_in' => $customer->gasInData];

        return array_keys(array_filter($records, fn ($record) => $record
            && $record->tracer_approved_at !== null
            && $record->cgp_approved_at !== null));
    }

    /** Customers with at least one module approved by Tracer then CGP (selectable for download). */
    public static function scopeDownloadable(Builder $query): Builder
    {
        $approved = fn ($q) => $q->whereNotNull('tracer_approved_at')->whereNotNull('cgp_approved_at');

        return $query->where(fn ($q) => $q->whereHas('skData', $approved)
            ->orWhereHas('srData', $approved)
            ->orWhereHas('gasInData', $approved));
    }

    /**
     * How many of the customers have each choice, so the dialog can grey out the empty ones:
     * a document counts when its module is approved (its template is checked only on download),
     * a photo when its module is approved and the file is stored.
     *
     * @param  Collection<int, CalonPelanggan>  $customers  with skData / srData / gasInData
     * @param  list<string>  $docTypes
     * @param  list<string>  $photoModules
     * @return array{docs: array<string, int>, photos: array<string, int>}
     */
    public function availability(Collection $customers, array $docTypes, array $photoModules): array
    {
        $docs = [];
        foreach ($docTypes as $docType) {
            $docs[$docType] = $customers->filter(fn (CalonPelanggan $c) => self::documentReady($c, $docType))->count();
        }

        $approved = $customers->mapWithKeys(fn (CalonPelanggan $c) => [$c->reff_id_pelanggan => self::approvedModules($c)]);
        $photos = [];
        foreach (self::photoOptions($photoModules) as $module) {
            foreach ($module['slots'] as $slot) {
                $photos[$slot['key']] = 0;
            }
        }
        PhotoApproval::withoutGlobalScopes()
            ->whereIn('reff_id_pelanggan', $approved->keys())
            ->whereIn('module_name', $photoModules)
            ->whereNotNull('storage_path')
            ->get(['reff_id_pelanggan', 'module_name', 'photo_field_name'])
            ->each(function (PhotoApproval $p) use ($approved, &$photos) {
                $key = "{$p->module_name}:{$p->photo_field_name}";
                if (isset($photos[$key]) && in_array($p->module_name, $approved[$p->reff_id_pelanggan] ?? [], true)) {
                    $photos[$key]++;
                }
            });

        return ['docs' => $docs, 'photos' => $photos];
    }

    /** Whether a document key may be downloaded for the customer (its module CGP-approved). */
    public static function documentReady(CalonPelanggan $customer, string $docType): bool
    {
        return in_array(self::DOC_MODULES[$docType] ?? '', self::approvedModules($customer), true);
    }

    public function __construct(
        private readonly CustomerDocumentService $documents,
        private readonly ExcelService $excel,
    ) {}

    /**
     * Photo choices for the given modules: module => [label, slots: [{key: "sk:valve", label, isometric}]].
     *
     * @param  list<string>  $modules
     * @return list<array{module: string, label: string, slots: list<array{key: string, label: string, isometric: bool}>}>
     */
    public static function photoOptions(array $modules): array
    {
        $options = [];
        foreach (self::PHOTO_MODULES as $module => $meta) {
            if (! in_array($module, $modules, true)) {
                continue;
            }
            $slots = [];
            foreach ((array) config("aergas_photos.modules.{$meta['config']}.slots", []) as $field => $slot) {
                $isometric = $field === self::ISOMETRIC_SLOT;
                $slots[] = [
                    'key' => "{$module}:{$field}",
                    'label' => $isometric ? "Scan/Gambar Isometrik {$meta['label']}" : ($slot['label'] ?? $field),
                    'isometric' => $isometric,
                ];
            }
            $options[] = ['module' => $module, 'label' => $meta['label'], 'slots' => $slots];
        }

        return $options;
    }

    /**
     * @param  Collection<int, CalonPelanggan>  $customers  in the order of the selection
     * @param  list<string>  $docTypes  keys of CustomerDocumentService::DOC_TYPES
     * @param  list<string>  $photos  "module:slot" keys of photoOptions()
     * @param  'customer'|'type'  $layout
     * @return array{path: string, filename: string}|null null when nothing could be collected
     */
    public function build(Collection $customers, array $docTypes, array $photos, bool $withExcel, string $layout, bool $merge): ?array
    {
        $items = [...$this->documentItems($customers, $docTypes), ...$this->photoItems($customers, $photos)];
        // Per customer: the customer's own items together, in the order of the selection.
        if ($layout === 'customer') {
            $order = $customers->pluck('reff_id_pelanggan')->flip();
            usort($items, fn ($a, $b) => [$order[$a['reff']], $a['sort']] <=> [$order[$b['reff']], $b['sort']]);
        }

        $files = $merge ? $this->mergedFiles($items, $layout) : $this->separateFiles($items, $layout);
        if ($withExcel && $customers->isNotEmpty()) {
            $files['Data_Pelanggan.xlsx'] = $this->excelOf($customers);
        }
        if (! $files) {
            return null;
        }

        $stamp = date('Ymd_His');
        if (count($files) === 1) {
            $name = array_key_first($files);
            $path = $this->tempPath(basename($name));
            file_put_contents($path, reset($files));

            return ['path' => $path, 'filename' => basename($name)];
        }

        return $this->zipOf($files, ($merge ? 'Dokumen_Gabungan_' : 'Dokumen_Pelanggan_').$stamp.'.zip');
    }

    /** @return list<array{reff: string, person: string, group: string, sort: int, ext: string, content: string, file: string}> */
    private function documentItems(Collection $customers, array $docTypes): array
    {
        $items = [];
        foreach ($customers as $customer) {
            foreach (array_values($docTypes) as $i => $docType) {
                $baType = CustomerDocumentService::DOC_TYPES[$docType] ?? null;
                if (! $baType || ! self::documentReady($customer, $docType)) {
                    continue;
                }
                try {
                    $document = $this->documents->render($customer, $baType);
                } catch (\Throwable $e) {
                    Log::warning('Document skipped in advanced download', ['reff_id' => $customer->reff_id_pelanggan, 'doc_type' => $docType, 'error' => $e->getMessage()]);

                    continue;
                }
                $file = ModuleFileName::document($baType, (string) $customer->nama_pelanggan, (string) $customer->reff_id_pelanggan);
                $items[] = $this->item($customer, BaSignature::shortLabelFor($baType), $i, 'pdf', $document['pdf'], $file);
            }
        }

        return $items;
    }

    /** @return list<array{reff: string, person: string, group: string, sort: int, ext: string, content: string, file: string}> */
    private function photoItems(Collection $customers, array $photos): array
    {
        $labels = [];
        foreach (self::photoOptions(array_keys(self::PHOTO_MODULES)) as $module) {
            foreach ($module['slots'] as $slot) {
                $labels[$slot['key']] = $slot['label'];
            }
        }
        $wanted = array_values(array_intersect($photos, array_keys($labels)));
        if (! $wanted) {
            return [];
        }

        $byReff = $customers->keyBy('reff_id_pelanggan');
        $rows = PhotoApproval::withoutGlobalScopes()
            ->whereIn('reff_id_pelanggan', $byReff->keys())
            ->whereIn('module_name', array_unique(array_map(fn ($k) => explode(':', $k)[0], $wanted)))
            ->whereNotNull('storage_path')
            ->get(['reff_id_pelanggan', 'module_name', 'photo_field_name', 'storage_path']);

        $disk = Storage::disk('public');
        $items = [];
        foreach ($rows as $row) {
            $key = "{$row->module_name}:{$row->photo_field_name}";
            $sort = array_search($key, $wanted, true);
            $approved = in_array($row->module_name, self::approvedModules($byReff[$row->reff_id_pelanggan]), true);
            if ($sort === false || ! $approved || ! $disk->exists($row->storage_path)) {
                continue;
            }
            $ext = strtolower(pathinfo($row->storage_path, PATHINFO_EXTENSION)) ?: 'jpg';
            $customer = $byReff[$row->reff_id_pelanggan];
            $file = ModuleFileName::photo($row->module_name, $row->photo_field_name, (string) $customer->nama_pelanggan, (string) $customer->reff_id_pelanggan, $ext);
            $items[] = $this->item($customer, $labels[$key], 100 + $sort, $ext, $disk->get($row->storage_path), $file);
        }

        return $items;
    }

    private function item(CalonPelanggan $customer, string $group, int $sort, string $ext, string $content, string $file): array
    {
        // Same folder name as on Google Drive (DriveConnection::customerFolder): ddmmyy_Nama_Reff,
        // with the latest CGP approval of the customer's approved modules.
        $approvedAt = collect(self::approvedModules($customer))
            ->map(fn (string $module) => ['sk' => $customer->skData, 'sr' => $customer->srData, 'gas_in' => $customer->gasInData][$module]?->cgp_approved_at)
            ->filter()->max();
        $person = DriveConnection::customerFolder((string) $customer->nama_pelanggan, (string) $customer->reff_id_pelanggan, $approvedAt);

        // file: ModuleFileName (BA_SK_Nama_Reff.pdf), the name of the file inside its folder.
        return ['reff' => $customer->reff_id_pelanggan, 'person' => $person, 'group' => $this->safe($group), 'sort' => $sort, 'ext' => $ext, 'content' => $content, 'file' => $file];
    }

    /** @return array<string, string> path inside the ZIP => content */
    private function separateFiles(array $items, string $layout): array
    {
        $files = [];
        foreach ($items as $item) {
            $name = ($layout === 'customer' ? $item['person'] : $item['group']).'/'.$item['file'];
            $files[$this->unique($files, $name)] = $item['content'];
        }

        return $files;
    }

    /** One PDF per customer or per kind; images become pages with a caption. */
    private function mergedFiles(array $items, string $layout): array
    {
        $pdfs = [];
        foreach ($items as $item) {
            $key = $layout === 'customer' ? $item['person'] : $item['group'];
            $pdf = $pdfs[$key] ??= new Fpdi;
            try {
                $item['ext'] === 'pdf' ? $this->appendPdf($pdf, $item['content']) : $this->appendImage($pdf, $item);
            } catch (\Throwable $e) {
                Log::warning('File could not be merged', ['reff_id' => $item['reff'], 'group' => $item['group'], 'error' => $e->getMessage()]);
            }
        }

        $files = [];
        foreach ($pdfs as $key => $pdf) {
            if ($pdf->PageNo() > 0) {
                $files["{$key}.pdf"] = $pdf->Output('S');
            }
        }

        return $files;
    }

    private function appendPdf(Fpdi $pdf, string $content): void
    {
        $pages = $pdf->setSourceFile(StreamReader::createByString($content));
        for ($page = 1; $page <= $pages; $page++) {
            $template = $pdf->importPage($page);
            $size = $pdf->getTemplateSize($template);
            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $pdf->useTemplate($template);
        }
    }

    /** A4 page: caption on top, the photo fitted below (converted to JPEG: FPDF reads no WEBP or PNG alpha). */
    private function appendImage(Fpdi $pdf, array $item): void
    {
        $image = @imagecreatefromstring($item['content']);
        if (! $image) {
            throw new \RuntimeException('Gambar tidak bisa dibaca.');
        }
        $width = imagesx($image);
        $height = imagesy($image);
        $jpeg = imagecreatetruecolor($width, $height);
        imagefill($jpeg, 0, 0, imagecolorallocate($jpeg, 255, 255, 255));
        imagecopy($jpeg, $image, 0, 0, 0, 0, $width, $height);
        $path = $this->tempPath('img.jpg');
        imagejpeg($jpeg, $path, 85);

        try {
            $pdf->AddPage('P', 'A4');
            $pdf->SetFont('Helvetica', 'B', 11);
            $caption = iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', "{$item['person']} - {$item['group']}") ?: $item['reff'];
            $pdf->Cell(0, 8, $caption, 0, 1);
            $maxW = 190;
            $maxH = 260;
            $scale = min($maxW / $width, $maxH / $height);
            $w = $width * $scale;
            $h = $height * $scale;
            $pdf->Image($path, 10 + ($maxW - $w) / 2, 22, $w, $h, 'JPG');
        } finally {
            @unlink($path);
        }
    }

    private function excelOf(Collection $customers): string
    {
        $book = $this->excel->newBook();
        $this->excel->addSheet($book, 'Data Pelanggan', CustomerSheet::headings(),
            $customers->map(fn (CalonPelanggan $c) => CustomerSheet::row($c)), CustomerSheet::textIndexes());
        $path = $this->tempPath('data.xlsx');
        (new Xlsx($book))->save($path);
        $content = (string) file_get_contents($path);
        @unlink($path);

        return $content;
    }

    /** "a.jpg" → "a (2).jpg" when the name is taken (a customer with two files of one kind). */
    private function unique(array $files, string $name): string
    {
        $candidate = $name;
        for ($n = 2; isset($files[$candidate]); $n++) {
            $candidate = preg_replace('/(\.[^.\/]+)$/', " ({$n})$1", $name);
        }

        return $candidate;
    }

    private function safe(string $name): string
    {
        return trim(preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/', ' ', $name)) ?: 'tanpa_nama';
    }

    /** @param  array<string, string>  $files */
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

        return $dir.'/'.uniqid('', true).'_'.$filename;
    }
}
