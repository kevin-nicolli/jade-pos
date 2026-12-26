<?php

namespace Modules\Purchase\Http\Controllers;

use App\Services\Payments\PaymentLedgerService;
use App\Services\Pos\CostSnapshotService;
use App\Services\Pos\StockService;
use App\Services\Pos\UnitConversionService;
use App\Support\Inbox\InboxHandoff;
use Illuminate\Http\Request;
use Modules\Purchase\DataTables\PurchaseDataTable;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\People\Entities\Supplier;
use Modules\Product\Entities\Product;
use Modules\Purchase\Entities\Purchase;
use Modules\Purchase\Entities\PurchaseDetail;
use Modules\Purchase\Entities\PurchasePayment;
use Modules\Purchase\Http\Requests\StorePurchaseRequest;
use Modules\Purchase\Http\Requests\UpdatePurchaseRequest;

class PurchaseController extends Controller
{

    public function index(PurchaseDataTable $dataTable)
    {
        abort_if(Gate::denies('access_purchases'), 403);

        return $dataTable->render('purchase::index');
    }


    public function create(Request $request)
    {
        abort_if(Gate::denies('create_purchases'), 403);

        Cart::instance('purchase')->destroy();
        $inboxId = InboxHandoff::fromRequest($request);

        return view('purchase::create', compact('inboxId'));
    }


    public function store(StorePurchaseRequest $request)
    {
        $purchase = null;

        DB::transaction(function () use ($request, &$purchase) {
            app(UnitConversionService::class)->validateCartItems('purchase');
            $stock = app(StockService::class);
            $costs = app(CostSnapshotService::class);
            $due_amount = $request->total_amount - $request->paid_amount;
            if ($due_amount == $request->total_amount) {
                $payment_status = 'Unpaid';
            } elseif ($due_amount > 0) {
                $payment_status = 'Partial';
            } else {
                $payment_status = 'Paid';
            }

            $purchase = Purchase::create([
                'date' => $request->date,
                'supplier_id' => $request->supplier_id,
                'supplier_name' => Supplier::findOrFail($request->supplier_id)->supplier_name,
                'tax_percentage' => $request->tax_percentage,
                'discount_percentage' => $request->discount_percentage,
                'shipping_amount' => (int) round(((float) ($request->shipping_amount)) * 100, 0, PHP_ROUND_HALF_UP),
                'paid_amount' => (int) round(((float) ($request->paid_amount)) * 100, 0, PHP_ROUND_HALF_UP),
                'total_amount' => (int) round(((float) ($request->total_amount)) * 100, 0, PHP_ROUND_HALF_UP),
                'due_amount' => (int) round(((float) ($due_amount)) * 100, 0, PHP_ROUND_HALF_UP),
                'status' => $request->status,
                'payment_status' => $payment_status,
                'payment_method' => $request->payment_method,
                'note' => $request->note,
                'tax_amount' => (int) round(((float) (Cart::instance('purchase')->tax())) * 100, 0, PHP_ROUND_HALF_UP),
                'discount_amount' => (int) round(((float) (Cart::instance('purchase')->discount())) * 100, 0, PHP_ROUND_HALF_UP),
                'created_by' => auth()->id()
            ]);

            $details = collect();
            foreach (Cart::instance('purchase')->content() as $cart_item) {
                $unit = app(UnitConversionService::class)->cartUnitFields($cart_item);
                $details->push(PurchaseDetail::create(array_merge([
                    'purchase_id' => $purchase->id,
                    'product_id' => $cart_item->id,
                    'product_name' => $cart_item->name,
                    'product_code' => $cart_item->options->code,
                    'price' => (int) round(((float) ($cart_item->price)) * 100, 0, PHP_ROUND_HALF_UP),
                    'unit_price' => (int) round(((float) ($cart_item->options->unit_price)) * 100, 0, PHP_ROUND_HALF_UP),
                    'sub_total' => (int) round(((float) ($cart_item->options->sub_total)) * 100, 0, PHP_ROUND_HALF_UP),
                    'product_discount_amount' => (int) round(((float) ($cart_item->options->product_discount)) * 100, 0, PHP_ROUND_HALF_UP),
                    'product_discount_type' => $cart_item->options->product_discount_type,
                    'product_tax_amount' => (int) round(((float) ($cart_item->options->product_tax)) * 100, 0, PHP_ROUND_HALF_UP),
                    'unit_cost' => $costs->purchaseUnitCostCents($cart_item, $unit),
                ], $unit)));
            }

            if ($request->status == 'Completed') {
                $stock->applyDetailLines($details, 1, 'purchase', (int) $purchase->id, ['reason' => 'Purchase']);
            }

            Cart::instance('purchase')->destroy();

            $paidCents = (int) $purchase->getRawOriginal('paid_amount');
            app(PaymentLedgerService::class)->reconcileSingle(
                $purchase,
                PurchasePayment::class,
                'purchase_id',
                $paidCents,
                (string) $request->date,
                (string) $request->payment_method
            );
        });

        toast('Purchase Created!', 'success');

        InboxHandoff::flashReviewed(InboxHandoff::fromRequest($request), 'purchase', $purchase?->id);

        return redirect()->route('purchases.index');
    }


    public function show(Purchase $purchase)
    {
        abort_if(Gate::denies('show_purchases'), 403);

        $supplier = Supplier::findOrFail($purchase->supplier_id);

        return view('purchase::show', compact('purchase', 'supplier'));
    }


    public function edit(Purchase $purchase)
    {
        abort_if(Gate::denies('edit_purchases'), 403);

        $purchase_details = $purchase->purchaseDetails;

        Cart::instance('purchase')->destroy();

        $cart = Cart::instance('purchase');

        foreach ($purchase_details as $purchase_detail) {
            $unit = app(UnitConversionService::class)->detailUnitFields($purchase_detail);
            $cart->add([
                'id' => $purchase_detail->product_id,
                'name' => $purchase_detail->product_name,
                'qty' => $unit['quantity'],
                'price' => $purchase_detail->price,
                'weight' => 1,
                'options' => array_merge([
                    'product_discount' => $purchase_detail->product_discount_amount,
                    'product_discount_type' => $purchase_detail->product_discount_type,
                    'sub_total' => $purchase_detail->sub_total,
                    'code' => $purchase_detail->product_code,
                    'stock' => Product::findOrFail($purchase_detail->product_id)->product_quantity,
                    'product_tax' => $purchase_detail->product_tax_amount,
                    'unit_price' => $purchase_detail->unit_price,
                    'unit' => $unit['unit_short_name'],
                ], $unit)
            ]);
        }

        return view('purchase::edit', compact('purchase'));
    }


    public function update(UpdatePurchaseRequest $request, Purchase $purchase)
    {
        DB::transaction(function () use ($request, $purchase) {
            $purchase = Purchase::whereKey($purchase->getKey())->lockForUpdate()->firstOrFail();
            app(UnitConversionService::class)->validateCartItems('purchase');
            $stock = app(StockService::class);
            $costs = app(CostSnapshotService::class);
            $due_amount = $request->total_amount - $request->paid_amount;
            $paidCents = (int) round(((float) ($request->paid_amount)) * 100, 0, PHP_ROUND_HALF_UP);
            if ($due_amount == $request->total_amount) {
                $payment_status = 'Unpaid';
            } elseif ($due_amount > 0) {
                $payment_status = 'Partial';
            } else {
                $payment_status = 'Paid';
            }

            $oldDetails = $purchase->purchaseDetails()->get();
            if ($purchase->status == 'Completed') {
                $stock->applyDetailLines($oldDetails, -1, 'purchase', (int) $purchase->id, ['reason' => 'Purchase updated']);
            }
            foreach ($oldDetails as $purchase_detail) {
                $purchase_detail->delete();
            }

            $purchase->update([
                'date' => $request->date,
                'reference' => $request->reference,
                'supplier_id' => $request->supplier_id,
                'supplier_name' => Supplier::findOrFail($request->supplier_id)->supplier_name,
                'tax_percentage' => $request->tax_percentage,
                'discount_percentage' => $request->discount_percentage,
                'shipping_amount' => (int) round(((float) ($request->shipping_amount)) * 100, 0, PHP_ROUND_HALF_UP),
                'paid_amount' => $paidCents,
                'total_amount' => (int) round(((float) ($request->total_amount)) * 100, 0, PHP_ROUND_HALF_UP),
                'due_amount' => (int) round(((float) ($due_amount)) * 100, 0, PHP_ROUND_HALF_UP),
                'status' => $request->status,
                'payment_status' => $payment_status,
                'payment_method' => $request->payment_method,
                'note' => $request->note,
                'tax_amount' => (int) round(((float) (Cart::instance('purchase')->tax())) * 100, 0, PHP_ROUND_HALF_UP),
                'discount_amount' => (int) round(((float) (Cart::instance('purchase')->discount())) * 100, 0, PHP_ROUND_HALF_UP),
                'updated_by' => auth()->id()
            ]);

            $details = collect();
            foreach (Cart::instance('purchase')->content() as $cart_item) {
                $unit = app(UnitConversionService::class)->cartUnitFields($cart_item);
                $details->push(PurchaseDetail::create(array_merge([
                    'purchase_id' => $purchase->id,
                    'product_id' => $cart_item->id,
                    'product_name' => $cart_item->name,
                    'product_code' => $cart_item->options->code,
                    'price' => (int) round(((float) ($cart_item->price)) * 100, 0, PHP_ROUND_HALF_UP),
                    'unit_price' => (int) round(((float) ($cart_item->options->unit_price)) * 100, 0, PHP_ROUND_HALF_UP),
                    'sub_total' => (int) round(((float) ($cart_item->options->sub_total)) * 100, 0, PHP_ROUND_HALF_UP),
                    'product_discount_amount' => (int) round(((float) ($cart_item->options->product_discount)) * 100, 0, PHP_ROUND_HALF_UP),
                    'product_discount_type' => $cart_item->options->product_discount_type,
                    'product_tax_amount' => (int) round(((float) ($cart_item->options->product_tax)) * 100, 0, PHP_ROUND_HALF_UP),
                    'unit_cost' => $costs->purchaseUnitCostCents($cart_item, $unit),
                ], $unit)));
            }

            if ($request->status == 'Completed') {
                $stock->applyDetailLines($details, 1, 'purchase', (int) $purchase->id, ['reason' => 'Purchase']);
            }

            app(PaymentLedgerService::class)->reconcileSingle(
                $purchase,
                PurchasePayment::class,
                'purchase_id',
                $paidCents,
                (string) $request->date,
                (string) $request->payment_method
            );
            Cart::instance('purchase')->destroy();
        });

        toast('Purchase Updated!', 'info');

        return redirect()->route('purchases.index');
    }


    public function destroy(Purchase $purchase)
    {
        abort_if(Gate::denies('delete_purchases'), 403);

        DB::transaction(function () use ($purchase) {
            $purchase = Purchase::whereKey($purchase->getKey())->lockForUpdate()->firstOrFail();
            if ($purchase->status == 'Completed') {
                app(StockService::class)->applyDetailLines(
                    $purchase->purchaseDetails()->get(),
                    -1,
                    'purchase',
                    (int) $purchase->id,
                    ['reason' => 'Purchase deleted']
                );
            }

            app(PaymentLedgerService::class)->reconcile($purchase, PurchasePayment::class, 'purchase_id', [], (string) $purchase->date);

            $purchase->updated_by = auth()->id();
            $purchase->save();
            $purchase->delete();
        });

        toast('Purchase Deleted!', 'warning');

        return redirect()->route('purchases.index');
    }

}
