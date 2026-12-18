<?php

namespace Modules\Setting\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Unit extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'conversion_factor' => 'decimal:6',
        'allow_decimal' => 'boolean',
        'is_active' => 'boolean',
    ];

    protected static function newFactory()
    {
        return \Modules\Setting\Database\factories\UnitFactory::new();
    }

    public function baseUnit()
    {
        return $this->belongsTo(Unit::class, 'base_unit_id', 'id');
    }

    public function productUnits()
    {
        return $this->hasMany(\Modules\Product\Entities\ProductUnit::class, 'unit_id', 'id');
    }
}
