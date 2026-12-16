<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * The PDF of a customer's document, frozen once all its signatures are in
 * (CustomerDocumentService). Its file lives on the local disk under ba-archives/.
 */
class BaArchive extends Model
{
    protected $fillable = ['reff_id_pelanggan', 'ba_type', 'path', 'size', 'empty_fields', 'ba_template_id'];

    protected $casts = ['empty_fields' => 'array'];

    protected static function booted(): void
    {
        static::deleted(fn (BaArchive $archive) => Storage::disk('local')->delete($archive->path));
    }

    public function content(): ?string
    {
        return Storage::disk('local')->exists($this->path) ? Storage::disk('local')->get($this->path) : null;
    }
}
