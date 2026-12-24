<?php

namespace App\Services\Pos;

use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductUnit;
use Modules\Setting\Entities\Unit;

class UnitConversionService
{
    public function resolveProductUnit(Product|array $product, int|string|null $unitId = null, ?string $unitShortName = null): array
    {
        $productId = is_array($product) ? ($product['id'] ?? null) : $product->id;
        $productArray = is_array($product) ? $product : $product->toArray();

        $unit = null;
        $productUnit = null;

        if ($unitId !== null && $unitId !== '') {
            $productUnit = ProductUnit::where('product_id', $productId)
                ->where('unit_id', $unitId)
                ->with('unit')
                ->first();
            $unit = $productUnit?->unit ?? Unit::find($unitId);
        } elseif ($unitShortName !== null && $unitShortName !== '') {
            $productUnit = ProductUnit::where('product_id', $productId)
                ->whereHas('unit', fn ($q) => $q->where('short_name', $unitShortName))
                ->with('unit')
                ->first();
            $unit = $productUnit?->unit ?? Unit::where('short_name', $unitShortName)->first();
        } else {
            $baseUnitId = $productArray['base_unit_id'] ?? null;
            $baseShortName = $productArray['product_unit'] ?? null;
            if ($baseUnitId) {
                $productUnit = ProductUnit::where('product_id', $productId)
                    ->where('unit_id', $baseUnitId)
                    ->with('unit')
                    ->first();
                $unit = $productUnit?->unit ?? Unit::find($baseUnitId);
            }
            if (!$unit && $baseShortName) {
                $productUnit = ProductUnit::where('product_id', $productId)
                    ->whereHas('unit', fn ($q) => $q->where('short_name', $baseShortName))
                    ->with('unit')
                    ->first();
                $unit = $productUnit?->unit ?? Unit::where('short_name', $baseShortName)->first();
            }
        }

        if (!$unit) {
            $unit = Unit::where('short_name', 'pc')->first();
        }

        $isBaseUnit = $productUnit?->is_default
            || ($unit && !empty($productArray['base_unit_id']) && (int) $unit->id === (int) $productArray['base_unit_id'])
            || ($unit && empty($productArray['base_unit_id']) && ($productArray['product_unit'] ?? null) === $unit->short_name);

        $conversionFactor = $isBaseUnit
            ? 1.0
            : (float) ($productUnit?->conversion_factor ?? $unit?->conversion_factor ?? 1.0);

        if ($conversionFactor <= 0) {
            $conversionFactor = 1.0;
        }

        $b2cCents = $productUnit?->b2c_price;
        $b2bCents = $productUnit?->b2b_price;

        return [
            'unit_id' => $unit?->id,
            'unit_short_name' => $unit?->short_name,
            'unit_name' => $unit?->name,
            'conversion_factor' => $conversionFactor,
            'allow_decimal' => (bool) ($unit?->allow_decimal ?? false),
            'is_base_unit' => $isBaseUnit,
            'b2c_price' => $b2cCents !== null ? ((float) $b2cCents / 100) : null,
            'b2b_price' => $b2bCents !== null ? ((float) $b2bCents / 100) : null,
            'b2b_min_qty' => $productUnit?->b2b_min_qty !== null ? (float) $productUnit->b2b_min_qty : null,
        ];
    }

    public function availableUnits(Product|array $product): array
    {
        $productId = is_array($product) ? ($product['id'] ?? null) : $product->id;
        $productArray = is_array($product) ? $product : $product->toArray();
        $baseUnitId = $productArray['base_unit_id'] ?? null;
        $baseShortName = $productArray['product_unit'] ?? null;

        $productUnits = $product instanceof Product && $product->relationLoaded('productUnits')
            ? $product->productUnits
            : ProductUnit::where('product_id', $productId)->with('unit')->get();

        $rows = [];
        foreach ($productUnits as $productUnit) {
            $unit = $productUnit->unit;
            if (!$unit || $unit->deleted_at) {
                continue;
            }

            $isBase = (bool) $productUnit->is_default
                || (!empty($baseUnitId) && (int) $unit->id === (int) $baseUnitId)
                || (empty($baseUnitId) && $baseShortName !== null && $unit->short_name === $baseShortName);
            $factor = $isBase ? 1.0 : (float) $productUnit->conversion_factor;
            if ($factor <= 0) {
                $factor = 1.0;
            }

            $rows[(int) $unit->id] = [
                'unit_id' => (int) $unit->id,
                'short_name' => $unit->short_name,
                'name' => $unit->name,
                'conversion_factor' => $factor,
                'allow_decimal' => (bool) $unit->allow_decimal,
                'is_base_unit' => $isBase,
            ];
        }

        $baseUnit = null;
        if (!empty($baseUnitId) && !isset($rows[(int) $baseUnitId])) {
            $baseUnit = Unit::find($baseUnitId);
        } elseif (empty($baseUnitId) && $baseShortName !== null && !collect($rows)->contains(fn ($row) => $row['short_name'] === $baseShortName)) {
            $baseUnit = Unit::where('short_name', $baseShortName)->first();
        }

        if ($baseUnit && !isset($rows[(int) $baseUnit->id])) {
            $rows[(int) $baseUnit->id] = [
                'unit_id' => (int) $baseUnit->id,
                'short_name' => $baseUnit->short_name,
                'name' => $baseUnit->name,
                'conversion_factor' => 1.0,
                'allow_decimal' => (bool) $baseUnit->allow_decimal,
                'is_base_unit' => true,
            ];
        }

        uasort($rows, function (array $a, array $b): int {
            if ($a['is_base_unit'] !== $b['is_base_unit']) {
                return $a['is_base_unit'] ? -1 : 1;
            }

            return strcmp((string) $a['short_name'], (string) $b['short_name']);
        });

        return array_values($rows);
    }

    public function unitOptionsForCartItems(iterable $cartItems): array
    {
        $cartItems = collect($cartItems);
        $productIds = $cartItems->pluck('id')->filter()->map(fn ($id) => (int) $id)->unique()->values();
        $products = $productIds->isEmpty()
            ? collect()
            : Product::with('productUnits.unit')->whereIn('id', $productIds)->get()->keyBy('id');
        $unitOptions = [];
        foreach ($cartItems as $cartItem) {
            $product = $products->get((int) $cartItem->id);
            $unitOptions[(string) $cartItem->id] = $product ? $this->availableUnits($product) : [];
        }

        return $unitOptions;
    }

    public function convertQuantity(float|int|string $quantity, array $fromUnitInfo, array $toUnitInfo): int|float
    {
        $fromFactor = (float) ($fromUnitInfo['conversion_factor'] ?? 1);
        $toFactor = (float) ($toUnitInfo['conversion_factor'] ?? 1);
        if ($fromFactor <= 0) {
            $fromFactor = 1.0;
        }
        if ($toFactor <= 0) {
            $toFactor = 1.0;
        }

        return $this->normalizeQuantity(
            $this->baseQuantity($quantity, $fromFactor) / $toFactor,
            $toUnitInfo
        );
    }

    public function normalizeQuantity(float|int|string $quantity, array $unitInfo): int|float
    {
        $qty = round((float) $quantity, 3, PHP_ROUND_HALF_UP);

        if ($qty <= 0) {
            throw new InvalidArgumentException('Quantity must be greater than zero.');
        }

        if (!($unitInfo['allow_decimal'] ?? false)) {
            if (abs($qty - round($qty)) > 0.0001) {
                throw new InvalidArgumentException('Fractional quantities are not allowed for this unit.');
            }
            return (int) round($qty);
        }

        return $qty;
    }

    public function baseQuantity(float|int|string $quantity, float $conversionFactor): float
    {
        return round((float) $quantity * $conversionFactor, 3, PHP_ROUND_HALF_UP);
    }

    public function validateCartItems(string $cartInstance, bool $checkStock = false): void
    {
        $items = Cart::instance($cartInstance)->content();
        if ($items->isEmpty()) {
            return;
        }

        $productIds = $items->pluck('id')
            ->filter(fn ($id) => $id !== null && $id !== '')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $query = Product::whereIn('id', $productIds);
        if ($checkStock) {
            $query->lockForUpdate();
        }
        $products = $query->get()->keyBy('id');
        $requiredBase = [];

        foreach ($items as $cartItem) {
            if ($cartItem->id === null || $cartItem->id === '') {
                continue;
            }

            $product = $products->get((int) $cartItem->id);
            if (!$product) {
                throw ValidationException::withMessages([
                    'quantities' => 'Product ' . ($cartItem->name ?? 'item') . ' is no longer available.',
                ]);
            }

            $options = $cartItem->options;
            $unitInfo = $this->resolveProductUnit(
                $product,
                $options->unit_id ?? null,
                $options->unit_short_name ?? ($options->unit ?? null)
            );

            try {
                $quantity = $this->normalizeQuantity($cartItem->qty, $unitInfo);
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages([
                    'quantities' => $cartItem->name . ': ' . $e->getMessage(),
                ]);
            }

            $factor = (float) ($unitInfo['conversion_factor'] ?? 1);
            if ($factor <= 0) {
                $factor = 1.0;
            }

            $productId = (int) $product->id;
            $requiredBase[$productId] = round(
                ($requiredBase[$productId] ?? 0.0) + $this->baseQuantity($quantity, $factor),
                3
            );
        }

        if (!$checkStock) {
            return;
        }

        foreach ($products as $product) {
            $productId = (int) $product->id;
            $required = (float) ($requiredBase[$productId] ?? 0.0);
            $available = round((float) $product->product_quantity, 3);

            if ($required > $available + 0.0001) {
                throw ValidationException::withMessages([
                    'quantities' => 'Product ' . $product->product_name . ' only has ' . $this->formatQuantity($available) . ' base units available.',
                ]);
            }
        }
    }

    public function cartUnitFields(object $cartItem): array
    {
        $options = $cartItem->options;
        $factor = (float) ($options->conversion_factor ?? 1);
        if ($factor <= 0) {
            $factor = 1.0;
        }
        $quantity = round((float) $cartItem->qty, 3, PHP_ROUND_HALF_UP);
        $baseQuantity = isset($options->base_quantity)
            ? round((float) $options->base_quantity, 3, PHP_ROUND_HALF_UP)
            : round($quantity * $factor, 3, PHP_ROUND_HALF_UP);

        return [
            'quantity' => $quantity,
            'unit_id' => $options->unit_id ?? null,
            'unit_short_name' => $options->unit_short_name ?? ($options->unit ?? null),
            'conversion_factor' => $factor,
            'base_quantity' => $baseQuantity,
        ];
    }

    public function detailUnitFields(object $detail): array
    {
        $factor = (float) ($detail->conversion_factor ?? 1);
        if ($factor <= 0) {
            $factor = 1.0;
        }
        $quantity = round((float) $detail->quantity, 3, PHP_ROUND_HALF_UP);
        $baseQuantity = $detail->base_quantity !== null && (float) $detail->base_quantity > 0
            ? round((float) $detail->base_quantity, 3, PHP_ROUND_HALF_UP)
            : round($quantity * $factor, 3, PHP_ROUND_HALF_UP);

        return [
            'quantity' => $quantity,
            'unit_id' => $detail->unit_id ?? null,
            'unit_short_name' => $detail->unit_short_name ?? null,
            'conversion_factor' => $factor,
            'base_quantity' => $baseQuantity,
        ];
    }

    public function detailBaseQuantity(object $detail): float
    {
        return $this->detailUnitFields($detail)['base_quantity'];
    }

    private function formatQuantity(float $quantity): string
    {
        $formatted = number_format($quantity, 3, '.', '');

        return rtrim(rtrim($formatted, '0'), '.') ?: '0';
    }

    public function stockLimit(float|int|string $baseStock, float $conversionFactor, bool $allowDecimal): float
    {
        if ($conversionFactor <= 0) {
            $conversionFactor = 1.0;
        }

        $limit = (float) $baseStock / $conversionFactor;
        if ($allowDecimal) {
            return round($limit, 3, PHP_ROUND_HALF_UP);
        }

        return (float) floor($limit);
    }
}
