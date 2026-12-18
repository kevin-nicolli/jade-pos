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
            'product_wholesale_price' => $this->product_wholesale_price !== null ? (float) $this->product_wholesale_price : null,
            'product_minimum_purchase_as_wholesale' => $this->product_minimum_purchase_as_wholesale !== null
                ? (float) $this->product_minimum_purchase_as_wholesale
                : null,
            'product_unit' => $this->product_unit,
            'base_unit_id' => $this->base_unit_id,
            'product_stock_alert' => $this->product_stock_alert !== null ? (int) $this->product_stock_alert : null,
            'product_order_tax' => $this->product_order_tax !== null ? (float) $this->product_order_tax : null,
            'product_tax_type' => $this->product_tax_type,
            'product_note' => $this->product_note,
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
