<?php

namespace Modules\Sale\Entities;

use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Product\Entities\Product;

#[Table('sale_details')]
#[Fillable([
    'sale_id',
    'product_id',
    'product_name',
    'product_code',
    'quantity',
    'unit_id',
    'unit_short_name',
    'conversion_factor',
    'base_quantity',
    'price',
    'unit_price',
    'wholesale_price',
    'sub_total',
    'product_discount_amount',
    'product_discount_type',
    'product_tax_amount',
    'product_tax_type',
    'is_wholesale',
    'is_misc',
    'unit_cost',
])]
class SaleDetails extends Model
{
    use Auditable, HasFactory;

    protected $with = ['product'];

    protected $casts = [
        'quantity' => 'decimal:3',
        'base_quantity' => 'decimal:3',
        'conversion_factor' => 'decimal:6',
        'is_wholesale' => 'boolean',
        'is_misc' => 'boolean',
    ];

    public function unit()
    {
        return $this->belongsTo(\Modules\Setting\Entities\Unit::class, 'unit_id', 'id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id', 'id');
    }

    public function sale()
    {
        return $this->belongsTo(Sale::class, 'sale_id', 'id');
    }

    public function getPriceAttribute($value)
    {
        return $value / 100;
    }

    public function getUnitPriceAttribute($value)
    {
        return $value / 100;
    }

    public function getSubTotalAttribute($value)
    {
        return $value / 100;
    }

    public function getProductDiscountAmountAttribute($value)
    {
        return $value / 100;
    }

    public function getProductTaxAmountAttribute($value)
    {
        return $value / 100;
    }

    public function getUnitCostAttribute($value)
    {
        return $value === null ? null : $value / 100;
    }

    public function saleReturnDetails()
    {
        return $this->hasMany(\Modules\SalesReturn\Entities\SaleReturnDetail::class, 'sale_detail_id', 'id');
    }
}
