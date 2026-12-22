<?php

namespace Modules\Sale\Http\Controllers;

use App\Services\BirInvoiceNumberService;
use App\Services\Payments\PaymentLedgerService;
use App\Services\Pos\SaleCheckoutService;
use App\Services\Pos\SalePaymentService;
use App\Services\Sales\SaleChannelService;
use App\Services\Pos\UnitConversionService;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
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
                'sale_channel' => $channel->value,
                'date' => $request->date,
                'customer_id' => $request->customer_id,
                'customer_name' => $customer?->customer_name ?? 'N/A',
                'tax_percentage' => $request->tax_percentage,
                'discount_percentage' => $request->discount_percentage,
                'shipping_amount' => $shippingCents,
                'paid_amount' => (int) round(((float) ($totals['paid'])) * 100, 0, PHP_ROUND_HALF_UP),
                'total_amount' => (int) round(((float) ($totals['total'])) * 100, 0, PHP_ROUND_HALF_UP),
                'due_amount' => (int) round(((float) ($totals['due'])) * 100, 0, PHP_ROUND_HALF_UP),
                'change_amount' => (int) round(((float) ($totals['change'])) * 100, 0, PHP_ROUND_HALF_UP),
                'status' => $request->status,
                'payment_status' => $totals['status'],
                'payment_method' => $request->payment_method,
                'note' => $request->note,
                'tax_amount' => (int) round(((float) (Cart::instance('sale')->tax())) * 100, 0, PHP_ROUND_HALF_UP),
                'discount_amount' => (int) round(((float) (Cart::instance('sale')->discount())) * 100, 0, PHP_ROUND_HALF_UP),
                'created_by' => auth()->id()
            ], $bir['attributes']));

            app(BirInvoiceNumberService::class)->assignForSale($sale);

            $details = $checkout->createDetails($sale, 'sale');
            if (in_array($request->status, ['Shipped', 'Completed'], true)) {
                $checkout->deductStockForDetails($details, 'sale', (int) $sale->id, 'Sale');
            }

            Cart::instance('sale')->destroy();

            $appliedCents = (int) round(((float) ($totals['applied'])) * 100, 0, PHP_ROUND_HALF_UP);
            app(PaymentLedgerService::class)->reconcileSingle(
                $sale,
                SalePayment::class,
                'sale_id',
                $appliedCents,
                (string) $request->date,
                (string) $request->payment_method
            );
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
            $sale = Sale::whereKey($sale->getKey())->lockForUpdate()->firstOrFail();

            if ($sale->hasReturns()) {
                throw ValidationException::withMessages([
                    'sale' => 'This sale has sale returns. Reverse or delete the return before deleting the sale.',
                ]);
            }

            $previousStatus = $sale->status;
            $before = $this->auditTotals($sale);
            $payments = $sale->salePayments()->get();
            $reversedPaymentCents = 0;
            foreach ($payments as $payment) {
                $reversedPaymentCents += (int) $payment->getRawOriginal('amount');
            }

            if (in_array($sale->status, ['Shipped', 'Completed'], true)) {
                $checkout->restoreStockForSale($sale, 'Sale deleted');
            }

            $sale->updated_by = auth()->id();
            $sale->save();
            app(PaymentLedgerService::class)->reconcile($sale, SalePayment::class, 'sale_id', [], (string) $sale->date);
            $sale->delete();

            $checkout->audit($sale, 'deleted', $previousStatus, null, $this->auditReason('Sale deleted'), [
                'before' => $before,
                'after' => null,
                'reversed_payment_count' => $payments->count(),
                'reversed_payment_cents' => $reversedPaymentCents,
            ]);
        });

        toast('Sale Deleted!', 'warning');

        return redirect()->route('sales.index');
    }

    public function update(UpdateSaleRequest $request, Sale $sale)
    {
        DB::transaction(function () use ($request, $sale) {
            $payments = app(SalePaymentService::class);
            $checkout = app(SaleCheckoutService::class);
            $sale = Sale::whereKey($sale->getKey())->lockForUpdate()->firstOrFail();

            if ($sale->status === 'Void' || $sale->voided_at !== null) {
                throw ValidationException::withMessages([
                    'sale' => 'Void sales cannot be edited.',
                ]);
            }

            if ($sale->hasReturns()) {
                throw ValidationException::withMessages([
                    'sale' => 'This sale has sale returns. Reverse or delete the return before editing the sale.',
                ]);
            }

            $previousStatus = $sale->status;
            $before = $this->auditTotals($sale);
            $bir = $checkout->calculateSaleBir('sale', $checkout->birContext($request, $sale));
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
            $channel = app(SaleChannelService::class)->resolveForUpdate($request->input('sale_channel'), $customer, $sale);

            if (in_array($sale->status, ['Shipped', 'Completed'], true)) {
                $checkout->restoreStockForSale($sale, 'Sale updated');
            }

            foreach ($sale->saleDetails()->get() as $sale_detail) {
                $sale_detail->delete();
            }

            $sale->update(array_merge([
                'sale_channel' => $channel->value,
                'date' => $request->date,
                'reference' => $request->reference,
                'customer_id' => $request->customer_id,
                'customer_name' => $customer?->customer_name ?? 'N/A',
                'tax_percentage' => $request->tax_percentage,
                'discount_percentage' => $request->discount_percentage,
                'shipping_amount' => (int) round(((float) ($request->shipping_amount)) * 100, 0, PHP_ROUND_HALF_UP),
                'paid_amount' => (int) round(((float) ($totals['paid'])) * 100, 0, PHP_ROUND_HALF_UP),
                'total_amount' => (int) round(((float) ($totals['total'])) * 100, 0, PHP_ROUND_HALF_UP),
                'due_amount' => (int) round(((float) ($totals['due'])) * 100, 0, PHP_ROUND_HALF_UP),
                'change_amount' => (int) round(((float) ($totals['change'])) * 100, 0, PHP_ROUND_HALF_UP),
                'status' => $request->status,
                'payment_status' => $totals['status'],
                'payment_method' => $request->payment_method,
                'note' => $request->note,
                'tax_amount' => (int) round(((float) (Cart::instance('sale')->tax())) * 100, 0, PHP_ROUND_HALF_UP),
                'discount_amount' => (int) round(((float) (Cart::instance('sale')->discount())) * 100, 0, PHP_ROUND_HALF_UP),
                'updated_by' => auth()->id()
            ], $bir['attributes']));

            $details = $checkout->createDetails($sale, 'sale');
            if (in_array($request->status, ['Shipped', 'Completed'], true)) {
                $checkout->deductStockForDetails($details, 'sale', (int) $sale->id, 'Sale');
            }

            $appliedCents = (int) round(((float) ($totals['applied'])) * 100, 0, PHP_ROUND_HALF_UP);
            app(PaymentLedgerService::class)->reconcileSingle(
                $sale,
                SalePayment::class,
                'sale_id',
                $appliedCents,
                (string) $request->date,
                (string) $request->payment_method
            );

            $after = $this->auditTotals($sale->fresh());
            $checkout->audit($sale, 'updated', $previousStatus, $sale->status, $this->auditReason('Sale updated'), [
                'before' => $before,
                'after' => $after,
                'total_amount_before' => $before['total_amount'],
                'total_amount_after' => $after['total_amount'],
                'paid_amount_before' => $before['paid_amount'],
                'paid_amount_after' => $after['paid_amount'],
            ]);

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
            $unit = app(UnitConversionService::class)->detailUnitFields($sale_detail);
            $cart->add([
                'id' => $sale_detail->product_id,
                'name' => $sale_detail->product_name,
                'qty' => $unit['quantity'],
                'price' => $sale_detail->price,
                'weight' => 1,
                'options' => array_merge([
                    'product_discount' => $sale_detail->product_discount_amount,
                    'product_discount_type' => $sale_detail->product_discount_type,
                    'sub_total' => $sale_detail->sub_total,
                    'code' => $sale_detail->product_code,
                    'stock' => Product::findOrFail($sale_detail->product_id)->product_quantity,
                    'product_tax' => $sale_detail->product_tax_amount,
                    'unit_price' => $sale_detail->unit_price,
                    'unit' => $unit['unit_short_name'],
                    'sale_channel' => $sale->saleChannel()->value,
                ], $unit)
            ]);
        }

        return view('sale::edit', compact('sale'));
    }

    private function auditTotals(Sale $sale): array
    {
        $paymentTotal = (int) DB::table('sale_payments')
            ->where('sale_id', $sale->id)
            ->whereNull('deleted_at')
            ->sum('amount');

        return [
            'total_amount' => (int) $sale->getRawOriginal('total_amount'),
            'paid_amount' => (int) $sale->getRawOriginal('paid_amount'),
            'due_amount' => (int) $sale->getRawOriginal('due_amount'),
            'change_amount' => (int) $sale->getRawOriginal('change_amount'),
            'payment_total' => $paymentTotal,
            'status' => $sale->status,
        ];
    }

    private function auditReason(string $default): string
    {
        foreach (['reason', 'audit_reason'] as $key) {
            $value = request()->input($key);
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return $default;
    }

}
