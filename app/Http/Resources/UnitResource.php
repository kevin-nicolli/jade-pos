<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

class UnitResource extends JsonApiResource
{
    public function toId(Request $request): string
    {
        return (string) $this->id;
    }

    public function toType(Request $request): string
    {
        return 'units';
    }

    public function toAttributes(Request $request): array
    {
        return [
            'name' => $this->name,
            'short_name' => $this->short_name,
            'operator' => $this->operator,
            'operation_value' => $this->operation_value !== null ? (int) $this->operation_value : null,
            'conversion_factor' => (float) $this->conversion_factor,
            'base_unit_id' => $this->base_unit_id,
            'allow_decimal' => (bool) $this->allow_decimal,
            'is_active' => (bool) $this->is_active,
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
