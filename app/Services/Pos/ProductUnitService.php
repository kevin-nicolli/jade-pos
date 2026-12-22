<?php

namespace App\Services\Pos;

use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductUnit;
use Modules\Setting\Entities\Unit;

class ProductUnitService
{
    public function syncDefaultUnit(Product $product): void
    {
        $shortName = $product->product_unit ?: 'pc';
        $unit = Unit::where('short_name', $shortName)->first();

        if (!$unit) {
            $unit = Unit::create([
                'name' => $shortName,
                'short_name' => $shortName,
                'conversion_factor' => 1,
                'allow_decimal' => $shortName === 'kg',
                'is_active' => true,
                'created_by' => auth()->id() ?? 1,
            ]);
        }

        if ((int) $product->base_unit_id !== (int) $unit->id) {
            $product->base_unit_id = $unit->id;
            $product->saveQuietly();
        }

        $attributes = $product->getAttributes();
        $rawWholesale = $attributes['product_wholesale_price'] ?? null;
        if ($rawWholesale === '') {
            $rawWholesale = null;
        }
        $threshold = $attributes['product_minimum_purchase_as_wholesale'] ?? null;
        if ($threshold === '') {
            $threshold = null;
        }

        $pivot = ProductUnit::where('product_id', $product->id)
            ->where('unit_id', $unit->id)
            ->first();

        $payload = [
            'conversion_factor' => 1,
            'b2c_price' => (int) round((float) ($attributes['product_price'] ?? 0)),
            'b2b_price' => $rawWholesale !== null ? (int) round((float) $rawWholesale * 100) : null,
            'b2b_min_qty' => $threshold,
            'is_default' => true,
        ];

        if ($pivot) {
            $pivot->update($payload);
        } else {
            ProductUnit::create(array_merge([
                'product_id' => $product->id,
                'unit_id' => $unit->id,
            ], $payload));
        }

        ProductUnit::where('product_id', $product->id)
            ->where('unit_id', '!=', $unit->id)
            ->update(['is_default' => false]);
    }
}
