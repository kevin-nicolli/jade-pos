<?php

namespace App\Services\Pos;

use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Support\Collection;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleAudit;
use Modules\Sale\Entities\SaleDetails;

class SaleCheckoutService
{
    public function __construct(
        private StockLockService $stock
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

    public function detailPayload(Sale $sale, object $cartItem): array
    {
        $options = $cartItem->options;

        $isWholesale = $options->is_wholesale ?? false;
        if (!isset($options->is_wholesale)) {
            $threshold = $options->wholesale_min_qty ?? null;
            $wholesalePrice = $options->wholesale_price ?? null;
            $isWholesale = $threshold !== null
                && (float) $threshold > 0
                && (float) $cartItem->qty >= (float) $threshold
                && $wholesalePrice !== null;
        }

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

    public function deductStockForDetails(Collection $details): void
    {
        $this->adjustStock($details, -1);
    }

    public function restoreStockForDetails(Collection $details): void
    {
        $this->adjustStock($details, 1);
    }

    public function restoreStockForSale(Sale $sale): void
    {
        $this->adjustStock($sale->saleDetails()->get(), 1);
    }

    public function deductStockForSale(Sale $sale): void
    {
        $this->adjustStock($sale->saleDetails()->get(), -1);
    }

    private function adjustStock(Collection $details, int $direction): void
    {
        $grouped = $details->groupBy('product_id')->map(
            fn ($rows) => $rows->sum(fn ($detail) => (float) ($detail->base_quantity ?? $detail->quantity))
        );

        if ($grouped->isEmpty()) {
            return;
        }

        $products = $this->stock->lock($grouped->keys()->all());

        foreach ($grouped as $productId => $quantity) {
            $product = $products->get($productId);
            if (!$product) {
                continue;
            }

            $product->update([
                'product_quantity' => (float) $product->product_quantity + ($direction * (float) $quantity),
            ]);
        }
    }

    private function cents(float|int|string $value): int
    {
        return (int) round(((float) $value) * 100);
    }
}
