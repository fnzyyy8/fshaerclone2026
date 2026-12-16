<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    protected static function booted(): void
    {
        // Delete the templates one by one so their files go too (the FK cascade skips model events).
        static::deleting(function (ProjectSpk $spk) {
            $spk->baTemplates()->get()->each->delete();
        });
    }

    public function baTemplates(): HasMany
    {
        return $this->hasMany(BaTemplate::class, 'project_spk_id');
    }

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
