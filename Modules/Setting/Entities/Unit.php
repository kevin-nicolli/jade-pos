<?php

namespace Modules\Setting\Entities;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Table('units')]
#[Fillable([
    'name',
    'short_name',
    'operator',
    'operation_value',
    'conversion_factor',
    'base_unit_id',
    'allow_decimal',
    'is_active',
    'created_by',
    'updated_by',
])]
class Unit extends Model
{
    use HasFactory, SoftDeletes;

    protected $casts = [
        'conversion_factor' => 'decimal:6',
        'allow_decimal' => 'boolean',
        'is_active' => 'boolean',
        'deleted_at' => 'datetime',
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
