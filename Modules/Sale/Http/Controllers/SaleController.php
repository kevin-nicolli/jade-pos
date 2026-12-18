<?php

namespace Modules\Sale\Http\Controllers;

use App\Services\Pos\SaleCheckoutService;
use App\Services\Pos\SalePaymentService;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\People\Entities\Customer;
use Modules\Product\Entities\Product;
use Modules\Sale\DataTables\SalesDataTable;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleDetails;
use Modules\Sale\Entities\SalePayment;
use Modules\Sale\Http\Requests\StoreSaleRequest;
use Modules\Sale\Http\Requests\UpdateSaleRequest;

class SaleController extends Controller
{
    public function index(SalesDataTable $dataTable)
    {
        abort_if(Gate::denies('access_sales'), 403);

        return $dataTable->render('sale::index');
    }

    public function store(StoreSaleRequest $request)
    {
        DB::transaction(function () use ($request) {
            $payments = app(SalePaymentService::class);
            $checkout = app(SaleCheckoutService::class);
            $totals = $payments->totals($request->total_amount, $request->paid_amount);
            $customer = $request->customer_id
                ? $request->modelOrFail('customer_id', Customer::class)
                : null;

            $sale = Sale::create([
                'date' => $request->date,
                'customer_id' => $request->customer_id,
                'customer_name' => $customer?->customer_name ?? 'N/A',
                'tax_percentage' => $request->tax_percentage,
                'discount_percentage' => $request->discount_percentage,
                'shipping_amount' => $request->shipping_amount * 100,
                'paid_amount' => $totals['paid'] * 100,
                'total_amount' => $totals['total'] * 100,
                'due_amount' => $totals['due'] * 100,
                'change_amount' => $totals['change'] * 100,
                'status' => $request->status,
                'payment_status' => $totals['status'],
                'payment_method' => $request->payment_method,
                'note' => $request->note,
                'tax_amount' => Cart::instance('sale')->tax() * 100,
                'discount_amount' => Cart::instance('sale')->discount() * 100,
                'created_by' => auth()->id()
            ]);

            $details = $checkout->createDetails($sale, 'sale');
            if (in_array($request->status, ['Shipped', 'Completed'], true)) {
                $checkout->deductStockForDetails($details);
            }

            Cart::instance('sale')->destroy();

            if ($totals['applied'] > 0) {
                SalePayment::create([
                    'date' => $request->date,
                    'reference' => 'INV/' . $sale->reference,
                    'amount' => $totals['applied'],
                    'sale_id' => $sale->id,
                    'payment_method' => $request->payment_method
                ]);
            }
        });

        toast('Sale Created!', 'success');

        return redirect()->route('sales.index');
    }

    public function create()
    {
        abort_if(Gate::denies('create_sales'), 403);

        Cart::instance('sale')->destroy();

        return view('sale::create');
    }

    public function destroy(Sale $sale)
    {
        abort_if(Gate::denies('delete_sales'), 403);

        DB::transaction(function () use ($sale) {
            $checkout = app(SaleCheckoutService::class);

            if (in_array($sale->status, ['Shipped', 'Completed'], true)) {
                $checkout->restoreStockForSale($sale);
            }

            $sale->updated_by = auth()->id();
            $sale->save();
            $sale->salePayments()->delete();
            $sale->delete();
        });

        toast('Sale Deleted!', 'warning');

        return redirect()->route('sales.index');
    }

    public function update(UpdateSaleRequest $request, Sale $sale)
    {
        DB::transaction(function () use ($request, $sale) {
            $payments = app(SalePaymentService::class);
            $checkout = app(SaleCheckoutService::class);
            $totals = $payments->totals($request->total_amount, $request->paid_amount);
            $customer = $request->customer_id
                ? $request->modelOrFail('customer_id', Customer::class)
                : null;

            if (in_array($sale->status, ['Shipped', 'Completed'], true)) {
                $checkout->restoreStockForSale($sale);
            }

            foreach ($sale->saleDetails()->get() as $sale_detail) {
                $sale_detail->delete();
            }

            $sale->update([
                'date' => $request->date,
                'reference' => $request->reference,
                'customer_id' => $request->customer_id,
                'customer_name' => $customer?->customer_name ?? 'N/A',
                'tax_percentage' => $request->tax_percentage,
                'discount_percentage' => $request->discount_percentage,
                'shipping_amount' => $request->shipping_amount * 100,
                'paid_amount' => $totals['paid'] * 100,
                'total_amount' => $totals['total'] * 100,
                'due_amount' => $totals['due'] * 100,
                'change_amount' => $totals['change'] * 100,
                'status' => $request->status,
                'payment_status' => $totals['status'],
                'payment_method' => $request->payment_method,
                'note' => $request->note,
                'tax_amount' => Cart::instance('sale')->tax() * 100,
                'discount_amount' => Cart::instance('sale')->discount() * 100,
                'updated_by' => auth()->id()
            ]);

            $details = $checkout->createDetails($sale, 'sale');
            if (in_array($request->status, ['Shipped', 'Completed'], true)) {
                $checkout->deductStockForDetails($details);
            }

            Cart::instance('sale')->destroy();
        });

        toast('Sale Updated!', 'info');

        return redirect()->route('sales.index');
    }

    public function show(Sale $sale)
    {
        abort_if(Gate::denies('show_sales'), 403);
        $customer = $sale->customer_id ? Customer::findOrFail($sale->customer_id)->customer_name : null;
        return view('sale::show', compact('sale', 'customer'));
    }

    public function edit(Sale $sale)
    {
        abort_if(Gate::denies('edit_sales'), 403);

        $sale_details = $sale->saleDetails;

        Cart::instance('sale')->destroy();

        $cart = Cart::instance('sale');

        foreach ($sale_details as $sale_detail) {
            $cart->add([
                'id' => $sale_detail->product_id,
                'name' => $sale_detail->product_name,
                'qty' => $sale_detail->quantity,
                'price' => $sale_detail->price,
                'weight' => 1,
                'options' => [
                    'product_discount' => $sale_detail->product_discount_amount,
                    'product_discount_type' => $sale_detail->product_discount_type,
                    'sub_total' => $sale_detail->sub_total,
                    'code' => $sale_detail->product_code,
                    'stock' => Product::findOrFail($sale_detail->product_id)->product_quantity,
                    'product_tax' => $sale_detail->product_tax_amount,
                    'unit_price' => $sale_detail->unit_price
                ]
            ]);
        }

        return view('sale::edit', compact('sale'));
    }
}
