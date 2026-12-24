<?php

namespace Modules\Quotation\Http\Controllers;

use App\Services\Pos\UnitConversionService;
use App\Services\Sales\SaleChannelService;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\People\Entities\Customer;
use Modules\Product\Entities\Product;
use Modules\Quotation\DataTables\QuotationsDataTable;
use Modules\Quotation\Entities\Quotation;
use Modules\Quotation\Entities\QuotationDetails;
use Modules\Quotation\Http\Requests\StoreQuotationRequest;
use Modules\Quotation\Http\Requests\UpdateQuotationRequest;

class QuotationController extends Controller
{

    public function index(QuotationsDataTable $dataTable) {
        abort_if(Gate::denies('access_quotations'), 403);

        return $dataTable->render('quotation::index');
    }


    public function create() {
        abort_if(Gate::denies('create_quotations'), 403);

        Cart::instance('quotation')->destroy();

        return view('quotation::create');
    }


    public function store(StoreQuotationRequest $request) {
        DB::transaction(function () use ($request) {
            app(UnitConversionService::class)->validateCartItems('quotation');
            $customer = $request->customer_id ? Customer::findOrFail($request->customer_id) : null;
            $channel = app(SaleChannelService::class)->resolve($request->input('sale_channel'), $customer);
            $quotation = Quotation::create([
                'sale_channel' => $channel->value,
                'date' => $request->date,
                'customer_id' => $request->customer_id,
                'customer_name' => $request->customer_id? Customer::findOrFail($request->customer_id)->customer_name : 'N/A',
                'tax_percentage' => $request->tax_percentage,
                'discount_percentage' => $request->discount_percentage,
                'shipping_amount' => (int) round(((float) ($request->shipping_amount)) * 100, 0, PHP_ROUND_HALF_UP),
                'total_amount' => (int) round(((float) ($request->total_amount)) * 100, 0, PHP_ROUND_HALF_UP),
                'status' => $request->status,
                'note' => $request->note,
                'tax_amount' => (int) round(((float) (Cart::instance('quotation')->tax())) * 100, 0, PHP_ROUND_HALF_UP),
                'discount_amount' => (int) round(((float) (Cart::instance('quotation')->discount())) * 100, 0, PHP_ROUND_HALF_UP),
                'created_by' => auth()->id()
            ]);

            foreach (Cart::instance('quotation')->content() as $cart_item) {
                $unit = app(UnitConversionService::class)->cartUnitFields($cart_item);
                QuotationDetails::create(array_merge([
                    'quotation_id' => $quotation->id,
                    'product_id' => $cart_item->id,
                    'product_name' => $cart_item->name,
                    'product_code' => $cart_item->options->code,
                    'price' => (int) round(((float) ($cart_item->price)) * 100, 0, PHP_ROUND_HALF_UP),
                    'unit_price' => (int) round(((float) ($cart_item->options->unit_price)) * 100, 0, PHP_ROUND_HALF_UP),
                    'sub_total' => (int) round(((float) ($cart_item->options->sub_total)) * 100, 0, PHP_ROUND_HALF_UP),
                    'product_discount_amount' => (int) round(((float) ($cart_item->options->product_discount)) * 100, 0, PHP_ROUND_HALF_UP),
                    'product_discount_type' => $cart_item->options->product_discount_type,
                    'product_tax_amount' => (int) round(((float) ($cart_item->options->product_tax)) * 100, 0, PHP_ROUND_HALF_UP),
                ], $unit));
            }

            Cart::instance('quotation')->destroy();
        });

        toast('Quotation Created!', 'success');

        return redirect()->route('quotations.index');
    }


    public function show(Quotation $quotation) {
        abort_if(Gate::denies('show_quotations'), 403);

        $customer = Customer::findOrFail($quotation->customer_id);

        return view('quotation::show', compact('quotation', 'customer'));
    }


    public function edit(Quotation $quotation) {
        abort_if(Gate::denies('edit_quotations'), 403);

        if ($quotation->isConverted()) {
            toast('Converted quotations cannot be edited.', 'error');
            return redirect()->route('quotations.show', $quotation);
        }

        $quotation_details = $quotation->quotationDetails;

        Cart::instance('quotation')->destroy();

        $cart = Cart::instance('quotation');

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
                ], $unit)
            ]);
        }

        return view('quotation::edit', compact('quotation'));
    }


    public function update(UpdateQuotationRequest $request, Quotation $quotation) {
        if ($quotation->isConverted()) {
            toast('Converted quotations cannot be edited.', 'error');
            return redirect()->route('quotations.show', $quotation);
        }

        DB::transaction(function () use ($request, $quotation) {
            app(UnitConversionService::class)->validateCartItems('quotation');
            foreach ($quotation->quotationDetails as $quotation_detail) {
                $quotation_detail->delete();
            }

            $customer = $request->customer_id ? Customer::findOrFail($request->customer_id) : null;
            $channel = app(SaleChannelService::class)->resolveForUpdate($request->input('sale_channel'), $customer, $quotation);
            $quotation->update([
                'sale_channel' => $channel->value,
                'date' => $request->date,
                'reference' => $request->reference,
                'customer_id' => $request->customer_id,
                'customer_name' => $request->customer_id? Customer::findOrFail($request->customer_id)->customer_name : 'N/A',
                'tax_percentage' => $request->tax_percentage,
                'discount_percentage' => $request->discount_percentage,
                'shipping_amount' => (int) round(((float) ($request->shipping_amount)) * 100, 0, PHP_ROUND_HALF_UP),
                'total_amount' => (int) round(((float) ($request->total_amount)) * 100, 0, PHP_ROUND_HALF_UP),
                'status' => $request->status,
                'note' => $request->note,
                'tax_amount' => (int) round(((float) (Cart::instance('quotation')->tax())) * 100, 0, PHP_ROUND_HALF_UP),
                'discount_amount' => (int) round(((float) (Cart::instance('quotation')->discount())) * 100, 0, PHP_ROUND_HALF_UP),
                'updated_by' => auth()->id()
            ]);

            foreach (Cart::instance('quotation')->content() as $cart_item) {
                $unit = app(UnitConversionService::class)->cartUnitFields($cart_item);
                QuotationDetails::create(array_merge([
                    'quotation_id' => $quotation->id,
                    'product_id' => $cart_item->id,
                    'product_name' => $cart_item->name,
                    'product_code' => $cart_item->options->code,
                    'price' => (int) round(((float) ($cart_item->price)) * 100, 0, PHP_ROUND_HALF_UP),
                    'unit_price' => (int) round(((float) ($cart_item->options->unit_price)) * 100, 0, PHP_ROUND_HALF_UP),
                    'sub_total' => (int) round(((float) ($cart_item->options->sub_total)) * 100, 0, PHP_ROUND_HALF_UP),
                    'product_discount_amount' => (int) round(((float) ($cart_item->options->product_discount)) * 100, 0, PHP_ROUND_HALF_UP),
                    'product_discount_type' => $cart_item->options->product_discount_type,
                    'product_tax_amount' => (int) round(((float) ($cart_item->options->product_tax)) * 100, 0, PHP_ROUND_HALF_UP),
                ], $unit));
            }

            Cart::instance('quotation')->destroy();
        });

        toast('Quotation Updated!', 'info');

        return redirect()->route('quotations.index');
    }


    public function destroy(Quotation $quotation) {
        abort_if(Gate::denies('delete_quotations'), 403);
        $quotation->updated_by = auth()->id();
        $quotation->save();
        $quotation->delete();

        toast('Quotation Deleted!', 'warning');

        return redirect()->route('quotations.index');
    }
}
