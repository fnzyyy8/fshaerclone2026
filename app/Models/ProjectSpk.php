<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectSpk extends Model
{
    protected $table = 'project_spks';

    protected $fillable = [
        'project_id',
        'judul_spk',
        'nomor_spk',
        'keterangan',
        'file_path',
        'original_name',
        'urutan',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function absolutePath(): ?string
    {
        if (! $this->file_path) {
            return null;
        }

        return storage_path('app/'.ltrim($this->file_path, '/'));
    }

    public function hasFile(): bool
    {
        $path = $this->absolutePath();

        return $path !== null && is_file($path);
    }
}
