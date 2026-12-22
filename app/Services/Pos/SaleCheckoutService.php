<?php

namespace App\Services\Pos;

use App\Services\BirTaxDiscountService;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Support\Collection;
use Modules\Product\Entities\Product;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleAudit;
use Modules\Sale\Entities\SaleDetails;

class SaleCheckoutService
{
    public function __construct(
        private StockService $stock,
        private CostSnapshotService $costs,
        private BirTaxDiscountService $bir
    ) {
    }

    public function createDetails(Sale $sale, string $cartInstance = 'sale'): Collection
    {
        $details = collect();

        foreach (Cart::instance($cartInstance)->content() as $cartItem) {
            $details->push(SaleDetails::create($this->detailPayload($sale, $cartItem)));
        }

        return $details;
    }

    public function birContext(mixed $request = null, ?Sale $sale = null): array
    {
        $input = $request ? $request->all() : [];
        $hasInput = static fn (string $key): bool => array_key_exists($key, $input);

        $discountType = $hasInput('discount_type')
            ? $input['discount_type']
            : $sale?->discount_type;

        return array_filter([
            'store_tax_mode' => (string) (settings()->tax_type ?: 'vat'),
            'discount_type' => $discountType ?: 'none',
            'beneficiary_name' => $hasInput('beneficiary_name')
                ? $input['beneficiary_name']
                : $sale?->beneficiary_name,
            'beneficiary_id_no' => $hasInput('beneficiary_id_no')
                ? $input['beneficiary_id_no']
                : $sale?->beneficiary_id_no,
            'is_20pct_sc_pwd_eligible' => $hasInput('is_20pct_sc_pwd_eligible')
                ? (bool) $input['is_20pct_sc_pwd_eligible']
                : null,
        ], static fn ($value, $key) => ! ($key === 'is_20pct_sc_pwd_eligible' && $value === null), ARRAY_FILTER_USE_BOTH);
    }

    public function calculateSaleBir(string $cartInstance = 'sale', array $context = []): array
    {
        $lines = [];

        foreach (Cart::instance($cartInstance)->content() as $cartItem) {
            $lines[] = $this->birLineForCartItem($cartItem, $context);
        }

        $summary = $this->bir->calculate(
            $lines,
            (string) ($context['store_tax_mode'] ?? (settings()->tax_type ?: 'vat')),
            $context['discount_type'] ?? 'none',
            $context['remaining_bnpc_cap'] ?? null
        );

        return [
            'summary' => $summary,
            'attributes' => [
                'vatable_sales' => $summary['vatable_sales'],
                'vat_exempt_sales' => $summary['vat_exempt_sales'],
                'zero_rated_sales' => $summary['zero_rated_sales'],
                'vat_amount' => $summary['vat_amount'],
                'discount_type' => $summary['discount_type'],
                'beneficiary_name' => $context['beneficiary_name'] ?? null,
                'beneficiary_id_no' => $context['beneficiary_id_no'] ?? null,
                'discount_amount' => $this->cents($summary['discount_amount']),
            ],
        ];
    }

    public function saleBirAttributes(string $cartInstance = 'sale', array $context = []): array
    {
        return $this->calculateSaleBir($cartInstance, $context)['attributes'];
    }

    private function birLineForCartItem(object $cartItem, array $context): array
    {
        $options = $cartItem->options;
        $product = ! empty($cartItem->id) ? Product::find($cartItem->id) : null;
        $quantity = max(0.0001, (float) $cartItem->qty);
        $productDiscount = max(0.0, (float) ($options->get('product_discount') ?? 0));
        $cartDiscount = max(0.0, (float) ($cartItem->discountTotal ?? 0));
        $lineGross = max(0.0, ((float) $cartItem->price * $quantity) + $productDiscount);
        $unitPrice = $lineGross / $quantity;

        $taxClass = $options->get('tax_class') ?: ($product?->tax_class ?? 'vatable');
        $taxClass = strtolower(trim((string) $taxClass));
        if (! in_array($taxClass, ['vatable', 'vat_exempt', 'zero_rated'], true)) {
            $taxClass = 'vatable';
        }

        $isBasicNecessity = $options->has('is_basic_necessity') && $options->get('is_basic_necessity') !== null
            ? (bool) $options->get('is_basic_necessity')
            : (bool) ($product?->is_basic_necessity ?? false);

        if ($options->has('is_20pct_sc_pwd_eligible') && $options->get('is_20pct_sc_pwd_eligible') !== null) {
            $is20PctEligible = (bool) $options->get('is_20pct_sc_pwd_eligible');
        } elseif (array_key_exists('is_20pct_sc_pwd_eligible', $context)) {
            $is20PctEligible = (bool) $context['is_20pct_sc_pwd_eligible'];
        } elseif ($product && array_key_exists('is_20pct_sc_pwd_eligible', $product->getAttributes())) {
            $is20PctEligible = (bool) $product->getAttribute('is_20pct_sc_pwd_eligible');
        } else {
            $is20PctEligible = ! $isBasicNecessity;
        }

        return [
            'unit_price' => number_format($unitPrice, 6, '.', ''),
            'quantity' => $quantity,
            'unit' => $this->birUnit($cartItem, $quantity),
            'tax_class' => $taxClass,
            'is_basic_necessity' => $isBasicNecessity,
            'is_20pct_sc_pwd_eligible' => $is20PctEligible,
            'promo_discount' => number_format($productDiscount + $cartDiscount, 2, '.', ''),
        ];
    }

    private function birUnit(object $cartItem, float $quantity): string
    {
        $raw = strtolower(trim((string) (
            $cartItem->options->unit_short_name
            ?? $cartItem->options->unit
            ?? 'pc'
        )));

        if (
            str_contains($raw, 'kg')
            || str_contains($raw, 'kilo')
            || in_array($raw, ['g', 'gram', 'grams', 'l', 'liter', 'litre', 'liters', 'litres'], true)
        ) {
            $unit = 'kg';
        } elseif (str_contains($raw, 'pack')) {
            $unit = 'pack';
        } elseif (str_contains($raw, 'case')) {
            $unit = 'case';
        } else {
            $unit = 'pc';
        }

        if ($unit !== 'kg' && abs($quantity - round($quantity)) > 0.0001) {
            $unit = 'kg';
        }

        return $unit;
    }

    public function detailPayload(Sale $sale, object $cartItem): array
    {
        $options = $cartItem->options;

        $isWholesale = $options->get('is_wholesale');
        if ($isWholesale === null) {
            $threshold = $options->get('wholesale_min_qty');
            $wholesalePrice = $options->get('wholesale_price');
            $isWholesale = $threshold !== null
                && (float) $threshold > 0
                && (float) $cartItem->qty >= (float) $threshold
                && $wholesalePrice !== null;
        }
        $isWholesale = (bool) $isWholesale;

        $conversionFactor = (float) ($options->conversion_factor ?? 1);
        $baseQuantity = isset($options->base_quantity)
            ? (float) $options->base_quantity
            : ((float) $cartItem->qty * $conversionFactor);

        return [
            'sale_id' => $sale->id,
            'product_id' => $cartItem->id,
            'product_name' => $cartItem->name,
            'product_code' => $options->code ?? '',
            'quantity' => round((float) $cartItem->qty, 3),
            'unit_id' => $options->unit_id ?? null,
            'unit_short_name' => $options->unit_short_name ?? ($options->unit ?? null),
            'conversion_factor' => $conversionFactor,
            'base_quantity' => round($baseQuantity, 3),
            'price' => $this->cents($cartItem->price),
            'unit_price' => $this->cents($options->unit_price ?? $cartItem->price),
            'wholesale_price' => $this->cents($options->wholesale_price ?? 0),
            'sub_total' => $this->cents($options->sub_total ?? ($cartItem->price * $cartItem->qty)),
            'product_discount_amount' => $this->cents($options->product_discount ?? 0),
            'product_discount_type' => $options->product_discount_type ?? 'fixed',
            'product_tax_amount' => $this->cents($options->product_tax ?? 0),
            'product_tax_type' => $options->product_tax_type ?? 'inclusive',
            'is_wholesale' => (bool) $isWholesale,
            'unit_cost' => $this->costs->productRawCostCents((int) ($cartItem->id ?? 0)),
        ];
    }

    public function audit(
        Sale $sale,
        string $action,
        ?string $fromStatus = null,
        ?string $toStatus = null,
        ?string $reason = null,
        array $metadata = []
    ): SaleAudit {
        return SaleAudit::create([
            'sale_id' => $sale->id,
            'action' => $action,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'user_id' => auth()->id(),
            'reason' => $reason,
            'metadata' => $metadata ?: null,
        ]);
    }

    public function deductStockForDetails(Collection $details, string $sourceType = 'sale', ?int $sourceId = null, string $reason = 'Sale'): void
    {
        $sourceId = $sourceId ?? ((int) ($details->first()->sale_id ?? 0) ?: null);

        $this->stock->applyDetailLines($details, -1, $sourceType, $sourceId, ['reason' => $reason]);
    }

    public function restoreStockForSale(Sale $sale, string $reason = 'Sale reversal'): void
    {
        $this->stock->applyDetailLines($sale->saleDetails()->get(), 1, 'sale', (int) $sale->id, ['reason' => $reason]);
    }

    private function cents(float|int|string $value): int
    {
        return (int) round(((float) $value) * 100);
    }
}
