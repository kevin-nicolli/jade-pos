<?php

namespace Modules\Product\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\Setting\Entities\Unit;

class ProductUnit extends Model
{
    protected $table = 'product_units';

    protected $guarded = [];

    protected $casts = [
        'conversion_factor' => 'decimal:6',
        'b2c_price' => 'integer',
        'b2b_price' => 'integer',
        'b2b_min_qty' => 'decimal:3',
        'is_default' => 'boolean',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id', 'id');
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class, 'unit_id', 'id');
    }
}
