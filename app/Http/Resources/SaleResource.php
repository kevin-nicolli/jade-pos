<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

class SaleResource extends JsonApiResource
{
    public function toId(Request $request): string
    {
        return (string) $this->id;
    }

    public function toType(Request $request): string
    {
        return 'sales';
    }

    public function toAttributes(Request $request): array
    {
        return [
            'date' => $this->date,
            'reference' => $this->reference,
            'sale_channel' => $this->saleChannel()->value,
            'client_uuid' => $this->client_uuid,
            'client_temp_ref' => $this->client_temp_ref,
            'invoice_number' => $this->invoice_number,
            'terminal_id' => $this->terminal_id,
            'customer_id' => $this->customer_id,
            'customer_name' => $this->customer_name,
            'tax_percentage' => (float) $this->tax_percentage,
            'tax_amount' => (float) $this->tax_amount,
            'vatable_sales' => (float) $this->vatable_sales,
            'vat_exempt_sales' => (float) $this->vat_exempt_sales,
            'zero_rated_sales' => (float) $this->zero_rated_sales,
            'vat_amount' => (float) $this->vat_amount,
            'discount_percentage' => (float) $this->discount_percentage,
            'discount_amount' => (float) $this->discount_amount,
            'discount_type' => $this->discount_type,
            'beneficiary_name' => $this->beneficiary_name,
            'beneficiary_id_no' => $this->beneficiary_id_no,
            'shipping_amount' => (float) $this->shipping_amount,
            'paid_amount' => (float) $this->paid_amount,
            'total_amount' => (float) $this->total_amount,
            'due_amount' => (float) $this->due_amount,
            'change_amount' => (float) $this->change_amount,
            'status' => $this->status,
            'payment_status' => $this->payment_status,
            'payment_method' => $this->payment_method,
            'note' => $this->note,
            'held_at' => optional($this->held_at)->toIso8601String(),
            'resumed_at' => optional($this->resumed_at)->toIso8601String(),
            'voided_at' => optional($this->voided_at)->toIso8601String(),
            'voided_by' => $this->voided_by,
            'void_reason' => $this->void_reason,
            'created_at' => optional($this->created_at)->toIso8601String(),
            'updated_at' => optional($this->updated_at)->toIso8601String(),
            'deleted_at' => optional($this->deleted_at)->toIso8601String(),
        ];
    }

    public function toRelationships(Request $request): array
    {
        return [
            'saleDetails' => SaleDetailResource::class,
        ];
    }
}
