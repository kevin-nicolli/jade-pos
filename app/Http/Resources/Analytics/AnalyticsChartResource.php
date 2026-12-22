<?php

namespace App\Http\Resources\Analytics;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AnalyticsChartResource extends JsonResource
{
    public function __construct(
        mixed $resource,
        private readonly array $meta = []
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return is_array($this->resource) ? $this->resource : (array) $this->resource;
    }

    /**
     * @return array<string, mixed>
     */
    public function with(Request $request): array
    {
        return $this->meta === [] ? [] : ['meta' => $this->meta];
    }
}
