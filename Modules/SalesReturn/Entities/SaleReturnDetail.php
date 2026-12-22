<?php

namespace Modules\SalesReturn\Entities;

use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Modules\Product\Entities\Product;

class SaleReturnDetail extends Model
{
    use Auditable, HasFactory;

    protected $guarded = [];

    protected $with = ['product'];

    protected $casts = [
        'restock' => 'boolean',
        'quantity' => 'decimal:3',
        'base_quantity' => 'decimal:3',
        'conversion_factor' => 'decimal:6',
    ];

    public function product() {
        return $this->belongsTo(Product::class, 'product_id', 'id');
    }

    public function saleReturn()
    {
        return $this->belongsTo(SaleReturn::class, 'sale_return_id', 'id');
    }

    public function saleDetail()
    {
        return $this->belongsTo(\Modules\Sale\Entities\SaleDetails::class, 'sale_detail_id', 'id');
    }

    public function getPriceAttribute($value) {
        return $value / 100;
    }

    public function getUnitPriceAttribute($value) {
        return $value / 100;
    }

    public function getSubTotalAttribute($value) {
        return $value / 100;
    }

    public function getProductDiscountAmountAttribute($value) {
        return $value / 100;
    }

    public function getProductTaxAmountAttribute($value) {
        return $value / 100;
    }

    public function getUnitCostAttribute($value) {
        return $value === null ? null : $value / 100;
    }
}
