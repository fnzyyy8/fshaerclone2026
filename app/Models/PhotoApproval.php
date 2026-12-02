<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PhotoApproval extends Model
{
    use HasFactory;

    protected $table = 'photo_approvals';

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

            $moduleCol = $builder->qualifyColumn('module_name');
            $reffCol   = $builder->qualifyColumn('reff_id_pelanggan');
            $recCol    = $builder->qualifyColumn('module_record_id');

            $builder->where(function ($q) use ($ids, $moduleCol, $reffCol, $recCol) {
                $q->where(function ($custQ) use ($ids, $moduleCol, $reffCol) {
                    $custQ->whereNotIn($moduleCol, ['jalur_lowering', 'jalur_joint'])
                        ->whereIn($reffCol, function ($sub) use ($ids) {
                            $sub->select('reff_id_pelanggan')
                                ->from('calon_pelanggan')
                                ->whereIn('project_id', $ids);
                        });
                })->orWhere(function ($lowQ) use ($ids, $moduleCol, $recCol) {
                    $lowQ->where($moduleCol, 'jalur_lowering')
                        ->whereIn($recCol, function ($sub) use ($ids) {
                            $sub->select('jalur_lowering_data.id')
                                ->from('jalur_lowering_data')
                                ->join('jalur_line_numbers', 'jalur_line_numbers.id', '=', 'jalur_lowering_data.line_number_id')
                                ->join('jalur_clusters', 'jalur_clusters.id', '=', 'jalur_line_numbers.cluster_id')
                                ->whereIn('jalur_clusters.project_id', $ids);
                        });
                })->orWhere(function ($jntQ) use ($ids, $moduleCol, $recCol) {
                    $jntQ->where($moduleCol, 'jalur_joint')
                        ->whereIn($recCol, function ($sub) use ($ids) {
                            $sub->select('jalur_joint_data.id')
                                ->from('jalur_joint_data')
                                ->join('jalur_clusters', 'jalur_clusters.id', '=', 'jalur_joint_data.cluster_id')
                                ->whereIn('jalur_clusters.project_id', $ids);
                        });
                });
            });
        });
    }
    protected $guarded = [];

    protected $casts = [
        'ai_confidence_score'  => 'decimal:2',
        'ai_validation_result' => 'array',
        'ai_approved_at'       => 'datetime',
        'tracer_approved_at'   => 'datetime',
        'tracer_rejected_at'   => 'datetime',
        'cgp_approved_at'      => 'datetime',
        'cgp_rejected_at'      => 'datetime',
        'reverted_at'          => 'datetime',
        'uploaded_at'          => 'datetime',
        'organized_at'         => 'datetime',
        'created_at'           => 'datetime',
        'updated_at'           => 'datetime',
        'photo_status'         => 'string',
        'module_name'          => 'string',
        'ai_checks'            => 'array',
        'ai_score'             => 'decimal:2',
    ];

    // --------- Relations ---------
    public function pelanggan(): BelongsTo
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

    public function revertedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reverted_by');
    }

    public function jalurLowering(): BelongsTo
    {
        return $this->belongsTo(JalurLoweringData::class, 'module_record_id');
    }

    public function jalurJoint(): BelongsTo
    {
        return $this->belongsTo(JalurJointData::class, 'module_record_id');
    }

    // --------- Scopes ---------
    public function scopeByModule($q, string $module) { return $q->where('module_name', $module); }
    public function scopePendingTracer($q) { return $q->where('photo_status', 'tracer_pending'); }
    public function scopePendingCgp($q)    { return $q->where('photo_status', 'cgp_pending'); }

    // --------- Helpers ---------
    public function isAiApproved(): bool
    {
        return in_array($this->photo_status, ['tracer_pending','tracer_approved','cgp_pending','cgp_approved'], true);
    }

    public function isTracerApproved(): bool
    {
        return in_array($this->photo_status, ['tracer_approved','cgp_pending','cgp_approved'], true);
    }

    public function isCgpApproved(): bool
    {
        return $this->photo_status === 'cgp_approved';
    }
}
