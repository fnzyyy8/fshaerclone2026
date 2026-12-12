<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Storage a project uses (see App\Services\ProjectStorageService).
 *
 * @property int $project_id
 * @property int $file_bytes
 * @property int $file_count
 * @property int $db_bytes
 * @property int $total_bytes
 * @property array<string, int>|null $breakdown
 * @property Carbon $measured_at
 */
class ProjectStorageUsage extends Model
{
    protected $primaryKey = 'project_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['project_id', 'file_bytes', 'file_count', 'db_bytes', 'total_bytes', 'breakdown', 'measured_at'];

    protected $casts = [
        'breakdown' => 'array',
        'measured_at' => 'datetime',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
