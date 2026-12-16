<?php

namespace App\Models;

use App\Services\BaSignatureService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

/**
 * Class GasInData
 *
 * @property int $id
 * @property string $reff_id_pelanggan
 * @property string $status
 * @property string|null $module_status
 * @property string|null $overall_photo_status
 * @property Carbon|null $tanggal_gas_in
 * @property string|null $notes
 * @property Carbon|null $tracer_approved_at
 * @property int|null $tracer_approved_by
 * @property string|null $tracer_notes
 * @property Carbon|null $cgp_approved_at
 * @property int|null $cgp_approved_by
 * @property string|null $cgp_notes
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read CalonPelanggan|null $calonPelanggan
 * @property-read User|null $createdBy
 * @property-read User|null $updatedBy
 * @property-read User|null $tracerApprovedBy
 * @property-read User|null $cgpApprovedBy
 * @property-read Collection|PhotoApproval[] $photoApprovals
 * @property-read Collection|FileStorage[] $files
 * @property-read Collection|AuditLog[] $auditLogs
 * @property-read string $status_badge
 */
class GasInData extends BaseModuleModel
{
    use SoftDeletes;

    protected static function booted(): void
    {
        parent::booted();

        static::deleted(function (GasInData $gasIn) {
            if ($gasIn->reff_id_pelanggan) {
                app(BaSignatureService::class)
                    ->deleteAllForCustomer($gasIn->reff_id_pelanggan, [BaSignature::BA_GAS_IN]);
            }
        });
    }

    public const STATUS_DRAFT = 'draft';

    public const STATUS_READY_FOR_TRACER = 'ready_for_tracer';

    public const STATUS_TRACER_APPROVED = 'tracer_approved';

    public const STATUS_TRACER_REJECTED = 'tracer_rejected';

    public const STATUS_CGP_APPROVED = 'cgp_approved';

    public const STATUS_CGP_REJECTED = 'cgp_rejected';

    public const STATUS_SCHEDULED = 'approved_scheduled';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELED = 'canceled';

    protected $table = 'gas_in_data';

    protected $fillable = [
        'reff_id_pelanggan',
        'status',
        'module_status',
        'overall_photo_status',
        'tanggal_gas_in',
        'awal_kalibrasi',
        'stand_meter_awal',
        'tekanan',
        'suhu',
        'notes',
        'tracer_approved_at',
        'tracer_approved_by',
        'tracer_notes',
        'cgp_approved_at',
        'cgp_approved_by',
        'cgp_notes',
        'created_by',
        'updated_by',
    ];

    protected $appends = ['status_badge'];

    /** Gas meter readings of the form (all optional), column => label. */
    public const METER_FIELDS = [
        'awal_kalibrasi' => 'Awal Kalibrasi',
        'stand_meter_awal' => 'Stand Meter Awal (m³)',
        'tekanan' => 'Tekanan (mbar)',
        'suhu' => 'Suhu (°C)',
    ];

    /**
     * Validation of the meter readings, shared by the web and API store / update.
     * awal_kalibrasi is a month and year: "YYYY-MM".
     *
     * @return array<string, list<string>>
     */
    public static function meterRules(): array
    {
        return [
            'awal_kalibrasi' => ['nullable', 'date_format:Y-m'],
            'stand_meter_awal' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'tekanan' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'suhu' => ['nullable', 'numeric', 'min:-50', 'max:150'],
        ];
    }

    /** @return array<string, string> */
    public static function meterMessages(): array
    {
        return ['awal_kalibrasi.date_format' => 'Awal kalibrasi harus berupa bulan dan tahun (YYYY-MM).'];
    }

    /** "Desember 2026" for the detail page; null when empty. */
    public function getAwalKalibrasiLabelAttribute(): ?string
    {
        return $this->awal_kalibrasi
            ? Carbon::createFromFormat('!Y-m', $this->awal_kalibrasi)->locale('id')->translatedFormat('F Y')
            : null;
    }

    public function getModuleName(): string
    {
        return 'gas_in';
    }

    public function getRequiredPhotos(): array
    {
        return ['foto_bubble_test', 'foto_regulator', 'foto_kompor_menyala'];
    }

    public function getCasts(): array
    {
        return array_merge(parent::getCasts(), [
            'tanggal_gas_in' => 'date',
        ]);
    }

    public function calonPelanggan()
    {
        return $this->belongsTo(CalonPelanggan::class, 'reff_id_pelanggan', 'reff_id_pelanggan');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function tracerApprovedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tracer_approved_by');
    }

    public function cgpApprovedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cgp_approved_by');
    }

    /**
     * Get SR data for this customer (to display MGRT info)
     */
    public function srData(): BelongsTo
    {
        return $this->belongsTo(SrData::class, 'reff_id_pelanggan', 'reff_id_pelanggan');
    }

    public function auditLogs()
    {
        return $this->morphMany(AuditLog::class, 'auditable');
    }

    public function files(): HasMany
    {
        return $this->hasMany(FileStorage::class, 'reff_id_pelanggan', 'reff_id_pelanggan');
    }

    public function photoApprovals(): HasMany
    {
        return $this->hasMany(PhotoApproval::class, 'reff_id_pelanggan', 'reff_id_pelanggan')
            ->where('module_name', 'gas_in');
    }

    public function scopeReadyForTracer($q)
    {
        return $q->where('status', self::STATUS_READY_FOR_TRACER);
    }

    public function getStatusBadgeAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT => 'secondary',
            self::STATUS_READY_FOR_TRACER => 'info',
            self::STATUS_TRACER_APPROVED => 'primary',
            self::STATUS_TRACER_REJECTED => 'danger',
            self::STATUS_CGP_APPROVED => 'success',
            self::STATUS_CGP_REJECTED => 'danger',
            self::STATUS_SCHEDULED => 'warning',
            self::STATUS_COMPLETED => 'success',
            self::STATUS_CANCELED => 'dark',
            default => 'secondary',
        };
    }

    public function isAllPhotosPassed(): bool
    {
        $module = strtoupper($this->getModuleName());
        $min = (int) config('aergas_photos.modules.'.$module.'.min_required_slots', 0);

        $passed = $this->photoApprovals()
            ->whereIn('photo_status', ['tracer_pending', 'tracer_approved', 'cgp_pending', 'cgp_approved'])
            ->count();

        return $passed >= $min;
    }

    public function canSubmit(): bool
    {
        return $this->status === self::STATUS_DRAFT
            && $this->isAllPhotosPassed();
    }

    public function canApproveTracer(): bool
    {
        return $this->status === self::STATUS_READY_FOR_TRACER;
    }

    public function canApproveCgp(): bool
    {
        return $this->status === self::STATUS_TRACER_APPROVED;
    }

    /**
     * Check if this Gas In data can be edited by current user
     */
    public function canEdit(): bool
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return false;
        }

        // Super admin dan admin selalu bisa edit (kecuali yang sudah completed)
        if ($user->hasAnyRole(['super_admin', 'admin'])) {
            return ! in_array($this->module_status, ['completed']);
        }

        // Tracer bisa edit yang rejected untuk perbaikan
        if ($user->hasAnyRole(['tracer'])) {
            return in_array($this->module_status, ['draft', 'tracer_review', 'rejected']);
        }

        // User role gas_in hanya bisa edit draft dan rejected
        if ($user->hasAnyRole(['gas_in'])) {
            return in_array($this->module_status, ['draft', 'rejected']);
        }

        return false;
    }

    public function canSchedule(): bool
    {
        return $this->status === self::STATUS_CGP_APPROVED;
    }

    public function canComplete(): bool
    {
        return $this->status === self::STATUS_SCHEDULED && ! empty($this->tanggal_gas_in);
    }
}
