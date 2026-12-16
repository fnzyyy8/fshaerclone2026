<?php

namespace App\Models;

use App\Events\CustomersChanged;
use App\Services\BaSignatureService;
use App\Services\CustomerProgressService;
use App\Support\ProjectScope;
use App\Support\Realtime;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Class CalonPelanggan
 *
 * @property string $reff_id_pelanggan
 * @property string $nama_pelanggan
 * @property string $alamat
 * @property string $no_telepon
 * @property string|null $no_bagi
 * @property string|null $email
 * @property string|null $kelurahan
 * @property string|null $padukuhan
 * @property string|null $rt
 * @property string|null $rw
 * @property string $status
 * @property string $progress_status
 * @property string|null $jenis_pelanggan
 * @property string|null $keterangan
 * @property Carbon|null $tanggal_registrasi
 * @property Carbon|null $validated_at
 * @property int|null $validated_by
 * @property string|null $validation_notes
 * @property Carbon|null $last_login
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read SkData|null $skData
 * @property-read SrData|null $srData
 * @property-read GasInData|null $gasInData
 * @property-read Collection|PhotoApproval[] $photoApprovals
 * @property-read Collection|AuditLog[] $auditLogs
 * @property-read User|null $validatedBy
 * @property-read string $display_reff_id
 */
class CalonPelanggan extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        parent::booted();

        static::addGlobalScope('project', function (Builder $builder) {
            if (ProjectScope::shouldRestrict()) {
                $ids = ProjectScope::allowedProjectIds();
                if (empty($ids)) {
                    $builder->whereRaw('1 = 0');
                } else {
                    $builder->whereIn($builder->qualifyColumn('project_id'), $ids);
                }
            }
        });

        static::deleting(function (CalonPelanggan $customer) {
            if ($customer->reff_id_pelanggan) {
                app(BaSignatureService::class)
                    ->deleteAllForCustomer($customer->reff_id_pelanggan);
            }
        });

        // Realtime: open customer lists reload (see App\Events\CustomersChanged).
        // `saved` also fires when save() changed nothing, so skip those.
        static::created(fn (CalonPelanggan $customer) => static::broadcastChange($customer->reff_id_pelanggan, 'created'));
        static::updated(fn (CalonPelanggan $customer) => static::broadcastChange($customer->reff_id_pelanggan, 'updated'));
        static::deleted(fn (CalonPelanggan $customer) => static::broadcastChange($customer->reff_id_pelanggan, 'deleted'));
    }

    /** True while broadcastingOnce() runs: the per-row broadcasts are held back. */
    private static bool $realtimeHeld = false;

    private static function broadcastChange(string $reffId, string $action): void
    {
        if (! static::$realtimeHeld) {
            Realtime::send(fn () => CustomersChanged::dispatch($reffId, $action));
        }
    }

    /**
     * Bulk saves (Excel imports): one CustomersChanged at the end instead of one per row.
     * The queue sends events one by one, more than a second apart, so hundreds of them
     * kept the open lists reloading for minutes.
     *
     * @template T
     *
     * @param  callable(): T  $save
     * @return T
     */
    public static function broadcastingOnce(callable $save): mixed
    {
        if (static::$realtimeHeld) {
            return $save();
        }

        static::$realtimeHeld = true;
        try {
            $result = $save();
        } finally {
            static::$realtimeHeld = false;
        }
        Realtime::send(fn () => CustomersChanged::dispatch('', 'bulk'));

        return $result;
    }

    protected $table = 'calon_pelanggan';

    protected $primaryKey = 'reff_id_pelanggan';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'tanggal_registrasi' => 'datetime',
        'validated_at' => 'datetime',
        'last_login' => 'datetime',
        'coordinate_updated_at' => 'datetime',
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
        'progress_percentage' => 'decimal:2',    // 0.00 to 100.00 (incremental based on CGP-approved photos)
        'status' => 'string',        // pending | lanjut | in_progress | batal
        'progress_status' => 'string',        // validasi | sk | sr | gas_in | done | batal
    ];

    /* =========================
     * RELATIONS (1:1 per modul)
     * ========================= */
    public function skData(): HasOne
    {
        return $this->hasOne(SkData::class, 'reff_id_pelanggan', 'reff_id_pelanggan');
    }

    public function srData(): HasOne
    {
        return $this->hasOne(SrData::class, 'reff_id_pelanggan', 'reff_id_pelanggan');
    }

    public function gasInData(): HasOne
    {
        return $this->hasOne(GasInData::class, 'reff_id_pelanggan', 'reff_id_pelanggan');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function baSignatures(): HasMany
    {
        return $this->hasMany(BaSignature::class, 'reff_id_pelanggan', 'reff_id_pelanggan');
    }

    public function baReviews(): HasMany
    {
        return $this->hasMany(BaReview::class, 'reff_id_pelanggan', 'reff_id_pelanggan');
    }

    public function getBaSignature(string $baType, string $signerRole = BaSignature::ROLE_PELANGGAN): ?BaSignature
    {
        if ($this->relationLoaded('baSignatures')) {
            return $this->baSignatures
                ->first(fn (BaSignature $s) => $s->ba_type === $baType && $s->signer_role === $signerRole);
        }

        return $this->baSignatures()
            ->where('ba_type', $baType)
            ->where('signer_role', $signerRole)
            ->first();
    }

    public function hasBaSignature(string $baType, string $signerRole = BaSignature::ROLE_PELANGGAN): bool
    {
        $sig = $this->getBaSignature($baType, $signerRole);

        return $sig !== null && $sig->fileExists();
    }

    public function photoApprovals(): HasMany
    {
        return $this->hasMany(PhotoApproval::class, 'reff_id_pelanggan', 'reff_id_pelanggan');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'reff_id_pelanggan', 'reff_id_pelanggan');
    }

    public function validatedBy()
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    public function getRouteKeyName()
    {
        return 'reff_id_pelanggan';
    }

    /* =========================
     * SCOPES
     * ========================= */
    public function scopeSearch($q, ?string $term)
    {
        if (! $term) {
            return $q;
        }

        return $q->where(function ($qq) use ($term) {
            $qq->where('nama_pelanggan', 'like', "%{$term}%")
                ->orWhere('reff_id_pelanggan', 'like', "%{$term}%")
                ->orWhere('alamat', 'like', "%{$term}%")
                ->orWhere('no_telepon', 'like', "%{$term}%");
        });
    }

    /**
     * Scope to exclude cancelled customers
     */
    public function scopeActive($query)
    {
        return $query
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'batal'))
            ->where(fn ($q) => $q->whereNull('progress_status')->orWhere('progress_status', '!=', 'batal'));
    }

    /**
     * Scope to get customers with coordinates
     */
    public function scopeWithCoordinates($query)
    {
        return $query->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->where('latitude', '!=', 0)
            ->where('longitude', '!=', 0);
    }

    /**
     * Check if customer is cancelled
     */
    public function isCancelled(): bool
    {
        return $this->status === 'batal' || $this->progress_status === 'batal';
    }

    /**
     * Check if customer can proceed to next module
     */
    public function canProceedToModule(string $module): bool
    {
        if ($this->isCancelled()) {
            return false;
        }

        // In Parallel Workflow, allow access to standard modules
        // Validation (isValidated) is already checked before this method in middleware
        return in_array(strtolower($module), ['sk', 'sr', 'gas_in', 'gasin']);
    }

    /**
     * Check if customer has coordinates
     */
    public function hasCoordinates(): bool
    {
        return ! is_null($this->latitude) && ! is_null($this->longitude)
            && $this->latitude != 0 && $this->longitude != 0;
    }

    /**
     * Get coordinates array
     */
    public function getCoordinates(): ?array
    {
        if (! $this->hasCoordinates()) {
            return null;
        }

        return [
            'lat' => (float) $this->latitude,
            'lng' => (float) $this->longitude,
        ];
    }

    /**
     * Set coordinates
     */
    public function setCoordinates(float $lat, float $lng, string $source = 'manual'): void
    {
        $this->update([
            'latitude' => $lat,
            'longitude' => $lng,
            'coordinate_source' => $source,
            'coordinate_updated_at' => now(),
        ]);
    }

    /**
     * Get marker info for maps
     */
    public function getMarkerInfo(): array
    {
        return [
            'id' => $this->reff_id_pelanggan,
            'reff_id' => $this->display_reff_id,
            'title' => $this->nama_pelanggan,
            'alamat' => $this->alamat,
            'kelurahan' => $this->kelurahan,
            'padukuhan' => $this->padukuhan,
            'status' => $this->status,
            'progress_status' => $this->progress_status,
            'progress_percentage' => $this->getProgressPercentage(),
            'coordinates' => $this->getCoordinates(),
            'tanggal_registrasi' => $this->tanggal_registrasi?->format('Y-m-d'),
        ];
    }

    /**
     * Location data for generated documents (Berita Acara), from alamat up to provinsi.
     *
     * Uses the values selected on the customer. Empty upper levels are filled
     * from the location hierarchy of the selected lower level first, and only
     * then from the application defaults (AppSetting::getLocationDefaults()).
     *
     * Returns the fields alamat, padukuhan, rt, rw, kelurahan, kecamatan,
     * kota_kabupaten, provinsi (null when unknown) plus two print-ready lines:
     *  - alamat_baris: "Jl. X, Padukuhan Y, RT 01/RW 02"
     *  - wilayah:      "Kel. A, Kec. B, Kota/Kab. C, Prov. D"
     *
     * @return array<string, string|null>
     */
    public function documentLocation(): array
    {
        $clean = static function ($value): ?string {
            $value = trim((string) ($value ?? ''));

            return $value === '' ? null : $value;
        };

        $location = [
            'alamat' => $clean($this->alamat),
            'padukuhan' => $clean($this->padukuhan),
            'rt' => $clean($this->rt),
            'rw' => $clean($this->rw),
            'kelurahan' => $clean($this->kelurahan),
            'kecamatan' => $clean($this->kecamatan),
            'kota_kabupaten' => $clean($this->kota_kabupaten) ?? $clean($this->getAttribute('kota')),
            'provinsi' => $clean($this->provinsi),
        ];

        $location = array_map($clean, LocationOption::fillMissingParents($location));

        $defaults = AppSetting::getLocationDefaults();
        foreach (['kecamatan', 'kota_kabupaten', 'provinsi'] as $level) {
            $location[$level] ??= $clean($defaults[$level] ?? null);
        }

        $rtRw = trim(implode('/', array_filter([
            $location['rt'] ? 'RT '.$location['rt'] : null,
            $location['rw'] ? 'RW '.$location['rw'] : null,
        ])));

        $location['alamat_baris'] = implode(', ', array_filter([
            $location['alamat'],
            $location['padukuhan'] ? 'Padukuhan '.$location['padukuhan'] : null,
            $rtRw ?: null,
        ]));

        $location['wilayah'] = implode(', ', array_filter([
            $location['kelurahan'] ? 'Kel. '.$location['kelurahan'] : null,
            $location['kecamatan'] ? 'Kec. '.$location['kecamatan'] : null,
            $location['kota_kabupaten'] ? 'Kota/Kab. '.$location['kota_kabupaten'] : null,
            $location['provinsi'] ? 'Prov. '.$location['provinsi'] : null,
        ]));

        return $location;
    }

    protected $fillable = [
        'reff_id_pelanggan',
        'project_id',
        'nama_pelanggan',
        'alamat',
        'no_telepon',
        'no_ktp',           // Added for Google Sheets sync
        'no_bagi',
        'email',
        'kelurahan',
        'kota_kabupaten',   // Added for Google Sheets sync
        'kecamatan',        // Added for Google Sheets sync
        'provinsi',         // Province field
        'padukuhan',
        'rt',
        'rw',
        'status',
        'progress_status',
        'jenis_pelanggan',
        'keterangan',
        'tanggal_registrasi',
        'validated_at',
        'validated_by',
        'validation_notes',
        'latitude',
        'longitude',
        'coordinate_source',
        'coordinate_updated_at',
    ];

    /* =========================
     * HELPERS — Progress & Dependency
     * ========================= */

    public function getProgressPercentage(): int
    {
        if ($this->status === 'batal') {
            return 0;
        }

        // Parallel Workflow Percentage Calculation
        $totalModules = 3; // SK, SR, Gas In
        $completed = 0;

        if ($this->skData && $this->skData->module_status === 'completed') {
            $completed++;
        }
        if ($this->srData && $this->srData->module_status === 'completed') {
            $completed++;
        }
        if ($this->gasInData && $this->gasInData->module_status === 'completed') {
            $completed++;
        }

        return (int) round(($completed / $totalModules) * 100);
    }

    public function getNextAvailableModule(): ?string
    {
        // In parallel workflow, "Next Available" is ambiguous.
        // We will return null to disable the single "Next" button in UI.
        // The UI will likely show individual buttons for each module.
        return null;
    }

    /**
     * Get URL for next available module
     */
    public function getNextModuleUrl(): ?string
    {
        $nextModule = $this->getNextAvailableModule();

        if (! $nextModule) {
            return null;
        }

        $moduleRoutes = [
            'sk' => '/sk/create',
            'sr' => '/sr/create',
            'gas_in' => '/gas-in/create',
        ];

        $baseUrl = $moduleRoutes[$nextModule] ?? null;

        return $baseUrl ? $baseUrl.'?reff_id='.$this->reff_id_pelanggan : null;
    }

    /**
     * Label for the customer's signature on documents:
     * "Pelanggan" once validated, otherwise (pending or rejected) "Calon Pelanggan".
     */
    public function customerSignatureLabel(): string
    {
        return in_array($this->status, ['pending', 'batal'], true) || ! $this->status
            ? 'Calon Pelanggan'
            : 'Pelanggan';
    }

    /**
     * Check if customer is validated
     */
    public function isValidated(): bool
    {
        return $this->status !== 'pending';
    }

    /**
     * Validate customer
     */
    public function validateCustomer(?int $userId = null, ?string $notes = null): bool
    {
        if ($this->status !== 'pending') {
            return false; // Already validated
        }

        $this->update([
            'status' => 'lanjut',
            'validated_at' => now(),
            'validated_by' => $userId,
            'validation_notes' => $notes,
        ]);

        // Validated: the next step is SK (progress_status validasi -> sk, its percentage).
        app(CustomerProgressService::class)->recalc($this->reff_id_pelanggan);

        return true;
    }

    /**
     * Reject customer validation
     */
    public function rejectValidation(?int $userId = null, ?string $notes = null): bool
    {
        $this->update([
            'status' => 'batal',
            'progress_status' => 'batal',
            'validated_at' => now(),
            'validated_by' => $userId,
            'validation_notes' => $notes,
        ]);

        return true;
    }

    /**
     * Get formatted display Reference ID (add 00 prefix for 6-digit numbers)
     */
    public function getDisplayReffIdAttribute(): string
    {
        if (! $this->reff_id_pelanggan) {
            return '';
        }

        $value = trim($this->reff_id_pelanggan);

        // Check if input is exactly 6 digits
        if (preg_match('/^\d{6}$/', $value)) {
            return '00'.$value;
        }

        return strtoupper($value);
    }

    /**
     * Static helper for formatting any reference ID
     */
    public static function formatReffId(?string $reffId): string
    {
        if (! $reffId) {
            return '';
        }

        $value = trim($reffId);

        // Check if input is exactly 6 digits
        if (preg_match('/^\d{6}$/', $value)) {
            return '00'.$value;
        }

        return strtoupper($value);
    }

    /**
     * Get marker color based on status
     */
    public function getMarkerColor(): string
    {
        return match ($this->status) {
            'pending' => '#3B82F6',      // blue
            'lanjut' => '#10B981',       // green
            'in_progress' => '#F59E0B',  // yellow
            'batal' => '#EF4444',        // red
            default => '#6B7280',        // gray
        };
    }

    /**
     * Get marker icon based on progress status
     */
    public function getMarkerIcon(): string
    {
        return match ($this->progress_status) {
            'validasi' => 'fa-user-check',
            'sk' => 'fa-wrench',
            'sr' => 'fa-home',
            'gas_in' => 'fa-fire',
            'done' => 'fa-check-circle',
            'batal' => 'fa-times-circle',
            default => 'fa-map-marker',
        };
    }
}
