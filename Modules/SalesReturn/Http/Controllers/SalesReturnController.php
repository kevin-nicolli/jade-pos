<?php

namespace Modules\SalesReturn\Http\Controllers;

use App\Services\BirInvoiceNumberService;
use App\Services\Payments\PaymentLedgerService;
use App\Services\Pos\CostSnapshotService;
use App\Services\Pos\StockService;
use App\Services\Pos\UnitConversionService;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Modules\People\Entities\Customer;
use Modules\Product\Entities\Product;
use Modules\SalesReturn\DataTables\SaleReturnsDataTable;
use Modules\SalesReturn\Entities\SaleReturn;
use Modules\SalesReturn\Entities\SaleReturnDetail;
use Modules\SalesReturn\Entities\SaleReturnPayment;
use Modules\SalesReturn\Http\Requests\StoreSaleReturnRequest;
use Modules\SalesReturn\Http\Requests\UpdateSaleReturnRequest;

class SalesReturnController extends Controller
{
    public function index(SaleReturnsDataTable $dataTable)
    {
        abort_if(Gate::denies('access_sale_returns'), 403);

        return $dataTable->render('salesreturn::index');
    }

    public function store(StoreSaleReturnRequest $request)
    {
        DB::transaction(function () use ($request) {
            app(UnitConversionService::class)->validateCartItems('sale_return');
            $costs = app(CostSnapshotService::class);
            $due_amount = $request->total_amount - $request->paid_amount;

            if ($due_amount == $request->total_amount) {
                $payment_status = 'Unpaid';
            } elseif ($due_amount > 0) {
                $payment_status = 'Partial';
            } else {
                $payment_status = 'Paid';
            }

            $condition = $costs->resolveConditionInput($request, 'resellable');
            $restock = $costs->resolveRestockInput($request, $condition, true);
            $saleId = $request->input('sale_id') !== null ? (int) $request->input('sale_id') : null;

            $sale_return = SaleReturn::create([
                'date' => $request->date,
                'sale_id' => $saleId,
                'return_condition' => $condition,
                'restock' => $restock,
                'customer_id' => $request->customer_id,
                'customer_name' => $request->customer_id ? Customer::findOrFail($request->customer_id)->customer_name : 'N/A',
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
                'tax_amount' => (int) round(((float) (Cart::instance('sale_return')->tax())) * 100, 0, PHP_ROUND_HALF_UP),
                'discount_amount' => (int) round(((float) (Cart::instance('sale_return')->discount())) * 100, 0, PHP_ROUND_HALF_UP),
                'created_by' => auth()->id(),
            ]);

            $details = $this->createDetails($sale_return, $saleId, $condition, $restock);

            if ($request->status == 'Completed') {
                $this->restockDetails($details, $sale_return, 1, 'Sale return');
            }

            Cart::instance('sale_return')->destroy();

            $paidCents = (int) $sale_return->getRawOriginal('paid_amount');
            app(PaymentLedgerService::class)->reconcileSingle(
                $sale_return,
                SaleReturnPayment::class,
                'sale_return_id',
                $paidCents,
                (string) $request->date,
                (string) $request->payment_method
            );

            app(BirInvoiceNumberService::class)->recordReturnAudit($sale_return);
        });

        toast('Sale Return Created!', 'success');

        return redirect()->route('sale-returns.index');
    }

    public function create()
    {
        abort_if(Gate::denies('create_sale_returns'), 403);

        Cart::instance('sale_return')->destroy();

        return view('salesreturn::create');
    }

    public function destroy(SaleReturn $sale_return)
    {
        abort_if(Gate::denies('delete_sale_returns'), 403);

        DB::transaction(function () use ($sale_return) {
            $sale_return = SaleReturn::whereKey($sale_return->getKey())->lockForUpdate()->firstOrFail();

            if ($sale_return->status == 'Completed') {
                $this->restockDetails($sale_return->saleReturnDetails()->get(), $sale_return, -1, 'Sale return deleted');
            }

            app(PaymentLedgerService::class)->reconcile(
                $sale_return,
                SaleReturnPayment::class,
                'sale_return_id',
                [],
                (string) $sale_return->date
            );

            $sale_return->updated_by = auth()->id();
            $sale_return->save();
            $sale_return->delete();
        });

        toast('Sale Return Deleted!', 'warning');

        return redirect()->route('sale-returns.index');
    }

    public function update(UpdateSaleReturnRequest $request, SaleReturn $sale_return)
    {
        DB::transaction(function () use ($request, $sale_return) {
            $sale_return = SaleReturn::whereKey($sale_return->getKey())->lockForUpdate()->firstOrFail();
            app(UnitConversionService::class)->validateCartItems('sale_return');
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

            $condition = $costs->resolveConditionInput($request, $sale_return->return_condition ?? 'resellable');
            $restock = $costs->resolveRestockInput($request, $condition, (bool) ($sale_return->restock ?? true));
            $saleId = $request->has('sale_id')
                ? ($request->input('sale_id') !== null ? (int) $request->input('sale_id') : null)
                : ($sale_return->sale_id !== null ? (int) $sale_return->sale_id : null);
            $this->lockSale($saleId);

            $oldDetails = $sale_return->saleReturnDetails()->get();
            if ($sale_return->status == 'Completed') {
                $this->restockDetails($oldDetails, $sale_return, -1, 'Sale return updated');
            }
            foreach ($oldDetails as $sale_return_detail) {
                $sale_return_detail->delete();
            }

            $sale_return->update([
                'date' => $request->date,
                'reference' => $request->reference,
                'sale_id' => $saleId,
                'return_condition' => $condition,
                'restock' => $restock,
                'customer_id' => $request->customer_id,
                'customer_name' => $request->customer_id ? Customer::findOrFail($request->customer_id)->customer_name : 'N/A',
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
                'tax_amount' => (int) round(((float) (Cart::instance('sale_return')->tax())) * 100, 0, PHP_ROUND_HALF_UP),
                'discount_amount' => (int) round(((float) (Cart::instance('sale_return')->discount())) * 100, 0, PHP_ROUND_HALF_UP),
                'updated_by' => auth()->id(),
            ]);

            $details = $this->createDetails($sale_return, $saleId, $condition, $restock);

            if ($request->status == 'Completed') {
                $this->restockDetails($details, $sale_return, 1, 'Sale return');
            }

            app(PaymentLedgerService::class)->reconcileSingle(
                $sale_return,
                SaleReturnPayment::class,
                'sale_return_id',
                $paidCents,
                (string) $request->date,
                (string) $request->payment_method
            );

            Cart::instance('sale_return')->destroy();
        });

        toast('Sale Return Updated!', 'info');

        return redirect()->route('sale-returns.index');
    }

    public function show(SaleReturn $sale_return)
    {
        abort_if(Gate::denies('show_sale_returns'), 403);

        $customer = Customer::findOrFail($sale_return->customer_id);

        return view('salesreturn::show', compact('sale_return', 'customer'));
    }

    public function edit(SaleReturn $sale_return)
    {
        abort_if(Gate::denies('edit_sale_returns'), 403);

        $sale_return_details = $sale_return->saleReturnDetails;

        Cart::instance('sale_return')->destroy();

        $cart = Cart::instance('sale_return');

        foreach ($sale_return_details as $sale_return_detail) {
            $unit = app(UnitConversionService::class)->detailUnitFields($sale_return_detail);
            $product = Product::find($sale_return_detail->product_id);
            $cart->add([
                'id' => $sale_return_detail->product_id,
                'name' => $sale_return_detail->product_name,
                'qty' => $unit['quantity'],
                'price' => $sale_return_detail->price,
                'weight' => 1,
                'options' => array_merge([
                    'product_discount' => $sale_return_detail->product_discount_amount,
                    'product_discount_type' => $sale_return_detail->product_discount_type,
                    'sub_total' => $sale_return_detail->sub_total,
                    'code' => $sale_return_detail->product_code,
                    'stock' => $product?->product_quantity ?? 0,
                    'product_tax' => $sale_return_detail->product_tax_amount,
                    'unit_price' => $sale_return_detail->unit_price,
                    'unit' => $unit['unit_short_name'],
                    'unit_cost' => $sale_return_detail->unit_cost,
                    'sale_detail_id' => $sale_return_detail->sale_detail_id,
                ], $unit),
            ]);
        }

        return view('salesreturn::edit', compact('sale_return'));
    }

    private function createDetails(SaleReturn $saleReturn, ?int $saleId, string $condition, bool $restock): Collection
    {
        $details = collect();
        $costs = app(CostSnapshotService::class);
        $saleDetails = collect();
        $remainingByDetail = [];

        if ($saleId !== null) {
            $this->lockSale($saleId);
            $saleDetails = DB::table('sale_details')->where('sale_id', $saleId)->orderBy('id')->get();
            $priorReturns = DB::table('sale_return_details as srd')
                ->join('sale_returns as sr', 'sr.id', '=', 'srd.sale_return_id')
                ->whereNull('sr.deleted_at')
                ->where('sr.id', '!=', $saleReturn->id)
                ->whereIn('srd.sale_detail_id', $saleDetails->pluck('id')->all())
                ->get(['srd.sale_detail_id', 'srd.base_quantity', 'srd.quantity', 'srd.conversion_factor']);

            $priorByDetail = [];
            foreach ($priorReturns as $prior) {
                $factor = (float) ($prior->conversion_factor ?? 1);
                if ($factor <= 0) {
                    $factor = 1.0;
                }
                $base = $prior->base_quantity !== null && (float) $prior->base_quantity > 0
                    ? (float) $prior->base_quantity
                    : (float) $prior->quantity * $factor;
                $detailId = (int) $prior->sale_detail_id;
                $priorByDetail[$detailId] = round(($priorByDetail[$detailId] ?? 0.0) + $base, 3);
            }

            foreach ($saleDetails as $saleDetail) {
                $soldBase = $this->saleDetailBaseQuantity($saleDetail);
                $remaining = round($soldBase - ($priorByDetail[(int) $saleDetail->id] ?? 0.0), 3);
                $remainingByDetail[(int) $saleDetail->id] = max(0.0, $remaining);
            }
        }

        foreach (Cart::instance('sale_return')->content() as $cart_item) {
            $explicitDetailId = $cart_item->options->sale_detail_id ?? null;
            if ($saleId === null && $explicitDetailId !== null) {
                throw ValidationException::withMessages([
                    'sale_id' => 'A valid sale is required when linking a sale detail.',
                ]);
            }

            $unit = app(UnitConversionService::class)->cartUnitFields($cart_item);
            $lineBase = round((float) ($unit['base_quantity'] ?? 0), 3);
            $linked = $this->linkedSaleDetail($saleDetails, $cart_item, $unit, $remainingByDetail);

            if ($saleId !== null) {
                if (!$linked) {
                    $message = $explicitDetailId !== null
                        ? 'Selected sale detail does not belong to the selected sale.'
                        : 'Product ' . $cart_item->name . ' is not part of the selected sale.';
                    throw ValidationException::withMessages(['quantities' => $message]);
                }

                $detailId = (int) $linked->id;
                $available = (float) ($remainingByDetail[$detailId] ?? 0.0);
                if ($lineBase <= 0 || $lineBase > $available + 0.0001) {
                    throw ValidationException::withMessages([
                        'quantities' => 'Return quantity for ' . $cart_item->name . ' exceeds the remaining sold quantity of ' . $this->formatQuantity($available) . ' base units.',
                    ]);
                }

                $remainingByDetail[$detailId] = round($available - $lineBase, 3);
            }

            $costCents = $linked && $linked->unit_cost !== null
                ? (int) $linked->unit_cost
                : $costs->productRawCostCents((int) $cart_item->id);

            $details->push(SaleReturnDetail::create(array_merge([
                'sale_return_id' => $saleReturn->id,
                'sale_detail_id' => $linked?->id,
                'product_id' => $cart_item->id,
                'product_name' => $cart_item->name,
                'product_code' => $cart_item->options->code,
                'price' => (int) round(((float) ($cart_item->price)) * 100, 0, PHP_ROUND_HALF_UP),
                'unit_price' => (int) round(((float) ($cart_item->options->unit_price)) * 100, 0, PHP_ROUND_HALF_UP),
                'sub_total' => (int) round(((float) ($cart_item->options->sub_total)) * 100, 0, PHP_ROUND_HALF_UP),
                'product_discount_amount' => (int) round(((float) ($cart_item->options->product_discount)) * 100, 0, PHP_ROUND_HALF_UP),
                'product_discount_type' => $cart_item->options->product_discount_type,
                'product_tax_amount' => (int) round(((float) ($cart_item->options->product_tax)) * 100, 0, PHP_ROUND_HALF_UP),
                'unit_cost' => $costCents,
                'return_condition' => $condition,
                'restock' => $restock,
            ], $unit)));
        }

        return $details;
    }

    private function linkedSaleDetail(Collection $saleDetails, object $cartItem, array $unit, array $remainingByDetail = []): ?object
    {
        $productId = (int) ($cartItem->id ?? 0);
        $candidates = $saleDetails->filter(fn ($detail) => (int) ($detail->product_id ?? 0) === $productId)->values();

        $explicitId = $cartItem->options->sale_detail_id ?? null;
        if ($explicitId !== null) {
            return $candidates->firstWhere('id', (int) $explicitId);
        }

        if ($candidates->isEmpty()) {
            return null;
        }

        $unitId = $unit['unit_id'] ?? null;
        $unitShort = $unit['unit_short_name'] ?? null;
        $matching = $candidates;

        if ($unitId !== null) {
            $byId = $candidates->filter(fn ($detail) => $detail->unit_id !== null && (int) $detail->unit_id === (int) $unitId)->values();
            if ($byId->isNotEmpty()) {
                $matching = $byId;
            } elseif ($unitShort !== null) {
                $byShort = $candidates->filter(fn ($detail) => ($detail->unit_short_name ?? null) === $unitShort)->values();
                if ($byShort->isNotEmpty()) {
                    $matching = $byShort;
                }
            }
        } elseif ($unitShort !== null) {
            $byShort = $candidates->filter(fn ($detail) => ($detail->unit_short_name ?? null) === $unitShort)->values();
            if ($byShort->isNotEmpty()) {
                $matching = $byShort;
            }
        }

        $lineBase = round((float) ($unit['base_quantity'] ?? 0), 3);
        foreach ($matching as $candidate) {
            if (($remainingByDetail[(int) $candidate->id] ?? 0.0) + 0.0001 >= $lineBase) {
                return $candidate;
            }
        }

        return $matching->first();
    }

    private function saleDetailBaseQuantity(object $detail): float
    {
        $factor = (float) ($detail->conversion_factor ?? 1);
        if ($factor <= 0) {
            $factor = 1.0;
        }

        $base = $detail->base_quantity !== null && (float) $detail->base_quantity > 0
            ? (float) $detail->base_quantity
            : (float) ($detail->quantity ?? 0) * $factor;

        return round(max(0.0, $base), 3);
    }

    private function lockSale(?int $saleId): ?object
    {
        if ($saleId === null) {
            return null;
        }

        $sale = DB::table('sales')
            ->where('id', $saleId)
            ->whereNull('deleted_at')
            ->lockForUpdate()
            ->first();

        if (!$sale) {
            throw ValidationException::withMessages([
                'sale_id' => 'Selected sale is invalid or has been deleted.',
            ]);
        }

        return $sale;
    }

    private function formatQuantity(float $quantity): string
    {
        $formatted = number_format($quantity, 3, '.', '');

        return rtrim(rtrim($formatted, '0'), '.') ?: '0';
    }

    private function restockDetails(Collection $details, SaleReturn $saleReturn, float $direction, string $reason): void
    {
        $restockable = $this->restockableDetails($details);
        if ($restockable->isEmpty()) {
            return;
        }

        app(StockService::class)->applyDetailLines(
            $restockable,
            $direction,
            'sale_return',
            (int) $saleReturn->id,
            ['reason' => $reason]
        );
    }

    private function restockableDetails(Collection $details): Collection
    {
        return $details->filter(function ($detail) {
            $condition = $detail->return_condition ?? 'resellable';
            $restock = $detail->restock === null ? true : (bool) $detail->restock;

            return $condition === 'resellable' && $restock;
        })->values();
    }
}
