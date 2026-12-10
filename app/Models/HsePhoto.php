<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HsePhoto extends Model
{
    protected $fillable = [
        'daily_report_id',
        'photo_category',
        'photo_url',
        'storage_path',
        'storage_disk',
        'keterangan',
        'uploaded_by',
    ];

    public function dailyReport(): BelongsTo
    {
        return $this->belongsTo(HseDailyReport::class, 'daily_report_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function getCategoryLabel(): string
    {
        return match ($this->photo_category) {
            'pekerjaan' => 'Pekerjaan',
            'tbm' => 'Toolbox Meeting',
            'kondisi_site' => 'Kondisi Site',
            'apd' => 'APD',
            'housekeeping' => 'Housekeeping',
            'incident' => 'Incident',
            default => 'Lainnya',
        };
    }

    /**
     * Get the image URL for displaying in browser
     */
    public function getImageUrlAttribute(): string
    {
        return (string) $this->photo_url;
    }

    /**
     * Get thumbnail URL for smaller previews
     */
    public function getThumbnailUrlAttribute(): string
    {
        return (string) $this->photo_url;
    }
}
