<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

class SaleDetailResource extends JsonApiResource
{
    public function toId(Request $request): string
    {
        return (string) $this->id;
    }

    public function toType(Request $request): string
    {
        return 'sale-details';
    }

    public function toAttributes(Request $request): array
    {
        return [
            'sale_id' => $this->sale_id,
            'product_id' => $this->product_id,
            'product_name' => $this->product_name,
            'product_code' => $this->product_code,
            'quantity' => (float) $this->quantity,
            'unit_id' => $this->unit_id,
            'unit_short_name' => $this->unit_short_name,
            'conversion_factor' => (float) $this->conversion_factor,
            'base_quantity' => (float) $this->base_quantity,
            'price' => (float) $this->price,
            'unit_price' => (float) $this->unit_price,
            'wholesale_price' => (float) $this->wholesale_price,
            'sub_total' => (float) $this->sub_total,
            'product_discount_amount' => (float) $this->product_discount_amount,
            'product_discount_type' => $this->product_discount_type,
            'product_tax_amount' => (float) $this->product_tax_amount,
            'product_tax_type' => $this->product_tax_type,
            'is_wholesale' => (bool) $this->is_wholesale,
            'is_misc' => (bool) $this->is_misc,
        ];
    }

    public function toRelationships(Request $request): array
    {
        return [
            'sale' => SaleResource::class,
            'product' => ProductResource::class,
            'unit' => UnitResource::class,
        ];
    }
}
