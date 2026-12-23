<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

class ProductResource extends JsonApiResource
{
    public function toId(Request $request): string
    {
        return (string) $this->id;
    }

    public function toType(Request $request): string
    {
        return 'products';
    }

    public function toAttributes(Request $request): array
    {
        return [
            'category_id' => $this->category_id,
            'product_name' => $this->product_name,
            'product_code' => $this->product_code,
            'product_barcode_symbology' => $this->product_barcode_symbology,
            'product_quantity' => (float) $this->product_quantity,
            'product_cost' => (float) $this->product_cost,
            'product_price' => (float) $this->product_price,
            'price' => (float) $this->product_price,
            'product_wholesale_price' => $this->product_wholesale_price !== null ? (float) $this->product_wholesale_price : null,
            'wholesale_price' => $this->product_wholesale_price !== null ? (float) $this->product_wholesale_price : (float) $this->product_price,
            'product_minimum_purchase_as_wholesale' => $this->product_minimum_purchase_as_wholesale !== null
                ? (float) $this->product_minimum_purchase_as_wholesale
                : null,
            'product_unit' => $this->product_unit,
            'base_unit_id' => $this->base_unit_id,
            'product_stock_alert' => $this->product_stock_alert !== null ? (int) $this->product_stock_alert : null,
            'product_order_tax' => $this->product_order_tax !== null ? (float) $this->product_order_tax : null,
            'product_tax_type' => $this->product_tax_type,
            'tax_class' => $this->tax_class ?: 'vatable',
            'is_basic_necessity' => (bool) ($this->is_basic_necessity ?? false),
            'is_20pct_sc_pwd_eligible' => array_key_exists('is_20pct_sc_pwd_eligible', $this->getAttributes())
                ? (bool) $this->is_20pct_sc_pwd_eligible
                : ! (bool) ($this->is_basic_necessity ?? false),
            'product_note' => $this->product_note,
            'product_image' => $this->getFirstMediaUrl('images', 'thumb') ?: '/images/fallback_product_image.png',
            'product_units' => $this->relationLoaded('productUnits')
                ? $this->productUnits->map(fn ($productUnit) => [
                    'product_id' => $productUnit->product_id,
                    'unit_id' => $productUnit->unit_id,
                    'short_name' => $productUnit->unit?->short_name,
                    'name' => $productUnit->unit?->name,
                    'conversion_factor' => (float) $productUnit->conversion_factor,
                    'b2c_price' => $productUnit->b2c_price !== null ? ((float) $productUnit->b2c_price / 100) : null,
                    'b2b_price' => $productUnit->b2b_price !== null ? ((float) $productUnit->b2b_price / 100) : null,
                    'b2b_min_qty' => $productUnit->b2b_min_qty !== null ? (float) $productUnit->b2b_min_qty : null,
                    'is_default' => (bool) $productUnit->is_default,
                    'allow_decimal' => (bool) ($productUnit->unit?->allow_decimal ?? false),
                ])->all()
                : [],
            'created_at' => optional($this->created_at)->toIso8601String(),
            'updated_at' => optional($this->updated_at)->toIso8601String(),
            'deleted_at' => optional($this->deleted_at)->toIso8601String(),
        ];
    }

    public function toRelationships(Request $request): array
    {
        return [
            'baseUnit' => UnitResource::class,
        ];
    }
}
