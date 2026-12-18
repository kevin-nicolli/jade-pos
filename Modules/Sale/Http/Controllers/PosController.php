<?php

namespace Modules\Sale\Http\Controllers;

use App\Services\Pos\PosPricingCalculator;
use App\Services\Pos\SaleCheckoutService;
use App\Services\Pos\SalePaymentService;
use App\Services\Pos\UnitConversionService;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Http\Request;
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

        if (!session()->pull('pos_keep_cart', false)) {
            Cart::instance('sale')->destroy();
        }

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

    public function hold(Request $request)
    {
        abort_if(Gate::denies('create_pos_sales'), 403);

        $validated = $request->validate([
            'customer_id' => 'nullable|integer',
            'tax_percentage' => 'nullable|numeric|min:0',
            'discount_percentage' => 'nullable|numeric|min:0',
            'shipping_amount' => 'nullable|numeric|min:0',
            'payment_method' => 'nullable|string|max:50',
            'note' => 'nullable|string|max:1000',
        ]);

        $cart = Cart::instance('sale');
        if ($cart->content()->isEmpty()) {
            session()->flash('message', 'Cart is empty.');
            return redirect()->route('app.pos.index');
        }

        $total = (float) $cart->total() + (float) ($validated['shipping_amount'] ?? 0);
        $totalCents = (int) round($total * 100);

        $sale = DB::transaction(function () use ($request, $validated, $cart, $totalCents) {
            $checkout = app(SaleCheckoutService::class);
            $customer = !empty($validated['customer_id'])
                ? Customer::find($validated['customer_id'])
                : null;

            $sale = Sale::create([
                'date' => now()->format('Y-m-d'),
                'reference' => 'PSL',
                'customer_id' => $validated['customer_id'] ?? null,
                'customer_name' => $customer?->customer_name ?? 'N/A',
                'tax_percentage' => $validated['tax_percentage'] ?? 0,
                'discount_percentage' => $validated['discount_percentage'] ?? 0,
                'shipping_amount' => ((float) ($validated['shipping_amount'] ?? 0)) * 100,
                'paid_amount' => 0,
                'total_amount' => $totalCents,
                'due_amount' => $totalCents,
                'change_amount' => 0,
                'status' => 'On Hold',
                'payment_status' => 'Pending',
                'payment_method' => $validated['payment_method'] ?? 'Cash',
                'note' => $validated['note'] ?? null,
                'tax_amount' => $cart->tax() * 100,
                'discount_amount' => $cart->discount() * 100,
                'held_at' => now(),
                'created_by' => auth()->id(),
            ]);

            $details = $checkout->createDetails($sale, 'sale');
            $checkout->audit($sale, 'held', null, 'On Hold', null, [
                'item_count' => $details->count(),
                'total_cents' => $totalCents,
            ]);

            $cart->destroy();

            return $sale;
        });

        toast('Sale put on hold!', 'success');

        return redirect()->route('app.pos.held');
    }

    public function held()
    {
        abort_if(Gate::denies('create_pos_sales'), 403);

        $sales = Sale::with('saleDetails')
            ->where('status', 'On Hold')
            ->orderByDesc('held_at')
            ->get();

        return view('sale::pos.held', compact('sales'));
    }

    public function resume($id)
    {
        abort_if(Gate::denies('create_pos_sales'), 403);

        $sale = Sale::with('saleDetails')->findOrFail($id);

        if ($sale->status !== 'On Hold') {
            toast('Only held sales can be resumed.', 'error');
            return redirect()->route('app.pos.held');
        }

        DB::transaction(function () use ($sale) {
            $cart = Cart::instance('sale');
            $cart->destroy();

            $units = app(UnitConversionService::class);
            $pricing = app(PosPricingCalculator::class);

            foreach ($sale->saleDetails as $detail) {
                $product = $detail->product;
                if (!$product) {
                    continue;
                }

                $unitInfo = $units->resolveProductUnit($product, $detail->unit_id, $detail->unit_short_name);
                $qty = $units->normalizeQuantity($detail->quantity, $unitInfo);
                $lineDiscount = (float) $detail->product_discount_amount;
                $perUnitDiscount = $qty > 0 ? $lineDiscount / $qty : 0;

                $calc = $pricing->calculate(
                    $product,
                    'sale',
                    $qty,
                    $perUnitDiscount,
                    'fixed',
                    null,
                    $unitInfo
                );

                $cart->add([
                    'id' => $product->id,
                    'name' => $detail->product_name,
                    'qty' => $qty,
                    'price' => $calc['price'],
                    'weight' => 1,
                    'options' => [
                        'product_discount' => $calc['product_discount'],
                        'product_discount_type' => 'fixed',
                        'sub_total' => $calc['sub_total'],
                        'code' => $detail->product_code ?? '',
                        'stock' => $product->product_quantity,
                        'unit' => $unitInfo['unit_short_name'] ?? $detail->unit_short_name,
                        'unit_id' => $unitInfo['unit_id'] ?? $detail->unit_id,
                        'unit_short_name' => $unitInfo['unit_short_name'] ?? $detail->unit_short_name,
                        'conversion_factor' => $unitInfo['conversion_factor'] ?? 1,
                        'base_quantity' => $calc['base_quantity'],
                        'allow_decimal' => $unitInfo['allow_decimal'] ?? false,
                        'product_tax' => $calc['product_tax'],
                        'unit_price' => $calc['unit_price'],
                        'base_price' => $calc['base_price'],
                        'wholesale_min_qty' => $calc['wholesale_min_qty'] ?? null,
                        'wholesale_price' => $calc['wholesale_price'] ?? null,
                        'is_wholesale' => $calc['is_wholesale'],
                    ],
                ]);
            }

            if ((float) $sale->tax_percentage > 0) {
                $cart->setGlobalTax((int) $sale->tax_percentage);
            }
            if ((float) $sale->discount_percentage > 0) {
                $cart->setGlobalDiscount((int) $sale->discount_percentage);
            }

            $previous = $sale->status;
            $sale->update([
                'status' => 'Resumed',
                'resumed_at' => now(),
            ]);

            app(SaleCheckoutService::class)->audit($sale, 'resumed', $previous, 'Resumed');
        });

        session()->put('pos_keep_cart', true);
        toast('Held sale resumed.', 'success');

        return redirect()->route('app.pos.index');
    }

    public function void($id, Request $request)
    {
        abort_if(Gate::denies('create_pos_sales'), 403);

        $validated = $request->validate([
            'reason' => 'nullable|string|max:1000',
        ]);

        $alreadyVoided = false;

        DB::transaction(function () use ($id, $validated, &$alreadyVoided) {
            $sale = Sale::whereKey($id)->lockForUpdate()->firstOrFail();
            $checkout = app(SaleCheckoutService::class);

            if ($sale->voided_at !== null || $sale->status === 'Void') {
                $alreadyVoided = true;
                return;
            }

            $previous = $sale->status;
            if (in_array($previous, ['Shipped', 'Completed'], true)) {
                $checkout->restoreStockForSale($sale);
            }

            $sale->update([
                'status' => 'Void',
                'voided_at' => now(),
                'voided_by' => auth()->id(),
                'void_reason' => $validated['reason'] ?? null,
            ]);

            $checkout->audit($sale, 'voided', $previous, 'Void', $validated['reason'] ?? null);
        });

        if ($alreadyVoided) {
            toast('Sale is already voided.', 'error');
        } else {
            toast('Sale voided!', 'success');
        }

        return redirect()->back();
    }
}
