<?php

namespace Modules\Sale\Http\Controllers;

use App\Services\Pos\SaleCheckoutService;
use App\Services\Pos\SalePaymentService;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\People\Entities\Customer;
use Modules\Product\Entities\Category;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Modules\Sale\Http\Requests\StorePosSaleRequest;
use Modules\Setting\Entities\Setting;

class PosController extends Controller
{
    public function index()
    {
        abort_if(Gate::denies('create_pos_sales'), 403);

        Cart::instance('sale')->destroy();

        $customers = Customer::all();
        $product_categories = Category::all();

        return view('sale::pos.index', compact('product_categories', 'customers'));
    }

    public function store(StorePosSaleRequest $request)
    {
        $sale = null;

        DB::transaction(function () use ($request, &$sale) {
            $payments = app(SalePaymentService::class);
            $checkout = app(SaleCheckoutService::class);
            $totals = $payments->totals($request->total_amount, $request->paid_amount);
            $customer = $request->customer_id
                ? $request->modelOrFail('customer_id', Customer::class)
                : null;

            $sale = Sale::create([
                'date' => now()->format('Y-m-d'),
                'reference' => 'PSL',
                'customer_id' => $request->customer_id,
                'customer_name' => $customer?->customer_name ?? 'N/A',
                'tax_percentage' => $request->tax_percentage,
                'discount_percentage' => $request->discount_percentage,
                'shipping_amount' => $request->shipping_amount * 100,
                'paid_amount' => $totals['paid'] * 100,
                'total_amount' => $totals['total'] * 100,
                'due_amount' => $totals['due'] * 100,
                'change_amount' => $totals['change'] * 100,
                'status' => 'Completed',
                'payment_status' => $totals['status'],
                'payment_method' => $request->payment_method,
                'note' => $request->note,
                'tax_amount' => Cart::instance('sale')->tax() * 100,
                'discount_amount' => Cart::instance('sale')->discount() * 100,
                'created_by' => auth()->id()
            ]);

            $details = $checkout->createDetails($sale, 'sale');
            $checkout->deductStockForDetails($details);

            Cart::instance('sale')->destroy();

            if ($totals['applied'] > 0) {
                SalePayment::create([
                    'date' => now()->format('Y-m-d'),
                    'reference' => 'INV/' . $sale->reference,
                    'amount' => $totals['applied'],
                    'sale_id' => $sale->id,
                    'payment_method' => $request->payment_method
                ]);
            }
        });

        toast('POS Sale Created!', 'success');
        $setting = Setting::first();
        $route = $setting?->pos_redirect_route;

        $page = match ($route) {
            'pos_index' => 'app.pos.index',
            'sale_invoice' => 'sales.pos.pdf',
            'sale_invoice_full' => 'sales.pdf',
            'sale_index' => 'sales.index',
            default => 'sales.show',
        };

        toast('Sale Created!', 'success');

        if ($page === 'app.pos.index') {
            return redirect()->route($page);
        }

        return redirect()->route($page, $sale->id);
    }
}
