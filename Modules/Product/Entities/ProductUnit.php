<?php

namespace Modules\Product\Entities;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Setting\Entities\Unit;

#[Table('product_units')]
#[Fillable([
    'product_id',
    'unit_id',
    'conversion_factor',
    'b2c_price',
    'b2b_price',
    'b2b_min_qty',
    'is_default',
])]
class ProductUnit extends Model
{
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

    public function getRetailPriceAttribute(): ?float
    {
        return $this->b2c_price !== null ? ((float) $this->b2c_price / 100) : null;
    }

    /**
     * Wholesale unit price with automatic fallback to the retail unit price.
     */
    public function getWholesalePriceAttribute(): ?float
    {
        $cents = $this->b2b_price ?? $this->b2c_price;

        return $cents !== null ? ((float) $cents / 100) : null;
    }
}
