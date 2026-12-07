<?php

namespace App\Models;

use App\Support\ProjectScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class JalurTestPackage extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = [];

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
            $builder->whereIn($builder->qualifyColumn('cluster_id'), function ($sub) use ($ids) {
                $sub->select('id')->from('jalur_clusters')->whereIn('project_id', $ids);
            });
        });
    }

    protected $casts = [
        'flushing_date' => 'date',
        'pneumatic_date' => 'date',
        'purging_date' => 'date',
        'gas_in_date' => 'date',
    ];

    public function cluster(): BelongsTo
    {
        return $this->belongsTo(JalurCluster::class, 'cluster_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(JalurTestPackageItem::class, 'test_package_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
