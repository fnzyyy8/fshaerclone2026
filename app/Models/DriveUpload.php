<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One file sent (or to be sent) to a stakeholder Drive (DriveSyncService). */
class DriveUpload extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    /** reff_id_pelanggan of the data spreadsheet row (not a customer). */
    public const SHEET_REFF = '-';

    protected $fillable = [
        'drive_connection_id', 'reff_id_pelanggan', 'module', 'item_key', 'file_name',
        'status', 'drive_file_id', 'error', 'attempts', 'sent_at',
    ];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(DriveConnection::class, 'drive_connection_id');
    }
}
