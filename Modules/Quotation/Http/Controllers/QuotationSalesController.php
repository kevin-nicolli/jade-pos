<?php

namespace Modules\Quotation\Http\Controllers;

use App\Services\Pos\UnitConversionService;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Modules\Product\Entities\Product;
use Modules\Quotation\Entities\Quotation;
use Modules\Quotation\Http\Requests\StoreQuotationSaleRequest;

class QuotationSalesController extends Controller
{

    public function __invoke(Quotation $quotation) {
        abort_if(Gate::denies('create_quotation_sales'), 403);

        $quotation_details = $quotation->quotationDetails;

        Cart::instance('sale')->destroy();

        $cart = Cart::instance('sale');

        foreach ($quotation_details as $quotation_detail) {
            $unit = app(UnitConversionService::class)->detailUnitFields($quotation_detail);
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
                    'stock'       => Product::findOrFail($quotation_detail->product_id)->product_quantity,
                    'product_tax' => $quotation_detail->product_tax_amount,
                    'unit_price'  => $quotation_detail->unit_price,
                    'unit'        => $unit['unit_short_name'],
                    'sale_channel' => $quotation->saleChannel()->value,
                    'is_wholesale' => $quotation->isB2B(),
                ], $unit)
            ]);
        }

        return view('quotation::quotation-sales.create', [
            'quotation_id' => $quotation->id,
            'sale' => $quotation
        ]);
    }
}
