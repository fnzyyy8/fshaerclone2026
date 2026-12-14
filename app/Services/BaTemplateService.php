<?php

namespace App\Services;

use App\Models\BaSignature;
use App\Models\BaTemplate;
use App\Models\CalonPelanggan;
use App\Models\GasInData;
use App\Models\Project;
use App\Models\ProjectSpk;
use App\Models\SkData;
use App\Models\SrData;
use App\Models\User;
use App\Support\BaTemplates\BaPlaceholders;
use App\Support\BaTemplates\DocxImage;
use App\Support\BaTemplates\DocxPlaceholderDocument;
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
        $unknown = BaPlaceholders::unknown($placeholders);
        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'file' => 'Penanda tidak dikenal: '.implode(', ', array_map(fn ($p) => '{{'.$p.'}}', $unknown))
                    .'. Gunakan {{tabel.kolom}} sesuai database.',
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

        return $template;
    }

    /** Absolute path of the template filled with sample data (made once, then reused). */
    public function previewPdf(BaTemplate $template): string
    {
        $preview = storage_path('app/'.$template->previewPath());
        if (is_file($preview)) {
            return $preview;
        }

        $filled = storage_path('app/'.preg_replace('/\.docx$/', '_preview.docx', $template->docx_path));
        DocxPlaceholderDocument::fill(storage_path('app/'.$template->docx_path), $filled, fn (string $p) => BaPlaceholders::sample($p));

        try {
            file_put_contents($preview, $this->gotenberg->docxToPdf($filled));
        } finally {
            @unlink($filled);
        }

        return $preview;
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
        $customer->loadMissing(['project', 'skData.createdBy', 'srData.createdBy', 'gasInData.createdBy']);
        $module = BaSignature::registry()[$template->ba_type]['module'] ?? null;
        $record = match ($module) {
            'sk' => $customer->skData,
            'sr' => $customer->srData,
            'gas_in' => $customer->gasInData,
            default => null,
        };

        $filled = tempnam(sys_get_temp_dir(), 'ba').'.docx';
        try {
            DocxPlaceholderDocument::fill(
                storage_path('app/'.$template->docx_path),
                $filled,
                function (string $placeholder) use ($customer, $template, $record, &$empty) {
                    $value = $this->valueFor($placeholder, $customer, $template->ba_type, $record);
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

    /** The value of one placeholder for this customer; see BaPlaceholders for the names. */
    private function valueFor(string $placeholder, CalonPelanggan $customer, string $baType, ?object $record): string|DocxImage
    {
        [$key, $format] = array_pad(explode('|', $placeholder, 2), 2, null);
        [$table, $column] = explode('.', $key, 2);

        if ($table === 'ttd') {
            $role = $column === 'petugas' ? BaSignature::ROLE_PETUGAS : BaSignature::ROLE_PELANGGAN;
            $signature = BaSignature::where('reff_id_pelanggan', $customer->reff_id_pelanggan)
                ->where('ba_type', $baType)
                ->where('signer_role', $role)
                ->first();
            if ($column === 'nama_pelanggan') {
                return (string) ($signature?->signer_name ?: $customer->nama_pelanggan);
            }

            return $signature?->fileExists() ? new DocxImage($signature->getAbsolutePath()) : '';
        }

        $source = match ($table) {
            'calon_pelanggan' => $customer,
            'projects' => $customer->project,
            'sk_data' => $customer->skData,
            'sr_data' => $customer->srData,
            'gas_in_data' => $customer->gasInData,
            // The officer who entered the module data of this BA.
            'users' => $record?->createdBy,
            default => null,
        };

        return BaPlaceholders::format($source?->getAttribute($column), $format);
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
