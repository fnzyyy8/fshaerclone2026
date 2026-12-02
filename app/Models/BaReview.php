<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BaReview extends Model
{
    public const STATUS_TRACER_PENDING  = 'tracer_pending';
    public const STATUS_TRACER_REJECTED = 'tracer_rejected';
    public const STATUS_CGP_PENDING     = 'cgp_pending';
    public const STATUS_CGP_APPROVED    = 'cgp_approved';
    public const STATUS_CGP_REJECTED    = 'cgp_rejected';

    protected $table = 'ba_reviews';

    protected static function booted(): void
    {
        parent::booted();

        static::addGlobalScope('project', function (\Illuminate\Database\Eloquent\Builder $builder) {
            if (!\App\Support\ProjectScope::shouldRestrict()) {
                return;
            }

            $ids = \App\Support\ProjectScope::allowedProjectIds();
            if (empty($ids)) {
                $builder->whereRaw('1 = 0');
                return;
            }

            $builder->whereIn($builder->qualifyColumn('reff_id_pelanggan'), function ($sub) use ($ids) {
                $sub->select('reff_id_pelanggan')
                    ->from('calon_pelanggan')
                    ->whereIn('project_id', $ids);
            });
        });
    }

    protected $fillable = [
        'reff_id_pelanggan',
        'module_name',
        'ba_type',
        'review_status',
        'tracer_user_id',
        'tracer_approved_at',
        'tracer_rejected_at',
        'tracer_notes',
        'cgp_user_id',
        'cgp_approved_at',
        'cgp_rejected_at',
        'cgp_notes',
        'generated_at',
        'generated_by',
    ];

    protected $casts = [
        'tracer_approved_at' => 'datetime',
        'tracer_rejected_at' => 'datetime',
        'cgp_approved_at'    => 'datetime',
        'cgp_rejected_at'    => 'datetime',
        'generated_at'       => 'datetime',
    ];

    public function calonPelanggan(): BelongsTo
    {
        return $this->belongsTo(CalonPelanggan::class, 'reff_id_pelanggan', 'reff_id_pelanggan');
    }

    public function tracerUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tracer_user_id');
    }

    public function cgpUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cgp_user_id');
    }

    public function generatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public static function moduleForBaType(string $baType): ?string
    {
        return BaSignature::registry()[$baType]['module'] ?? null;
    }

    /**
     * Daftar jenis BA yang termasuk dalam modul tertentu (sk, sr, gas_in).
     *
     * @return array<int, string>
     */
    public static function baTypesForModule(string $module): array
    {
        $module = strtolower($module);
        $types = [];

        foreach (BaSignature::registry() as $baType => $meta) {
            if (($meta['module'] ?? null) === $module) {
                $types[] = $baType;
            }
        }

        return $types;
    }

    public function label(): string
    {
        return BaSignature::labelFor($this->ba_type);
    }

    public function shortLabel(): string
    {
        return BaSignature::shortLabelFor($this->ba_type);
    }

    public function statusLabel(): string
    {
        return match ($this->review_status) {
            self::STATUS_TRACER_PENDING  => 'Menunggu Review Tracer',
            self::STATUS_TRACER_REJECTED => 'Ditolak Tracer',
            self::STATUS_CGP_PENDING     => 'Approved Tracer • Menunggu CGP',
            self::STATUS_CGP_APPROVED    => 'Approved CGP',
            self::STATUS_CGP_REJECTED    => 'Ditolak CGP',
            default                      => ucwords(str_replace('_', ' ', (string) $this->review_status)),
        };
    }

    public function isTracerApproved(): bool
    {
        return in_array($this->review_status, [self::STATUS_CGP_PENDING, self::STATUS_CGP_APPROVED], true);
    }

    public function isCgpApproved(): bool
    {
        return $this->review_status === self::STATUS_CGP_APPROVED;
    }

    public function isRejected(): bool
    {
        return in_array($this->review_status, [self::STATUS_TRACER_REJECTED, self::STATUS_CGP_REJECTED], true);
    }
}
