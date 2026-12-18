<?php

namespace App\Services\Pos;

use Illuminate\Support\Collection;
use Modules\Product\Entities\Product;

class StockLockService
{
    public function lock(array $productIds): Collection
    {
        $ids = array_values(array_unique(array_filter($productIds, fn ($id) => $id !== null && $id !== '')));

        if ($ids === []) {
            return collect();
        }

        sort($ids, SORT_NUMERIC);

        return Product::whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
    }
}
