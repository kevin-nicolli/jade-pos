<?php

namespace Modules\Product\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Product\Notifications\NotifyQuantityAlert;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class Product extends Model implements HasMedia
{

    use HasFactory, SoftDeletes, InteractsWithMedia;

    protected $guarded = [];

    protected $with = ['media'];

    protected $casts = [
        'product_quantity' => 'decimal:3',
        'product_minimum_purchase_as_wholesale' => 'decimal:3',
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

    public function category() {
        return $this->belongsTo(Category::class, 'category_id', 'id');
    }

    public function registerMediaCollections(): void {
        $this->addMediaCollection('images')
            ->useFallbackUrl('/images/fallback_product_image.png');
    }

    public function registerMediaConversions(Media $media = null): void {
        $this->addMediaConversion('thumb')
            ->width(50)
            ->height(50);
    }

    public function setProductCostAttribute($value) {
        $this->attributes['product_cost'] = ($value * 100);
    }

    public function getProductCostAttribute($value) {
        return ($value / 100);
    }

    public function setProductPriceAttribute($value) {
        $this->attributes['product_price'] = ($value * 100);
    }

    public function getProductPriceAttribute($value) {
        return ($value / 100);
    }
}
