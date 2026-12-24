<?php

namespace Modules\Sale\Http\Controllers;

use App\Services\BirInvoiceNumberService;
use App\Services\Payments\PaymentLedgerService;
use App\Services\Pos\PosPricingCalculator;
use App\Services\Pos\SaleCheckoutService;
use App\Services\Pos\SalePaymentService;
use App\Services\Pos\UnitConversionService;
use App\Services\Sales\SaleChannelService;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\People\Entities\Customer;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Modules\Sale\Http\Requests\StorePosSaleRequest;

class PosController extends Controller
{
    public function index(Request $request)
    {
        // Workbox precaches this neutral shell so a logged-out SW update cannot cache the login page.
        $isPrewarmShell = (string) $request->query('shell') === '1';
        $resumedSale = null;
        $setting = null;

        if (!$isPrewarmShell) {
            if (!$request->user()) {
                return redirect()->guest(route('login'));
            }
            abort_if(Gate::denies('create_pos_sales'), 403);

            if (!session()->pull('pos_keep_cart', false)) {
                Cart::instance('sale')->destroy();
            }

            $resumedSale = session()->get('pos_resume_payload');
            $setting = settings();
        }

        $currency = $setting?->currency;

        $posConfig = [
            'apiBase' => url('/api/v1/sync'),
            'appUrl' => route('app.pos.index'),
            'sessionUrl' => route('app.pos.session'),
            'currency' => [
                'symbol' => $currency?->symbol ?? '₱',
                'code' => $currency?->code ?? 'PHP',
                'thousand_separator' => $currency?->thousand_separator ?? ',',
                'decimal_separator' => $currency?->decimal_separator ?? '.',
            ],
            'settings' => [
                'company_name' => $setting?->company_name ?? 'Jade POS',
                'company_address' => $setting?->company_address,
                'company_phone' => $setting?->company_phone,
                'company_logo' => brand_logo_url($setting?->site_logo, false),
                'receipt_show_logo' => (bool) ($setting?->receipt_show_logo ?? true),
                'footer_text' => $setting?->footer_text,
                'enable_order_tax' => (bool) ($setting?->enable_order_tax ?? true),
                'enable_order_discount' => (bool) ($setting?->enable_order_discount ?? true),
                'enable_shipping' => (bool) ($setting?->enable_shipping ?? false),
                'enable_b2b' => (bool) ($setting?->enable_b2b ?? true),
                'default_sale_channel' => $setting?->default_sale_channel ?: 'b2c',
            ],
            'defaults' => [
                'tax_rate' => Config::float('pos.tax.order_default_rate', 0),
                'discount_rate' => 0.0,
                'discount_type' => Config::string('pos.discounts.default_type', 'fixed'),
                'credit_methods' => Config::array('pos.payments.credit_methods', ['Store Credit']),
                'payment_methods' => Config::array('pos.payments.methods', ['Cash', 'GCash', 'Maya', 'GrabPay', 'Store Credit']),
                'allow_partial' => Config::boolean('pos.payments.allow_partial', false),
                'scan_cooldown_ms' => Config::integer('pos.scanner.cooldown_ms', 1500),
            ],
            'resumedSale' => $resumedSale,
            'canVoidSales' => $isPrewarmShell ? null : Gate::allows('delete_sales'),
            'shift' => [
                'previewUrl' => route('app.pos.shift.preview'),
                'xReadingUrl' => route('app.pos.shift.x-reading'),
                'closeUrl' => route('app.pos.shift.close'),
            ],
            'version' => '1.0.0',
        ];

        $response = response()->view('sale::pos.pwa', compact('posConfig'));
        if (!$isPrewarmShell) {
            $response->header('Cache-Control', 'no-store, private');
        }

        return $response;
    }

    public function session(Request $request)
    {
        abort_if(Gate::denies('create_pos_sales'), 403);

        $user = $request->user();
        if ($user && empty($user->api_token)) {
            $user->forceFill(['api_token' => Str::random(60)])->save();
        }

        $resumedSale = $request->boolean('consume')
            ? session()->pull('pos_resume_payload')
            : session()->get('pos_resume_payload');

        return response()->json([
            'syncToken' => $user?->api_token,
            'csrfToken' => csrf_token(),
            'canVoidSales' => Gate::allows('delete_sales'),
            'resumedSale' => $resumedSale,
            'user' => [
                'id' => $user?->id,
                'name' => $user?->name,
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    public function store(StorePosSaleRequest $request)
    {
        $sale = null;

        DB::transaction(function () use ($request, &$sale) {
            $payments = app(SalePaymentService::class);
            $checkout = app(SaleCheckoutService::class);
            $bir = $checkout->calculateSaleBir('sale', $checkout->birContext($request));
            $shippingCents = (int) round(((float) ($request->shipping_amount)) * 100, 0, PHP_ROUND_HALF_UP);
            $totals = $payments->totals($request->total_amount, $request->paid_amount);
            if (($bir['summary']['discount_type'] ?? 'none') !== 'none') {
                $totals = $payments->totals(
                    (float) $bir['summary']['net_payable'] + (float) $request->shipping_amount,
                    $request->paid_amount
                );
            }
            $customer = $request->customer_id
                ? $request->modelOrFail('customer_id', Customer::class)
                : null;
            $channel = app(SaleChannelService::class)->resolve($request->input('sale_channel'), $customer);

            $sale = Sale::create(array_merge([
                'date' => now()->format('Y-m-d'),
                'reference' => 'PSL',
                'sale_channel' => $channel->value,
                'customer_id' => $request->customer_id,
                'customer_name' => $customer?->customer_name ?? 'N/A',
                'tax_percentage' => $request->tax_percentage,
                'discount_percentage' => $request->discount_percentage,
                'shipping_amount' => $shippingCents,
                'paid_amount' => (int) round(((float) ($totals['paid'])) * 100, 0, PHP_ROUND_HALF_UP),
                'total_amount' => (int) round(((float) ($totals['total'])) * 100, 0, PHP_ROUND_HALF_UP),
                'due_amount' => (int) round(((float) ($totals['due'])) * 100, 0, PHP_ROUND_HALF_UP),
                'change_amount' => (int) round(((float) ($totals['change'])) * 100, 0, PHP_ROUND_HALF_UP),
                'status' => 'Completed',
                'payment_status' => $totals['status'],
                'payment_method' => $request->payment_method,
                'note' => $request->note,
                'tax_amount' => (int) round(((float) (Cart::instance('sale')->tax())) * 100, 0, PHP_ROUND_HALF_UP),
                'discount_amount' => (int) round(((float) (Cart::instance('sale')->discount())) * 100, 0, PHP_ROUND_HALF_UP),
                'created_by' => auth()->id()
            ], $bir['attributes']));

            app(BirInvoiceNumberService::class)->assignForSale($sale);

            $details = $checkout->createDetails($sale, 'sale');
            $checkout->deductStockForDetails($details, 'sale', (int) $sale->id, 'POS sale');

            Cart::instance('sale')->destroy();

            $appliedCents = (int) round(((float) ($totals['applied'])) * 100, 0, PHP_ROUND_HALF_UP);
            app(PaymentLedgerService::class)->reconcileSingle(
                $sale,
                SalePayment::class,
                'sale_id',
                $appliedCents,
                now()->format('Y-m-d'),
                (string) $request->payment_method
            );
        });

        toast('POS Sale Created!', 'success');
        $route = settings()->pos_redirect_route;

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
            'sale_channel' => 'nullable|string|in:b2c,b2b',
            'discount_type' => 'nullable|string|max:32',
            'beneficiary_name' => 'nullable|string|max:255',
            'beneficiary_id_no' => 'nullable|string|max:64',
            'is_20pct_sc_pwd_eligible' => 'nullable|boolean',
            'note' => 'nullable|string|max:1000',
        ]);

        $cart = Cart::instance('sale');
        if ($cart->content()->isEmpty()) {
            session()->flash('message', 'Cart is empty.');
            return redirect()->route('app.pos.index');
        }

        $checkout = app(SaleCheckoutService::class);
        $bir = $checkout->calculateSaleBir('sale', $checkout->birContext($request));
        $shipping = (float) ($validated['shipping_amount'] ?? 0);
        $total = ($bir['summary']['discount_type'] ?? 'none') !== 'none'
            ? (float) $bir['summary']['net_payable'] + $shipping
            : (float) $cart->total() + $shipping;
        $totalCents = (int) round($total * 100);

        $sale = DB::transaction(function () use ($validated, $cart, $totalCents, $checkout, $bir) {
            $customer = !empty($validated['customer_id'])
                ? Customer::find($validated['customer_id'])
                : null;
            $channel = app(SaleChannelService::class)->resolve($validated['sale_channel'] ?? null, $customer);

            $sale = Sale::create(array_merge([
                'date' => now()->format('Y-m-d'),
                'reference' => 'PSL',
                'sale_channel' => $channel->value,
                'customer_id' => $validated['customer_id'] ?? null,
                'customer_name' => $customer?->customer_name ?? 'N/A',
                'tax_percentage' => $validated['tax_percentage'] ?? 0,
                'discount_percentage' => $validated['discount_percentage'] ?? 0,
                'shipping_amount' => (int) round(((float) (((float) ($validated['shipping_amount'] ?? 0)))) * 100, 0, PHP_ROUND_HALF_UP),
                'paid_amount' => 0,
                'total_amount' => $totalCents,
                'due_amount' => $totalCents,
                'change_amount' => 0,
                'status' => 'On Hold',
                'payment_status' => 'Pending',
                'payment_method' => $validated['payment_method'] ?? 'Cash',
                'note' => $validated['note'] ?? null,
                'tax_amount' => (int) round(((float) ($cart->tax())) * 100, 0, PHP_ROUND_HALF_UP),
                'discount_amount' => (int) round(((float) ($cart->discount())) * 100, 0, PHP_ROUND_HALF_UP),
                'held_at' => now(),
                'created_by' => auth()->id(),
            ], $bir['attributes']));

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

        $resumePayload = null;

        $resumed = DB::transaction(function () use ($id, &$resumePayload) {
            $sale = Sale::with('saleDetails.product')->whereKey($id)->lockForUpdate()->firstOrFail();

            if ($sale->status !== 'On Hold') {
                return false;
            }

            $cart = Cart::instance('sale');
            $cart->destroy();

            $units = app(UnitConversionService::class);
            $pricing = app(PosPricingCalculator::class);
            $channelValue = $sale->saleChannel()->value;
            $repriceWarning = false;
            $payloadItems = [];

            foreach ($sale->saleDetails as $detail) {
                if ($detail->is_misc) {
                    $payloadItems[] = [
                        'lineId' => 'held-' . $sale->id . '-' . $detail->id,
                        'is_misc' => true,
                        'note' => $detail->product_name,
                        'amount' => (float) $detail->price,
                        'quantity' => 1,
                        'product_id' => null,
                        'unit_id' => null,
                        'unit_short_name' => '',
                        'discount' => 0,
                        'discount_type' => 'fixed',
                    ];
                    continue;
                }

                $product = $detail->product;
                if (!$product) {
                    continue;
                }

                $unitInfo = $units->resolveProductUnit($product, $detail->unit_id, $detail->unit_short_name);
                try {
                    $qty = $units->normalizeQuantity($detail->quantity, $unitInfo);
                } catch (\InvalidArgumentException $e) {
                    $qty = (float) $detail->quantity;
                }
                $lineDiscount = (float) $detail->product_discount_amount;
                $perUnitDiscount = $qty > 0 ? $lineDiscount / $qty : 0;
                $storedPrice = (float) $detail->price;
                $storedSubTotal = (float) $detail->sub_total;

                // Preserve the held quote in the server cart instead of repricing from the current catalog.
                $cart->add([
                    'id' => $product->id,
                    'name' => $detail->product_name,
                    'qty' => $qty,
                    'price' => $storedPrice,
                    'weight' => 1,
                    'options' => [
                        'product_discount' => $lineDiscount,
                        'product_discount_type' => $detail->product_discount_type ?? 'fixed',
                        'sub_total' => $storedSubTotal,
                        'code' => $detail->product_code ?? '',
                        'stock' => $product->product_quantity,
                        'unit' => $unitInfo['unit_short_name'] ?? $detail->unit_short_name,
                        'unit_id' => $unitInfo['unit_id'] ?? $detail->unit_id,
                        'unit_short_name' => $unitInfo['unit_short_name'] ?? $detail->unit_short_name,
                        'conversion_factor' => $unitInfo['conversion_factor'] ?? ((float) $detail->conversion_factor ?: 1),
                        'base_quantity' => (float) ($detail->base_quantity ?? ($qty * ($unitInfo['conversion_factor'] ?? 1))),
                        'allow_decimal' => (bool) ($unitInfo['allow_decimal'] ?? false),
                        'is_base_unit' => (bool) ($unitInfo['is_base_unit'] ?? false),
                        'product_tax' => (float) $detail->product_tax_amount,
                        'unit_price' => (float) $detail->unit_price,
                        'base_price' => (float) $detail->unit_price,
                        'wholesale_min_qty' => $unitInfo['b2b_min_qty'] ?? null,
                        'is_wholesale' => (bool) $detail->is_wholesale,
                    ],
                ]);

                $currentCalc = $pricing->calculate(
                    $product,
                    'sale',
                    $qty,
                    $perUnitDiscount,
                    'fixed',
                    null,
                    $unitInfo,
                    $channelValue
                );
                if (abs((float) $currentCalc['sub_total'] - $storedSubTotal) > 0.009) {
                    $repriceWarning = true;
                }

                $payloadItems[] = [
                    'lineId' => 'held-' . $sale->id . '-' . $detail->id,
                    'is_misc' => false,
                    'product_id' => $detail->product_id,
                    'unit_id' => $detail->unit_id,
                    'unit_short_name' => $detail->unit_short_name,
                    'quantity' => $qty,
                    'discount' => round($perUnitDiscount, 2),
                    'discount_type' => 'fixed',
                    'expected_subtotal' => $storedSubTotal,
                ];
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

            $resumePayload = [
                'resume_token' => (string) Str::uuid(),
                'id' => $sale->id,
                'reference' => $sale->reference,
                'sale_channel' => $channelValue,
                'mode' => $channelValue === 'b2b' ? 'B2B' : 'B2C',
                'tax_percentage' => (int) $sale->tax_percentage,
                'discount_percentage' => (int) $sale->discount_percentage,
                'reprice_warning' => $repriceWarning,
                'items' => $payloadItems,
            ];

            return true;
        });

        if (!$resumed) {
            toast('Only held sales can be resumed.', 'error');
            return redirect()->route('app.pos.held');
        }

        session()->put('pos_keep_cart', true);
        session()->put('pos_resume_payload', $resumePayload);
        toast('Held sale resumed.', 'success');

        return redirect()->route('app.pos.index');
    }

    public function void($id, Request $request)
    {
        abort_if(Gate::denies('delete_sales'), 403);

        $validated = $request->validate([
            'reason' => 'required|string|max:1000',
        ]);
        $reason = trim((string) $validated['reason']);

        $alreadyVoided = false;
        $sale = null;

        DB::transaction(function () use ($id, $reason, &$alreadyVoided, &$sale) {
            $sale = Sale::whereKey($id)->lockForUpdate()->firstOrFail();
            $checkout = app(SaleCheckoutService::class);

            if ($sale->voided_at !== null || $sale->status === 'Void') {
                $alreadyVoided = true;
                return;
            }

            if ($sale->hasReturns()) {
                throw ValidationException::withMessages([
                    'sale' => 'This sale has sale returns. Reverse or delete the return before voiding the sale.',
                ]);
            }

            $previous = $sale->status;
            $reversedPaidCents = (int) $sale->getRawOriginal('paid_amount');
            $reversedDueCents = (int) $sale->getRawOriginal('due_amount');
            $reversedChangeCents = (int) $sale->getRawOriginal('change_amount');
            $reversedPaymentCents = 0;
            $payments = $sale->salePayments()->get();
            foreach ($payments as $payment) {
                $reversedPaymentCents += (int) $payment->getRawOriginal('amount');
            }
            app(PaymentLedgerService::class)->reconcile($sale, SalePayment::class, 'sale_id', [], (string) $sale->date);

            if (in_array($previous, ['Shipped', 'Completed'], true)) {
                $checkout->restoreStockForSale($sale, 'Sale voided');
            }

            app(BirInvoiceNumberService::class)->recordVoidAudit($sale, $reason, auth()->id());

            $sale->update([
                'paid_amount' => 0,
                'due_amount' => 0,
                'change_amount' => 0,
            ]);

            $checkout->audit($sale, 'voided', $previous, 'Void', $reason, [
                'reversed_payment_count' => $payments->count(),
                'reversed_payment_cents' => $reversedPaymentCents,
                'reversed_paid_cents' => $reversedPaidCents,
                'reversed_due_cents' => $reversedDueCents,
                'reversed_change_cents' => $reversedChangeCents,
            ]);
        });

        $sale->refresh();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $alreadyVoided ? 'Sale is already voided.' : 'Sale voided.',
                'already_voided' => $alreadyVoided,
                'sale' => [
                    'id' => $sale->id,
                    'status' => $sale->status,
                    'payment_status' => $sale->payment_status,
                    'paid_amount' => $sale->paid_amount,
                    'due_amount' => $sale->due_amount,
                    'change_amount' => $sale->change_amount,
                    'voided_at' => $sale->voided_at,
                    'void_reason' => $sale->void_reason,
                ],
            ]);
        }

        if ($alreadyVoided) {
            toast('Sale is already voided.', 'error');
        } else {
            toast('Sale voided!', 'success');
        }

        return redirect()->back();
    }

}
