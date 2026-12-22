<?php

namespace Modules\Product\Entities;

use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Product\Notifications\NotifyQuantityAlert;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

#[Table('products')]
#[Fillable([
    'category_id',
    'brand_id',
    'product_name',
    'product_code',
    'source_sku',
    'barcode',
    'product_barcode_symbology',
    'product_quantity',
    'stock_quantity',
    'stock',
    'product_cost',
    'product_price',
    'needs_price_review',
    'product_unit',
    'pack_info',
    'case_qty',
    'base_unit_id',
    'product_stock_alert',
    'product_order_tax',
    'product_tax_type',
    'tax_class',
    'is_basic_necessity',
    'product_note',
    'product_image',
    'product_minimum_purchase_as_wholesale',
    'product_wholesale_price',
    'created_by',
    'updated_by',
])]
class Product extends Model implements HasMedia
{
    use Auditable, HasFactory, SoftDeletes, InteractsWithMedia;

    protected $with = ['media'];

    protected $casts = [
        'product_quantity' => 'decimal:3',
        'stock_quantity' => 'decimal:3',
        'stock' => 'decimal:3',
        'product_minimum_purchase_as_wholesale' => 'decimal:3',
        'needs_price_review' => 'boolean',
        'tax_class' => 'string',
        'is_basic_necessity' => 'boolean',
        'case_qty' => 'integer',
    ];

    protected $attributes = [
        'tax_class' => 'vatable',
        'is_basic_necessity' => false,
    ];

    protected static function booted(): void
    {
        static::saved(function (Product $product) {
            if ($product->wasRecentlyCreated
                || $product->wasChanged([
                    'product_unit',
                    'product_price',
                    'product_wholesale_price',
                    'product_minimum_purchase_as_wholesale',
                ])
                || !$product->base_unit_id) {
                app(\App\Services\Pos\ProductUnitService::class)->syncDefaultUnit($product);
            }

            app(\App\Services\Pos\StockService::class)->recordProductSave($product);
        });
    }

    public function baseUnit()
    {
        return $this->belongsTo(\Modules\Setting\Entities\Unit::class, 'base_unit_id', 'id');
    }

    public function productUnits()
    {
        return $this->hasMany(ProductUnit::class, 'product_id', 'id');
    }

    public function unitPrices()
    {
        return $this->productUnits()->with('unit');
    }

    public function category()
    {
        return $this->belongsTo(Category::class, 'category_id', 'id');
    }

    public function brand()
    {
        return $this->belongsTo(Brand::class, 'brand_id', 'id');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('images')
            ->useFallbackUrl('/images/fallback_product_image.png');
    }

    public function registerMediaConversions(Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->width(50)
            ->height(50);
    }

    public function setProductCostAttribute($value)
    {
        $this->attributes['product_cost'] = (int) round(((float) $value) * 100, 0, PHP_ROUND_HALF_UP);
    }

    public function getProductCostAttribute($value)
    {
        return ($value / 100);
    }

    public function setProductPriceAttribute($value)
    {
        $this->attributes['product_price'] = (int) round(((float) $value) * 100, 0, PHP_ROUND_HALF_UP);
    }

    public function getProductPriceAttribute($value)
    {
        return ($value / 100);
    }

    /**
     * Retail price alias.
     */
    public function getPriceAttribute(): float
    {
        return (float) $this->product_price;
    }

    /**
     * Wholesale price with automatic fallback to the retail price.
     */
    public function getWholesalePriceAttribute(): float
    {
        return $this->product_wholesale_price !== null && $this->product_wholesale_price !== ''
            ? (float) $this->product_wholesale_price
            : (float) $this->product_price;
    }

    public function hasExplicitWholesalePrice(): bool
    {
        return $this->product_wholesale_price !== null && $this->product_wholesale_price !== '';
    }
}
