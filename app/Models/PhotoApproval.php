<?php

namespace App\Models;

use App\Services\PhotoThumbnailService;
use App\Support\ProjectScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PhotoApproval extends Model
{
    use HasFactory;

    protected $table = 'photo_approvals';

    protected static function booted(): void
    {
        parent::booted();

        static::addGlobalScope('project', function (Builder $builder) {
            if (! ProjectScope::shouldRestrict()) {
                return;
            }

            $ids = ProjectScope::allowedProjectIds();
            if (empty($ids)) {
                $builder->whereRaw('1 = 0');

                return;
            }

            $moduleCol = $builder->qualifyColumn('module_name');
            $reffCol = $builder->qualifyColumn('reff_id_pelanggan');
            $recCol = $builder->qualifyColumn('module_record_id');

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

        // The thumbnail follows its photo: it goes with a deleted photo (a mass delete, such as
        // cancelDocumentation, removes it itself) and moves with a replaced or moved one
        // (FolderOrganizationService moves CGP-approved photos to aergas_approved/).
        static::deleted(fn (self $photo) => app(PhotoThumbnailService::class)->delete($photo->storage_path, $photo->storage_disk ?: 'public'));
        static::updated(function (self $photo) {
            if ($photo->wasChanged('storage_path')) {
                app(PhotoThumbnailService::class)->follow($photo, $photo->getOriginal('storage_path'), $photo->getOriginal('storage_disk') ?: 'public');
            }
        });
    }

    protected $guarded = [];

    protected $casts = [
        'tracer_approved_at' => 'datetime',
        'tracer_rejected_at' => 'datetime',
        'cgp_approved_at' => 'datetime',
        'cgp_rejected_at' => 'datetime',
        'reverted_at' => 'datetime',
        'uploaded_at' => 'datetime',
        'organized_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'photo_status' => 'string',
        'module_name' => 'string',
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
    public function scopeByModule($q, string $module)
    {
        return $q->where('module_name', $module);
    }

    public function scopePendingTracer($q)
    {
        return $q->where('photo_status', 'tracer_pending');
    }

    public function scopePendingCgp($q)
    {
        return $q->where('photo_status', 'cgp_pending');
    }

    /** Exclude photos belonging to cancelled customers while keeping jalur photos intact. */
    public function scopeForActiveCustomers(Builder $q): Builder
    {
        return $q->where(function (Builder $inner) {
            $inner->whereIn('module_name', ['jalur_lowering', 'jalur_joint'])
                ->orWhereHas('pelanggan', fn (Builder $custQ) => $custQ->active());
        });
    }

    // --------- Helpers ---------
    public function isTracerApproved(): bool
    {
        return in_array($this->photo_status, ['tracer_approved', 'cgp_pending', 'cgp_approved'], true);
    }

    public function isCgpApproved(): bool
    {
        return $this->photo_status === 'cgp_approved';
    }
}
