<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A Berita Acara template (.docx + its PDF) of one SPK and BA type. See the
 * create_ba_templates_table migration and App\Services\BaTemplateService.
 */
class BaTemplate extends Model
{
    protected $fillable = [
        'project_spk_id',
        'ba_type',
        'docx_path',
        'pdf_path',
        'base_pdf_path',
        'original_name',
        'size',
        'sha256',
        'placeholders',
        'fields',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'placeholders' => 'array',
            'fields' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // The files go with the row (also when the SPK is removed from the project form).
        static::deleted(fn (BaTemplate $template) => $template->deleteFiles());
    }

    /** The docx, its PDF, the base PDF of the offline preview and the sample preview, from disk. */
    public function deleteFiles(): void
    {
        foreach (array_filter([$this->docx_path, $this->pdf_path, $this->base_pdf_path, $this->previewPath()]) as $path) {
            $absolute = storage_path('app/'.$path);
            if (is_file($absolute)) {
                @unlink($absolute);
            }
        }
    }

    public function spk(): BelongsTo
    {
        return $this->belongsTo(ProjectSpk::class, 'project_spk_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** Sample preview cached by earlier versions; still removed with the template. */
    public function previewPath(): string
    {
        return preg_replace('/\.pdf$/', '_preview.pdf', $this->pdf_path);
    }
}
