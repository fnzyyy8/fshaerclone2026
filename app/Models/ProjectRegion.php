<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectRegion extends Model
{
    protected $table = 'project_regions';

    protected $fillable = [
        'project_id',
        'provinsi',
        'kota_kabupaten',
        'kecamatan',
        'kelurahan',
        'padukuhan',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }
}
