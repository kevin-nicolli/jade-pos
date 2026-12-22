<?php

namespace App\Http\Resources;

use App\Enums\SaleChannel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

class CustomerResource extends JsonApiResource
{
    public function toId(Request $request): string
    {
        return (string) $this->id;
    }

    public function toType(Request $request): string
    {
        return 'customers';
    }

    public function toAttributes(Request $request): array
    {
        $type = $this->customer_type instanceof SaleChannel
            ? $this->customer_type
            : SaleChannel::normalize($this->customer_type);

        return [
            'customer_name' => $this->customer_name,
            'customer_type' => $type->value,
            'business_name' => $this->business_name,
            'tin' => $this->tin,
            'credit_terms_days' => $this->credit_terms_days !== null ? (int) $this->credit_terms_days : null,
            'created_at' => optional($this->created_at)->toIso8601String(),
            'updated_at' => optional($this->updated_at)->toIso8601String(),
            'deleted_at' => optional($this->deleted_at)->toIso8601String(),
        ];
    }

    public function toRelationships(Request $request): array
    {
        return [];
    }
}
