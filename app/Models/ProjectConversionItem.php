<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// A gas appliance of a project (kompor, water heater, ...) whose count the SK officer fills in;
// a BA template prints it with {{konversi.<kode>}}.
class ProjectConversionItem extends Model
{
    public const KODE_PATTERN = '/^[a-z0-9_]+$/';

    protected $table = 'project_conversion_items';

    protected $fillable = [
        'project_id',
        'kode',
        'nama',
        'satuan',
        'urutan',
        'is_active',
    ];

    protected $casts = [
        'urutan' => 'integer',
        'is_active' => 'boolean',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function values(): HasMany
    {
        return $this->hasMany(SkConversionValue::class, 'project_conversion_item_id');
    }
}
