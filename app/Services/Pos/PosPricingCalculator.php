<?php

namespace App\Services\Pos;

use Modules\Product\Entities\Product;

class PosPricingCalculator
{
    public function calculate(
        Product|array $product,
        string $cartInstance = 'sale',
        float|int|string $quantity = 1,
        float|int|string $discount = 0,
        string $discountType = 'fixed',
        float|int|string|null $priceOverride = null,
        array $unitInfo = [],
        string $pricingMode = 'b2c'
    ): array {
        $qty = max(0.0, (float) $quantity);
        $conversionFactor = max(0.000001, (float) ($unitInfo['conversion_factor'] ?? 1));
        $allowDecimal = (bool) ($unitInfo['allow_decimal'] ?? false);
        $isBaseUnit = (bool) ($unitInfo['is_base_unit'] ?? true);

        $productPrice = (float) $this->field($product, 'product_price', 0);
        $productThreshold = $this->field($product, 'product_minimum_purchase_as_wholesale');
        $legacyWholesalePrice = $this->field($product, 'product_wholesale_price');
        $productCost = (float) $this->field($product, 'product_cost', 0);
        $taxRate = (float) ($this->field($product, 'product_order_tax') ?? 0);
        $taxType = $this->field($product, 'product_tax_type');

        $isPurchase = in_array($cartInstance, ['purchase', 'purchase_return'], true);
        $isSale = in_array($cartInstance, ['sale', 'sale_return'], true);

        $unitRegularPrice = $unitInfo['b2c_price'] ?? null;
        $regularPrice = $unitRegularPrice !== null
            ? (float) $unitRegularPrice
            : $productPrice * $conversionFactor;

        $unitB2bPrice = $unitInfo['b2b_price'] ?? null;
        $wholesalePrice = $unitB2bPrice !== null
            ? (float) $unitB2bPrice
            : ($legacyWholesalePrice !== null && $legacyWholesalePrice !== ''
                ? (float) $legacyWholesalePrice * $conversionFactor
                : null);

        $unitThreshold = $unitInfo['b2b_min_qty'] ?? null;
        if ($unitThreshold !== null) {
            $threshold = $unitThreshold;
        } elseif ($productThreshold !== null && $productThreshold !== '') {
            $threshold = $isBaseUnit
                ? $productThreshold
                : ((float) $productThreshold / $conversionFactor);
        } else {
            $threshold = null;
        }

        $baseUnitPrice = $isPurchase ? $productCost * $conversionFactor : $regularPrice;
        $isWholesale = false;
        $forceWholesale = $isSale
            && strtolower($pricingMode) === 'b2b'
            && $wholesalePrice !== null
            && $wholesalePrice !== '';

        if ($priceOverride !== null && $priceOverride !== '') {
            $baseUnitPrice = (float) $priceOverride;
        } elseif ($isSale && ($forceWholesale || $this->shouldUseWholesale($qty, $threshold, $wholesalePrice))) {
            $baseUnitPrice = (float) $wholesalePrice;
            $isWholesale = true;
        }

        $discountInput = max(0.0, (float) $discount);
        $unitDiscount = $discountType === 'percentage'
            ? $baseUnitPrice * (min($discountInput, 100.0) / 100.0)
            : $discountInput;
        $unitDiscount = min($unitDiscount, $baseUnitPrice);

        $effectiveBase = max(0.0, $baseUnitPrice - $unitDiscount);

        $unitTax = 0.0;
        $chargedUnitPrice = $effectiveBase;
        $netUnitPrice = $effectiveBase;
        $basePriceForReturn = $regularPrice;

        if ((int) $taxType === 1) {
            $unitTax = $effectiveBase * ($taxRate / 100.0);
            $netUnitPrice = $effectiveBase;
            $chargedUnitPrice = $effectiveBase + $unitTax;
            $basePriceForReturn = $regularPrice + ($regularPrice * ($taxRate / 100.0));
        } elseif ((int) $taxType === 2) {
            $unitTax = $effectiveBase * ($taxRate / 100.0);
            $chargedUnitPrice = $effectiveBase;
            $netUnitPrice = $effectiveBase - $unitTax;
        } else {
            $unitTax = 0.0;
            $chargedUnitPrice = $effectiveBase;
            $netUnitPrice = $effectiveBase;
        }

        return [
            'price' => round($chargedUnitPrice, 2),
            'unit_price' => round($netUnitPrice, 2),
            'product_tax' => round($unitTax * $qty, 2),
            'sub_total' => round($chargedUnitPrice * $qty, 2),
            'base_price' => round($basePriceForReturn, 2),
            'product_discount' => round($unitDiscount * $qty, 2),
            'product_discount_per_unit' => round($unitDiscount, 2),
            'is_wholesale' => $isWholesale,
            'wholesale_min_qty' => $threshold,
            'wholesale_price' => $wholesalePrice,
            'conversion_factor' => $conversionFactor,
            'base_quantity' => round($qty * $conversionFactor, 3, PHP_ROUND_HALF_UP),
            'allow_decimal' => $allowDecimal,
            'unit_id' => $unitInfo['unit_id'] ?? null,
            'unit_short_name' => $unitInfo['unit_short_name'] ?? null,
        ];
    }

    private function shouldUseWholesale(float $qty, mixed $threshold, mixed $wholesalePrice): bool
    {
        if ($threshold === null || $threshold === '') {
            return false;
        }

        if ((float) $threshold <= 0) {
            return false;
        }

        if ($wholesalePrice === null || $wholesalePrice === '') {
            return false;
        }

        return $qty >= (float) $threshold;
    }

    private function field(Product|array $product, string $key, mixed $default = null): mixed
    {
        if (is_array($product)) {
            return $product[$key] ?? $default;
        }

        return $product->{$key} ?? $default;
    }
}
