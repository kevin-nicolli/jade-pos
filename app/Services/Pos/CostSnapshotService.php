<?php

namespace App\Services\Pos;

use Illuminate\Support\Facades\DB;

class CostSnapshotService
{
    public const CONDITIONS = ['resellable', 'damaged', 'spoiled'];

    public function productRawCostCents(?int $productId): int
    {
        if ($productId === null || $productId <= 0) {
            return 0;
        }

        $cost = DB::table('products')->where('id', $productId)->value('product_cost');

        return $cost === null ? 0 : (int) round((float) $cost);
    }

    public function purchaseUnitCostCents(object $cartItem, array $unitFields): int
    {
        $priceCents = (float) ($cartItem->price ?? 0) * 100;
        $quantity = (float) ($unitFields['quantity'] ?? ($cartItem->qty ?? 1));
        $baseQuantity = (float) ($unitFields['base_quantity'] ?? 0);

        if ($baseQuantity <= 0 || $quantity <= 0) {
            $factor = (float) ($unitFields['conversion_factor'] ?? 1);
            if ($factor <= 0) {
                $factor = 1.0;
            }
            $baseQuantity = max(0.000001, $quantity * $factor);
            $quantity = max(0.000001, $quantity);
        }

        return (int) round(($priceCents * $quantity) / $baseQuantity);
    }

    public function normalizeCondition(mixed $value): string
    {
        $condition = strtolower(trim((string) ($value ?? 'resellable')));

        return in_array($condition, self::CONDITIONS, true) ? $condition : 'resellable';
    }

    public function resolveConditionInput($request, string $fallback = 'resellable'): string
    {
        return $request->has('return_condition')
            ? $this->normalizeCondition($request->input('return_condition'))
            : $this->normalizeCondition($fallback);
    }

    public function resolveRestockInput($request, string $condition, bool $fallback = true): bool
    {
        $requested = $request->has('restock') ? $request->boolean('restock') : $fallback;

        return $condition === 'resellable' && $requested;
    }
}
