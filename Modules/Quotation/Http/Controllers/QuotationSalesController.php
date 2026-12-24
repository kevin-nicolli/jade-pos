<?php

namespace Modules\Quotation\Http\Controllers;

use App\Services\Pos\UnitConversionService;
use App\Support\Validation\ValidationOptions;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Modules\Product\Entities\Product;
use Modules\Quotation\Entities\Quotation;

class QuotationSalesController extends Controller
{

    public function __invoke(Quotation $quotation) {
        abort_if(Gate::denies('create_quotation_sales'), 403);

        if ($quotation->isConverted()) {
            toast('This quotation has already been converted to a sale.', 'error');
            return redirect()->route('quotations.show', $quotation);
        }

        $quotation_details = $quotation->quotationDetails;

        Cart::instance('sale')->destroy();

        $cart = Cart::instance('sale');

        foreach ($quotation_details as $quotation_detail) {
            $product = Product::findOrFail($quotation_detail->product_id);
            $unit = app(UnitConversionService::class)->detailUnitFields($quotation_detail);
            $unitInfo = app(UnitConversionService::class)->resolveProductUnit(
                $product,
                $unit['unit_id'],
                $unit['unit_short_name']
            );
            $conversionFactor = max(0.000001, (float) ($unit['conversion_factor'] ?? 1));
            $wholesalePrice = $unitInfo['b2b_price'] ?? (($product->product_wholesale_price !== null && $product->product_wholesale_price !== '')
                ? (float) $product->product_wholesale_price * $conversionFactor
                : null);
            $threshold = $unitInfo['b2b_min_qty'];
            if ($threshold === null && $product->product_minimum_purchase_as_wholesale !== null && $product->product_minimum_purchase_as_wholesale !== '') {
                $threshold = ($unitInfo['is_base_unit'] ?? true)
                    ? (float) $product->product_minimum_purchase_as_wholesale
                    : ((float) $product->product_minimum_purchase_as_wholesale / $conversionFactor);
            }
            $regularPrice = $unitInfo['b2c_price'] ?? ((float) $product->product_price * $conversionFactor);
            if ((int) ($product->product_tax_type ?? 0) === 1) {
                $regularPrice += $regularPrice * ((float) ($product->product_order_tax ?? 0) / 100);
            }

            $cart->add([
                'id'      => $quotation_detail->product_id,
                'name'    => $quotation_detail->product_name,
                'qty'     => $unit['quantity'],
                'price'   => $quotation_detail->price,
                'weight'  => 1,
                'options' => array_merge([
                    'product_discount' => $quotation_detail->product_discount_amount,
                    'product_discount_type' => $quotation_detail->product_discount_type,
                    'sub_total'   => $quotation_detail->sub_total,
                    'code'        => $quotation_detail->product_code,
                    'stock'       => $product->product_quantity,
                    'product_tax' => $quotation_detail->product_tax_amount,
                    'unit_price'  => $quotation_detail->unit_price,
                    'unit'        => $unit['unit_short_name'],
                    'sale_channel' => $quotation->saleChannel()->value,
                    'is_wholesale' => $quotation->isB2B(),
                    'base_price' => round($regularPrice, 2),
                    'wholesale_min_qty' => $quotation->isB2B() ? ($threshold ?? 0) : ($threshold ?? PHP_INT_MAX),
                    'wholesale_price' => $quotation->isB2B()
                        ? ($wholesalePrice ?? $quotation_detail->price)
                        : $wholesalePrice,
                    'allow_decimal' => (bool) ($unitInfo['allow_decimal'] ?? false),
                    'is_base_unit' => (bool) ($unitInfo['is_base_unit'] ?? false),
                ], $unit)
            ]);
        }

        return view('quotation::quotation-sales.create', [
            'quotation_id' => $quotation->id,
            'sale' => $quotation,
            'paymentMethods' => ValidationOptions::PAYMENT_METHODS,
        ]);
    }
}
