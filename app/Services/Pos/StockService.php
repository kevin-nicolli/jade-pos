<?php

namespace App\Services\Pos;

use App\Models\StockMovement;
use Illuminate\Validation\ValidationException;
use Modules\Product\Entities\Product;

class StockService
{
    public function __construct(
        private StockLockService $locker
    ) {
    }

    /**
     * Record the stock delta for product creation and direct product quantity edits.
     */
    public function recordProductSave(Product $product): void
    {
        if ($product->wasRecentlyCreated) {
            $delta = round((float) $product->product_quantity, 3);

            if (abs($delta) > 0.0001) {
                StockMovement::create([
                    'product_id' => $product->id,
                    'source_type' => 'opening',
                    'source_id' => $product->id,
                    'base_quantity_delta' => $delta,
                    'unit_cost' => round((float) $product->product_cost, 2),
                    'user_id' => auth()->id(),
                    'reason' => 'Opening stock balance',
                    'occurred_at' => now(),
                ]);
            }

            return;
        }

        if (!$product->wasChanged('product_quantity')) {
            return;
        }

        $original = round((float) $product->getOriginal('product_quantity'), 3);
        $current = round((float) $product->product_quantity, 3);
        $delta = round($current - $original, 3);

        if (abs($delta) <= 0.0001) {
            return;
        }

        StockMovement::create([
            'product_id' => $product->id,
            'source_type' => 'product_edit',
            'source_id' => $product->id,
            'base_quantity_delta' => $delta,
            'unit_cost' => round((float) $product->product_cost, 2),
            'user_id' => auth()->id(),
            'reason' => 'Product quantity updated',
            'occurred_at' => now(),
        ]);
    }

    /**
     * Apply signed base-unit stock deltas atomically.
     *
     * @param  array<int|string, float|int|string>  $deltas  product_id => signed base quantity
     * @param  array{reason?: string|null, error_key?: string, allow_negative?: bool, occurred_at?: mixed, user_id?: int|null, unit_cost?: float|null}  $options
     * @return array<int, StockMovement>
     */
    public function applyDeltas(array $deltas, string $sourceType, ?int $sourceId = null, array $options = []): array
    {
        $normalized = [];

        foreach ($deltas as $productId => $delta) {
            if ($productId === null || $productId === '') {
                continue;
            }

            $productId = (int) $productId;
            $delta = round((float) $delta, 3);
            if (abs($delta) <= 0.0001) {
                continue;
            }

            $normalized[$productId] = round(($normalized[$productId] ?? 0.0) + $delta, 3);
        }

        $normalized = array_filter($normalized, fn ($delta) => abs((float) $delta) > 0.0001);
        if ($normalized === []) {
            return [];
        }

        $products = $this->locker->lock(array_keys($normalized));
        $allowNegative = (bool) ($options['allow_negative'] ?? false);
        $errorKey = (string) ($options['error_key'] ?? 'stock');
        $planned = [];

        foreach ($normalized as $productId => $delta) {
            $product = $products->get($productId);
            if (!$product) {
                throw ValidationException::withMessages([
                    $errorKey => 'Product is no longer available for stock update.',
                ]);
            }

            $current = round((float) $product->product_quantity, 3);
            $next = round($current + (float) $delta, 3);

            if (!$allowNegative && $next < -0.0001) {
                throw ValidationException::withMessages([
                    $errorKey => 'Product ' . $product->product_name . ' only has ' . $this->formatQuantity($current) . ' base units available.',
                ]);
            }

            if (abs($next) <= 0.0001) {
                $next = 0.0;
            }

            $planned[] = [
                'product' => $product,
                'delta' => round((float) $delta, 3),
                'next' => $next,
            ];
        }

        $movements = [];

        foreach ($planned as $row) {
            $product = $row['product'];

            Product::whereKey($product->id)->update([
                'product_quantity' => $row['next'],
            ]);

            $movements[] = StockMovement::create([
                'product_id' => $product->id,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'base_quantity_delta' => $row['delta'],
                'unit_cost' => $options['unit_costs'][$product->id]
                    ?? (array_key_exists('unit_cost', $options)
                        ? $options['unit_cost']
                        : round((float) $product->product_cost, 2)),
                'user_id' => array_key_exists('user_id', $options) ? $options['user_id'] : auth()->id(),
                'reason' => $options['reason'] ?? null,
                'occurred_at' => $options['occurred_at'] ?? now(),
            ]);
        }

        return $movements;
    }

    /**
     * Apply a signed direction to a collection of line details using base quantities.
     *
     * @param  iterable<int, object>  $details
     * @param  array{reason?: string|null, error_key?: string, allow_negative?: bool, occurred_at?: mixed, user_id?: int|null, unit_cost?: float|null}  $options
     * @return array<int, StockMovement>
     */
    public function applyDetailLines(iterable $details, float $direction, string $sourceType, ?int $sourceId = null, array $options = []): array
    {
        $deltas = [];
        $costWeighted = [];
        $costQuantity = [];

        foreach ($details as $detail) {
            if (!is_object($detail)) {
                continue;
            }

            if (!empty($detail->is_misc)) {
                continue;
            }

            $productId = $detail->product_id ?? null;
            if ($productId === null || $productId === '') {
                continue;
            }

            $base = $detail->base_quantity ?? null;
            $baseQuantity = $base !== null && (float) $base > 0
                ? (float) $base
                : (float) ($detail->quantity ?? 0);

            $delta = round($baseQuantity * $direction, 3);
            if (abs($delta) <= 0.0001) {
                continue;
            }

            $deltas[(int) $productId] = ($deltas[(int) $productId] ?? 0.0) + $delta;

            $detailCost = $detail->unit_cost ?? null;
            if ($detailCost !== null && is_numeric($detailCost)) {
                $costWeighted[(int) $productId] = ($costWeighted[(int) $productId] ?? 0.0) + ($baseQuantity * (float) $detailCost);
                $costQuantity[(int) $productId] = ($costQuantity[(int) $productId] ?? 0.0) + $baseQuantity;
            }
        }

        $unitCosts = [];
        foreach ($costWeighted as $productId => $weightedCost) {
            if (($costQuantity[$productId] ?? 0.0) > 0) {
                $unitCosts[(int) $productId] = round($weightedCost / $costQuantity[$productId], 2);
            }
        }

        if ($unitCosts !== [] && !array_key_exists('unit_costs', $options)) {
            $options['unit_costs'] = $unitCosts;
        }

        return $this->applyDeltas($deltas, $sourceType, $sourceId, $options);
    }

    private function formatQuantity(float $quantity): string
    {
        $formatted = number_format($quantity, 3, '.', '');

        return rtrim(rtrim($formatted, '0'), '.') ?: '0';
    }
}
