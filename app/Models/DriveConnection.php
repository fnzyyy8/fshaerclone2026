<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A stakeholder's Google Drive, reached through an Apps Script Web App in their own account
 * (DriveConnectionService). Status:
 *   pending      – saved, waiting for the Web App URL (or for a test after a new token);
 *   active       – tested: the Web App answers with the token and runs as approved_email;
 *   disconnected – switched off by an admin; nothing is sent until it is connected again;
 *   error        – the last test failed (wrong token, other account, script removed, ...).
 */
class DriveConnection extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_DISCONNECTED = 'disconnected';

    public const STATUS_ERROR = 'error';

    /** What can be sent to a connection (key => label). */
    public const CONTENTS = [
        'documents' => 'Dokumen BA & Isometrik',
        'photos' => 'Foto Dokumentasi',
        'isometric' => 'Scan/Gambar Isometrik',
        'spreadsheet' => 'Spreadsheet Data Pelanggan',
    ];

    /**
     * Folders in the stakeholder's Drive (under folderName()): per module a folder per
     * customer "Nama_IdReff" with its documents and photos; the data spreadsheet in 04.
     * The spreadsheet holds the customer data only, without links to photos.
     */
    public const FOLDERS = [
        'sk' => '01. SK',
        'sr' => '02. SR',
        'gas_in' => '03. GasIn',
        'spreadsheet' => '04. Excel Calon Pelanggan',
    ];

    /** Folder of one customer inside a module folder: "151226_Budi Santoso_00442142" (date of the CGP approval). */
    public static function customerFolder(string $name, string $reff, ?CarbonInterface $date = null): string
    {
        $name = trim(preg_replace(['#[\\\\/:*?"<>|\x00-\x1F]+#', '/\s+/'], ' ', $name)) ?: 'Tanpa Nama';
        // ddmmyy of the module's CGP approval (WIB) in front, e.g. 151226_Budi Santoso_00442142.
        $prefix = $date ? $date->copy()->timezone('Asia/Jakarta')->format('dmy').'_' : '';

        return "{$prefix}{$name}_{$reff}";
    }

    protected $fillable = [
        'name', 'approved_email', 'token', 'webapp_url', 'contents', 'status', 'connected_email',
        'folder_url', 'connected_at', 'last_checked_at', 'last_error', 'created_by',
    ];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'contents' => 'array',
            'connected_at' => 'datetime',
            'last_checked_at' => 'datetime',
        ];
    }

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'drive_connection_project');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /** Root folder name the script creates in the stakeholder's Drive. */
    public function folderName(): string
    {
        return 'JARS - '.$this->name;
    }
}
