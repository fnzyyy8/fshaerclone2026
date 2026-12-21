<?php

namespace App\Services;

use App\Jobs\BuildBaTemplateFieldsJob;
use App\Models\BaSignature;
use App\Models\BaTemplate;
use App\Models\CalonPelanggan;
use App\Models\GasInData;
use App\Models\Project;
use App\Models\ProjectConversionItem;
use App\Models\ProjectSpk;
use App\Models\SkConversionValue;
use App\Models\SkData;
use App\Models\SrData;
use App\Models\User;
use App\Support\BaTemplates\BaPlaceholders;
use App\Support\BaTemplates\DocxImage;
use App\Support\BaTemplates\DocxPlaceholderDocument;
use App\Support\BaTemplates\PdfFieldLocator;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * BA templates per SPK: upload (.docx → PDF once via Gotenberg), preview with sample data,
 * and delete while no work of that module exists in the project yet.
 */
class BaTemplateService
{
    private const DIR = 'ba-templates';

    /** Placeholders filled with a signature picture, and the signer role of each. */
    private const SIGNATURE_IMAGES = [
        'ttd.pelanggan' => BaSignature::ROLE_PELANGGAN,
        'ttd.petugas' => BaSignature::ROLE_PETUGAS,
        'ttd.cgp' => BaSignature::ROLE_CGP,
    ];

    public function __construct(private readonly GotenbergService $gotenberg) {}

    /**
     * Stores the docx and its PDF as the template of this SPK + BA type. An existing
     * template is replaced and its files are deleted once the new one is saved.
     *
     * @throws ValidationException when the file is not a usable template
     */
    public function upload(ProjectSpk $spk, string $baType, UploadedFile $file, User $user): BaTemplate
    {
        $tmp = $file->getRealPath();
        $this->assertDocx($tmp);

        $placeholders = DocxPlaceholderDocument::placeholders($tmp);
        $conversionKodes = ProjectConversionItem::where('project_id', $spk->project_id)->pluck('kode')->all();
        $unknown = BaPlaceholders::unknown($placeholders, $conversionKodes);
        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'file' => 'Penanda tidak dikenal: '.implode(', ', array_map(fn ($p) => '{{'.$p.'}}', $unknown))
                    .'. Gunakan {{tabel.kolom}} sesuai database, atau {{konversi.kode}} sesuai daftar Alat Konversi proyek.',
            ]);
        }

        $base = sprintf('%s/%d/%d/%s_%s', self::DIR, $spk->project_id, $spk->id, $baType, Str::random(8));
        $docxPath = "{$base}.docx";
        $pdfPath = "{$base}.pdf";

        $this->ensureDir($docxPath);
        if (! copy($tmp, storage_path('app/'.$docxPath))) {
            throw new RuntimeException('File template gagal disimpan.');
        }

        try {
            file_put_contents(storage_path('app/'.$pdfPath), $this->gotenberg->docxToPdf(storage_path('app/'.$docxPath)));
        } catch (Throwable $e) {
            @unlink(storage_path('app/'.$docxPath));
            report($e);
            throw ValidationException::withMessages(['file' => 'File Word gagal diubah ke PDF. Coba lagi, atau periksa isi filenya.']);
        }

        $old = $spk->baTemplates()->where('ba_type', $baType)->first();

        $template = DB::transaction(function () use ($spk, $baType, $old, $docxPath, $pdfPath, $file, $placeholders, $user) {
            // Row only: the old files stay until the new row is saved.
            $old && BaTemplate::whereKey($old->id)->delete();

            return $spk->baTemplates()->create([
                'ba_type' => $baType,
                'docx_path' => $docxPath,
                'pdf_path' => $pdfPath,
                'original_name' => $file->getClientOriginalName(),
                'size' => $file->getSize(),
                'sha256' => hash_file('sha256', storage_path('app/'.$docxPath)),
                'placeholders' => $placeholders,
                'uploaded_by' => $user->id,
            ]);
        });

        $old?->deleteFiles();
        // On the queue: a slow or fatal second conversion must not fail the upload.
        BuildBaTemplateFieldsJob::dispatch($template->id);

        return $template;
    }

    /**
     * Makes the base PDF of the offline preview on the phone (placeholders as white markers,
     * so the layout stays) and records where each placeholder sits (ba_templates.fields).
     * A failure is reported and leaves fields empty: the template itself stays usable.
     */
    public function buildFields(BaTemplate $template): bool
    {
        $markersDocx = tempnam(sys_get_temp_dir(), 'bam').'.docx';
        $basePath = preg_replace('/\.pdf$/', '_base.pdf', $template->pdf_path);
        try {
            $markers = DocxPlaceholderDocument::fillMarkers(storage_path('app/'.$template->docx_path), $markersDocx);
            $pdf = $this->gotenberg->docxToPdf($markersDocx);
            $fields = PdfFieldLocator::locate($pdf, $markers);
            if ($markers !== [] && $fields === []) {
                throw new RuntimeException('Posisi penanda tidak ditemukan di PDF.');
            }

            $this->ensureDir($basePath);
            file_put_contents(storage_path('app/'.$basePath), $pdf);
            $template->forceFill(['base_pdf_path' => $basePath, 'fields' => $fields])->save();

            return true;
        } catch (Throwable $e) {
            report($e);
            $template->forceFill(['base_pdf_path' => null, 'fields' => null])->save();

            return false;
        } finally {
            @unlink($markersDocx);
        }
    }

    /**
     * The template as PDF bytes, filled with sample customer data but the project's own data
     * ({{projects.*}}, e.g. area and the first SPK's number). Made on each request, so a
     * change on the project page shows at once.
     */
    public function previewPdf(BaTemplate $template): string
    {
        $project = $template->spk()->with('project')->first()?->project;

        $filled = tempnam(sys_get_temp_dir(), 'ba').'.docx';
        try {
            DocxPlaceholderDocument::fill(
                storage_path('app/'.$template->docx_path),
                $filled,
                function (string $placeholder) use ($project) {
                    if (! str_starts_with($placeholder, 'projects.')) {
                        return BaPlaceholders::sample($placeholder);
                    }
                    [$key, $format] = array_pad(explode('|', $placeholder, 2), 2, null);

                    return BaPlaceholders::format($this->projectValue($project, substr($key, 9)), $format) ?: '-';
                },
            );

            return $this->gotenberg->docxToPdf($filled);
        } finally {
            @unlink($filled);
        }
    }

    /**
     * A project column as printed on a BA. nomor_spk is always the first SPK's number (the
     * BA carries the first SPK), falling back to the number on the project itself.
     */
    private function projectValue(?Project $project, string $column): mixed
    {
        if ($project === null) {
            return null;
        }
        if ($column === 'nomor_spk') {
            $first = ProjectSpk::where('project_id', $project->id)->orderBy('urutan')->orderBy('id')->value('nomor_spk');

            return $first ?: $project->nomor_spk;
        }

        return $project->getAttribute($column);
    }

    /**
     * True while no customer of the project has data in the BA's module yet,
     * e.g. no SK record for BA SK.
     */
    public function canDelete(Project $project, string $baType): bool
    {
        $model = match (BaSignature::registry()[$baType]['module'] ?? null) {
            'sk' => SkData::class,
            'sr' => SrData::class,
            'gas_in' => GasInData::class,
            default => null,
        };

        return $model === null
            || ! $model::withTrashed()->whereHas('calonPelanggan', fn ($q) => $q->where('project_id', $project->id))->exists();
    }

    /**
     * Template used for a customer's BA: the one of the first SPK of the customer's project
     * (the BA always carries the first SPK). Null when it has not been uploaded yet.
     */
    public function templateFor(CalonPelanggan $customer, string $baType): ?BaTemplate
    {
        if (! $customer->project_id) {
            return null;
        }
        $spk = ProjectSpk::where('project_id', $customer->project_id)->orderBy('urutan')->orderBy('id')->first();

        return $spk?->baTemplates()->where('ba_type', $baType)->first();
    }

    /** Shown when the BA is opened without a template, e.g. "Template BA SK belum diupload ...". */
    public function missingMessage(CalonPelanggan $customer, string $baType): string
    {
        $label = BaSignature::shortLabelFor($baType);
        $project = $customer->project?->nama_proyek;

        return $project
            ? "Template {$label} untuk proyek {$project} belum diupload. Minta Super Admin mengupload template Word di halaman detail proyek."
            : "Pelanggan ini belum terhubung ke proyek, jadi template {$label} belum bisa dipakai.";
    }

    /**
     * The customer's BA as PDF bytes: the template filled with the customer's data and the
     * signatures given so far (an unsigned spot stays empty). A placeholder without data prints
     * "-" and is added to $empty (e.g. ["calon_pelanggan.email"]); signatures are not.
     *
     * @param  list<string>|null  $empty
     */
    public function render(BaTemplate $template, CalonPelanggan $customer, ?array &$empty = null): string
    {
        $empty = [];
        $record = $this->recordFor($template, $customer);

        $filled = tempnam(sys_get_temp_dir(), 'ba').'.docx';
        try {
            DocxPlaceholderDocument::fill(
                storage_path('app/'.$template->docx_path),
                $filled,
                function (string $placeholder) use ($customer, $template, $record, &$empty) {
                    $value = $this->valueFor($placeholder, $customer, $template->ba_type, $record);
                    // A conversion appliance not filled on the SK is no missing data.
                    if ($value === '' && str_starts_with($placeholder, BaPlaceholders::CONVERSION.'.')) {
                        return '-';
                    }
                    if ($value === '' && ! str_starts_with($placeholder, 'ttd.')) {
                        $empty[] = explode('|', $placeholder, 2)[0];

                        return '-';
                    }

                    return $value;
                },
            );
            $empty = array_values(array_unique($empty));

            return $this->gotenberg->docxToPdf($filled);
        } finally {
            @unlink($filled);
        }
    }

    /**
     * The values of the template's placeholders for this customer, unformatted (dates as
     * Y-m-d, missing as ''), keyed without the format: what the phone needs to fill the
     * offline preview the same way render() does. The signature pictures are left out.
     *
     * @return array<string, string>
     */
    public function rawValues(BaTemplate $template, CalonPelanggan $customer): array
    {
        $record = $this->recordFor($template, $customer);
        $values = [];
        foreach ($template->placeholders ?? [] as $placeholder) {
            $key = explode('|', $placeholder, 2)[0];
            if (isset(self::SIGNATURE_IMAGES[$key]) || array_key_exists($key, $values)) {
                continue;
            }
            $value = $this->sourceValue($key, $customer, $template->ba_type, $record);
            $values[$key] = match (true) {
                // As render() prints an appliance not filled.
                $value === null && str_starts_with($key, BaPlaceholders::CONVERSION.'.') => '-',
                $value instanceof CarbonInterface => $value->format('Y-m-d'),
                $value === null => '',
                default => (string) $value,
            };
        }

        return $values;
    }

    /**
     * Whether the customer's BA template asks for the CGP signature ({{ttd.cgp}}): then the
     * CGP reviewer's profile signature is put on the BA when they approve it (BaReviewService).
     */
    public function needsCgpSignature(CalonPelanggan $customer, string $baType): bool
    {
        $placeholders = $this->templateFor($customer, $baType)?->placeholders ?? [];

        return collect($placeholders)->contains(fn (string $p) => explode('|', $p, 2)[0] === 'ttd.cgp');
    }

    /** The SK / SR / Gas In record of the template's module, with the relations used. */
    private function recordFor(BaTemplate $template, CalonPelanggan $customer): ?object
    {
        $customer->loadMissing(['project', 'skData.createdBy', 'srData.createdBy', 'gasInData.createdBy']);

        return match (BaSignature::registry()[$template->ba_type]['module'] ?? null) {
            'sk' => $customer->skData,
            'sr' => $customer->srData,
            'gas_in' => $customer->gasInData,
            default => null,
        };
    }

    /** The value of one placeholder for this customer; see BaPlaceholders for the names. */
    private function valueFor(string $placeholder, CalonPelanggan $customer, string $baType, ?object $record): string|DocxImage
    {
        [$key, $format] = array_pad(explode('|', $placeholder, 2), 2, null);

        if (isset(self::SIGNATURE_IMAGES[$key])) {
            $signature = $this->signature($customer, $baType, self::SIGNATURE_IMAGES[$key]);

            return $signature?->fileExists() ? new DocxImage($signature->getAbsolutePath()) : '';
        }
        $value = $this->sourceValue($key, $customer, $baType, $record);

        return str_starts_with($key, 'ttd.nama_') ? (string) $value : BaPlaceholders::format($value, $format);
    }

    /**
     * The stored value behind a placeholder key (no format, no signature pictures): a column
     * of the customer, its module data, the project or the officer of the BA's module.
     */
    private function sourceValue(string $key, CalonPelanggan $customer, string $baType, ?object $record): mixed
    {
        [$table, $column] = explode('.', $key, 2);

        if ($key === 'ttd.nama_pelanggan') {
            return $this->signature($customer, $baType, BaSignature::ROLE_PELANGGAN)?->signer_name ?: $customer->nama_pelanggan;
        }
        if ($key === 'ttd.nama_cgp') {
            // Empty until the CGP approves the BA.
            return $this->signature($customer, $baType, BaSignature::ROLE_CGP)?->signer_name;
        }
        if ($table === 'projects') {
            return $this->projectValue($customer->project, $column);
        }
        if ($table === BaPlaceholders::CONVERSION) {
            return $this->conversionValue($customer, $column);
        }

        $source = match ($table) {
            'calon_pelanggan' => $customer,
            'sk_data' => $customer->skData,
            'sr_data' => $customer->srData,
            'gas_in_data' => $customer->gasInData,
            // The officer who entered the module data of this BA.
            'users' => $record?->createdBy,
            default => null,
        };

        return $source?->getAttribute($column);
    }

    // Count of a conversion appliance on the customer's SK; null when not filled.
    private function conversionValue(CalonPelanggan $customer, string $kode): ?int
    {
        $sk = $customer->skData;
        if (! $sk) {
            return null;
        }

        return SkConversionValue::where('sk_data_id', $sk->id)
            ->whereHas('item', fn ($q) => $q->where('kode', $kode)->where('project_id', $customer->project_id))
            ->value('jumlah');
    }

    private function signature(CalonPelanggan $customer, string $baType, string $role): ?BaSignature
    {
        return BaSignature::where('reff_id_pelanggan', $customer->reff_id_pelanggan)
            ->where('ba_type', $baType)
            ->where('signer_role', $role)
            ->first();
    }

    /** Removes the template with its files. */
    public function delete(BaTemplate $template): void
    {
        $template->delete();
    }

    /** @throws ValidationException */
    private function assertDocx(string $path): void
    {
        $zip = new ZipArchive;
        $ok = $zip->open($path) === true && $zip->locateName('word/document.xml') !== false;
        if ($ok) {
            $zip->close();
        }
        if (! $ok) {
            throw ValidationException::withMessages(['file' => 'File bukan dokumen Word (.docx) yang valid.']);
        }
    }

    private function ensureDir(string $relativePath): void
    {
        $dir = dirname(storage_path('app/'.$relativePath));
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
    }
}
