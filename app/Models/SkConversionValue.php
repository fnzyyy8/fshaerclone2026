<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SkConversionValue extends Model
{
    protected $table = 'sk_conversion_values';

    protected $fillable = [
        'sk_data_id',
        'project_conversion_item_id',
        'jumlah',
    ];

    protected $casts = [
        'jumlah' => 'integer',
    ];

    public function sk(): BelongsTo
    {
        return $this->belongsTo(SkData::class, 'sk_data_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ProjectConversionItem::class, 'project_conversion_item_id');
    }
}
