<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IsometricDrawing extends Model
{
    protected $table = 'isometric_drawings';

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
        'drawing_number',
        'revision',
        'design_code',
        'north_angle',
        'drawing_json',
        'svg_markup',
        'bom_json',
        'spec_overrides_json',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'drawing_json'        => 'array',
        'bom_json'            => 'array',
        'spec_overrides_json' => 'array',
        'north_angle'         => 'integer',
    ];

    public function calonPelanggan(): BelongsTo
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
}
