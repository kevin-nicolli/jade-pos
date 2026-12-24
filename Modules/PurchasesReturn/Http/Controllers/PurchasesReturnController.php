<?php

namespace Modules\PurchasesReturn\Http\Controllers;

use App\Services\Payments\PaymentLedgerService;
use App\Services\Pos\CostSnapshotService;
use App\Services\Pos\StockService;
use App\Services\Pos\UnitConversionService;
use Modules\PurchasesReturn\DataTables\PurchaseReturnsDataTable;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\People\Entities\Supplier;
use Modules\Product\Entities\Product;
use Modules\PurchasesReturn\Entities\PurchaseReturn;
use Modules\PurchasesReturn\Entities\PurchaseReturnDetail;
use Modules\PurchasesReturn\Entities\PurchaseReturnPayment;
use Modules\PurchasesReturn\Http\Requests\StorePurchaseReturnRequest;
use Modules\PurchasesReturn\Http\Requests\UpdatePurchaseReturnRequest;

class PurchasesReturnController extends Controller
{

    public function index(PurchaseReturnsDataTable $dataTable) {
        abort_if(Gate::denies('access_purchase_returns'), 403);

        return $dataTable->render('purchasesreturn::index');
    }


    public function create() {
        abort_if(Gate::denies('create_purchase_returns'), 403);

        Cart::instance('purchase_return')->destroy();

        return view('purchasesreturn::create');
    }


    public function store(StorePurchaseReturnRequest $request) {
        DB::transaction(function () use ($request) {
            app(UnitConversionService::class)->validateCartItems('purchase_return', true);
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

            $purchase_return = PurchaseReturn::create([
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
                'tax_amount' => (int) round(((float) (Cart::instance('purchase_return')->tax())) * 100, 0, PHP_ROUND_HALF_UP),
                'discount_amount' => (int) round(((float) (Cart::instance('purchase_return')->discount())) * 100, 0, PHP_ROUND_HALF_UP),
                'created_by' => auth()->id()
            ]);

            $details = collect();
            foreach (Cart::instance('purchase_return')->content() as $cart_item) {
                $unit = app(UnitConversionService::class)->cartUnitFields($cart_item);
                $details->push(PurchaseReturnDetail::create(array_merge([
                    'purchase_return_id' => $purchase_return->id,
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

            if ($request->status == 'Shipped' || $request->status == 'Completed') {
                $stock->applyDetailLines($details, -1, 'purchase_return', (int) $purchase_return->id, ['reason' => 'Purchase return']);
            }

            Cart::instance('purchase_return')->destroy();

            $paidCents = (int) $purchase_return->getRawOriginal('paid_amount');
            app(PaymentLedgerService::class)->reconcileSingle(
                $purchase_return,
                PurchaseReturnPayment::class,
                'purchase_return_id',
                $paidCents,
                (string) $request->date,
                (string) $request->payment_method
            );
        });

        toast('Purchase Return Created!', 'success');

        return redirect()->route('purchase-returns.index');
    }


    public function show(PurchaseReturn $purchase_return) {
        abort_if(Gate::denies('show_purchase_returns'), 403);

        $supplier = Supplier::findOrFail($purchase_return->supplier_id);

        return view('purchasesreturn::show', compact('purchase_return', 'supplier'));
    }


    public function edit(PurchaseReturn $purchase_return) {
        abort_if(Gate::denies('edit_purchase_returns'), 403);

        $purchase_return_details = $purchase_return->purchaseReturnDetails;

        Cart::instance('purchase_return')->destroy();

        $cart = Cart::instance('purchase_return');

        foreach ($purchase_return_details as $purchase_return_detail) {
            $unit = app(UnitConversionService::class)->detailUnitFields($purchase_return_detail);
            $cart->add([
                'id'      => $purchase_return_detail->product_id,
                'name'    => $purchase_return_detail->product_name,
                'qty'     => $unit['quantity'],
                'price'   => $purchase_return_detail->price,
                'weight'  => 1,
                'options' => array_merge([
                    'product_discount' => $purchase_return_detail->product_discount_amount,
                    'product_discount_type' => $purchase_return_detail->product_discount_type,
                    'sub_total'   => $purchase_return_detail->sub_total,
                    'code'        => $purchase_return_detail->product_code,
                    'stock'       => Product::findOrFail($purchase_return_detail->product_id)->product_quantity,
                    'product_tax' => $purchase_return_detail->product_tax_amount,
                    'unit_price'  => $purchase_return_detail->unit_price,
                    'unit'        => $unit['unit_short_name'],
                ], $unit)
            ]);
        }

        return view('purchasesreturn::edit', compact('purchase_return'));
    }


    public function update(UpdatePurchaseReturnRequest $request, PurchaseReturn $purchase_return) {
        DB::transaction(function () use ($request, $purchase_return) {
            $purchase_return = PurchaseReturn::whereKey($purchase_return->getKey())->lockForUpdate()->firstOrFail();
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

            $oldDetails = $purchase_return->purchaseReturnDetails()->get();
            if ($purchase_return->status == 'Shipped' || $purchase_return->status == 'Completed') {
                $stock->applyDetailLines($oldDetails, 1, 'purchase_return', (int) $purchase_return->id, ['reason' => 'Purchase return updated']);
            }
            app(UnitConversionService::class)->validateCartItems('purchase_return', true);
            foreach ($oldDetails as $purchase_return_detail) {
                $purchase_return_detail->delete();
            }

            $purchase_return->update([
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
                'tax_amount' => (int) round(((float) (Cart::instance('purchase_return')->tax())) * 100, 0, PHP_ROUND_HALF_UP),
                'discount_amount' => (int) round(((float) (Cart::instance('purchase_return')->discount())) * 100, 0, PHP_ROUND_HALF_UP),
                'updated_by' => auth()->id()

            ]);

            $details = collect();
            foreach (Cart::instance('purchase_return')->content() as $cart_item) {
                $unit = app(UnitConversionService::class)->cartUnitFields($cart_item);
                $details->push(PurchaseReturnDetail::create(array_merge([
                    'purchase_return_id' => $purchase_return->id,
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

            if ($request->status == 'Shipped' || $request->status == 'Completed') {
                $stock->applyDetailLines($details, -1, 'purchase_return', (int) $purchase_return->id, ['reason' => 'Purchase return']);
            }

            app(PaymentLedgerService::class)->reconcileSingle(
                $purchase_return,
                PurchaseReturnPayment::class,
                'purchase_return_id',
                $paidCents,
                (string) $request->date,
                (string) $request->payment_method
            );
            Cart::instance('purchase_return')->destroy();
        });

        toast('Purchase Return Updated!', 'info');

        return redirect()->route('purchase-returns.index');
    }


    public function destroy(PurchaseReturn $purchase_return) {
        abort_if(Gate::denies('delete_purchase_returns'), 403);

        DB::transaction(function () use ($purchase_return) {
            $purchase_return = PurchaseReturn::whereKey($purchase_return->getKey())->lockForUpdate()->firstOrFail();
            if ($purchase_return->status == 'Shipped' || $purchase_return->status == 'Completed') {
                app(StockService::class)->applyDetailLines(
                    $purchase_return->purchaseReturnDetails()->get(),
                    1,
                    'purchase_return',
                    (int) $purchase_return->id,
                    ['reason' => 'Purchase return deleted']
                );
            }

            app(PaymentLedgerService::class)->reconcile(
                $purchase_return,
                PurchaseReturnPayment::class,
                'purchase_return_id',
                [],
                (string) $purchase_return->date
            );

            $purchase_return->updated_by = auth()->id();
            $purchase_return->save();
            $purchase_return->delete();
        });

        toast('Purchase Return Deleted!', 'warning');

        return redirect()->route('purchase-returns.index');
    }

}
