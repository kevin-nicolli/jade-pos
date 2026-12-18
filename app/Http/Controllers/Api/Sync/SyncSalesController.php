<?php

namespace App\Http\Controllers\Api\Sync;

use App\Exceptions\SyncApiException;
use App\Http\Controllers\Api\Sync\Concerns\RespondsWithJsonApi;
use App\Http\Requests\SyncSaleRequest;
use App\Http\Resources\SaleResource;
use App\Services\Pos\PosPricingCalculator;
use App\Services\Pos\SaleCheckoutService;
use App\Services\Pos\SalePaymentService;
use App\Services\Pos\StockLockService;
use App\Services\Pos\SyncCacheService;
use App\Services\Pos\UnitConversionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\People\Entities\Customer;
use Modules\Product\Entities\Product;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleDetails;
use Modules\Sale\Entities\SalePayment;
use Modules\Setting\Entities\Unit;

#[Middleware('auth:api')]
class SyncSalesController extends Controller
{
    use RespondsWithJsonApi;

    public function store(SyncSaleRequest $request, SyncCacheService $cache): JsonResponse
    {
        $existing = Sale::withTrashed()
            ->where('client_uuid', $request->input('client_uuid'))
            ->first();

        if ($existing) {
            return $this->saleResponse($existing, $request, true, 200);
        }

        try {
            $sale = DB::transaction(function () use ($request) {
                $customer = $request->model('customer_id', Customer::class);
                if ($request->filled('customer_id') && !$customer) {
                    throw new SyncApiException('Customer not found', 'The selected customer does not exist.');
                }

                $units = app(UnitConversionService::class);
                $pricing = app(PosPricingCalculator::class);
                $defaultDiscountType = Config::string('pos.discounts.default_type', 'fixed');
                $prepared = [];

                foreach ($request->input('items', []) as $index => $item) {
                    $product = $request->model("items.$index.product_id", Product::class);
                    if (!$product) {
                        throw new SyncApiException('Product not found', "Item {$index} references an unknown or deleted product.");
                    }

                    $unitId = $item['unit_id'] ?? null;
                    $unitShortName = $item['unit_short_name'] ?? null;

                    if ($unitId !== null) {
                        if (!Unit::whereKey($unitId)->exists()) {
                            throw new SyncApiException('Unit not found', "Item {$index} references an unknown unit.");
                        }
                    }
                    if ($unitShortName !== null) {
                        if (!Unit::where('short_name', $unitShortName)->exists()) {
                            throw new SyncApiException('Unit not found', "Item {$index} references an unknown unit.");
                        }
                    }

                    $unitInfo = $units->resolveProductUnit($product, $unitId, $unitShortName);

                    try {
                        $quantity = $units->normalizeQuantity($item['quantity'], $unitInfo);
                    } catch (InvalidArgumentException $e) {
                        throw new SyncApiException('Invalid quantity', $e->getMessage());
                    }

                    $discountType = $item['discount_type'] ?? $defaultDiscountType;
                    if (!in_array($discountType, ['fixed', 'percentage'], true)) {
                        throw new SyncApiException('Invalid discount type', 'The discount_type must be fixed or percentage.');
                    }

                    $calc = $pricing->calculate(
                        $product,
                        'sale',
                        $quantity,
                        $item['discount'] ?? 0,
                        $discountType,
                        null,
                        $unitInfo
                    );

                    $prepared[] = [
                        'product' => $product,
                        'product_id' => $product->id,
                        'quantity' => $quantity,
                        'unitInfo' => $unitInfo,
                        'calc' => $calc,
                        'discountType' => $discountType,
                    ];
                }

                if ($prepared === []) {
                    throw new SyncApiException('Invalid items', 'At least one sale item is required.');
                }

                $lockedProducts = app(StockLockService::class)->lock(array_column($prepared, 'product_id'));
                $requiredBase = [];

                foreach ($prepared as $line) {
                    $pid = $line['product_id'];
                    $requiredBase[$pid] = ($requiredBase[$pid] ?? 0.0) + (float) $line['calc']['base_quantity'];
                }

                foreach ($requiredBase as $productId => $required) {
                    $product = $lockedProducts->get($productId);
                    if (!$product) {
                        throw new SyncApiException('Product not found', "Product {$productId} no longer exists.");
                    }

                    if ((float) $product->product_quantity + 0.0001 < $required) {
                        throw new SyncApiException(
                            'Insufficient stock',
                            "Product {$product->product_name} only has " . $product->product_quantity . ' base units available.'
                        );
                    }
                }

                $subtotal = 0.0;
                foreach ($prepared as $line) {
                    $subtotal += (float) $line['calc']['sub_total'];
                }
                $subtotal = round($subtotal, 2);

                $taxPercentage = $request->has('tax_percentage') && $request->input('tax_percentage') !== null
                    ? (int) round((float) $request->input('tax_percentage'))
                    : (int) round((float) Config::float('pos.tax.order_default_rate', 0));
                $discountPercentage = (int) round((float) ($request->input('discount_percentage') ?? 0));
                $shipping = round((float) ($request->input('shipping_amount') ?? 0), 2);

                $discountAmount = round($subtotal * ($discountPercentage / 100), 2);
                $taxable = round($subtotal - $discountAmount, 2);
                $taxAmount = round($taxable * ($taxPercentage / 100), 2);
                $total = round($taxable + $taxAmount + $shipping, 2);

                $paid = $request->filled('paid_amount') ? (float) $request->input('paid_amount') : $total;
                $paymentMethod = $request->input('payment_method') ?: 'Cash';

                $payments = app(SalePaymentService::class);
                $paymentTotals = $payments->totals($total, $paid);
                if ($paymentTotals['paid'] < $paymentTotals['total']
                    && !$payments->partialAllowed($paymentMethod, 'Completed')) {
                    throw new SyncApiException(
                        'Invalid payment',
                        'The paid amount must be greater than or equal to the total amount unless partial or credit sale is allowed.'
                    );
                }

                $sale = Sale::create([
                    'date' => $request->input('date') ?: now()->format('Y-m-d'),
                    'reference' => 'SYNC',
                    'client_uuid' => $request->input('client_uuid'),
                    'customer_id' => $request->input('customer_id'),
                    'customer_name' => $customer?->customer_name ?? 'N/A',
                    'tax_percentage' => $taxPercentage,
                    'tax_amount' => $this->cents($taxAmount),
                    'discount_percentage' => $discountPercentage,
                    'discount_amount' => $this->cents($discountAmount),
                    'shipping_amount' => $this->cents($shipping),
                    'paid_amount' => $this->cents($paymentTotals['paid']),
                    'total_amount' => $this->cents($paymentTotals['total']),
                    'due_amount' => $this->cents($paymentTotals['due']),
                    'change_amount' => $this->cents($paymentTotals['change']),
                    'status' => 'Completed',
                    'payment_status' => $paymentTotals['status'],
                    'payment_method' => $paymentMethod,
                    'note' => $request->input('note'),
                    'created_by' => auth()->id() ?? 1,
                ]);

                $details = collect();
                $checkout = app(SaleCheckoutService::class);

                foreach ($prepared as $line) {
                    $product = $line['product'];
                    $calc = $line['calc'];
                    $unitInfo = $line['unitInfo'];

                    $details->push(SaleDetails::create([
                        'sale_id' => $sale->id,
                        'product_id' => $product->id,
                        'product_name' => $product->product_name,
                        'product_code' => $product->product_code,
                        'quantity' => round((float) $line['quantity'], 3),
                        'unit_id' => $unitInfo['unit_id'] ?? null,
                        'unit_short_name' => $unitInfo['unit_short_name'] ?? null,
                        'conversion_factor' => $unitInfo['conversion_factor'] ?? 1,
                        'base_quantity' => $calc['base_quantity'] ?? 0,
                        'price' => $this->cents($calc['price']),
                        'unit_price' => $this->cents($calc['unit_price']),
                        'wholesale_price' => $this->cents($calc['wholesale_price'] ?? 0),
                        'sub_total' => $this->cents($calc['sub_total']),
                        'product_discount_amount' => $this->cents($calc['product_discount']),
                        'product_discount_type' => $line['discountType'],
                        'product_tax_amount' => $this->cents($calc['product_tax']),
                        'product_tax_type' => ((int) ($product->product_tax_type ?? 0) === 1 ? 'exclusive' : 'inclusive'),
                        'is_wholesale' => (bool) ($calc['is_wholesale'] ?? false),
                    ]));
                }

                $checkout->deductStockForDetails($details);

                if ($paymentTotals['applied'] > 0) {
                    SalePayment::create([
                        'date' => now()->format('Y-m-d'),
                        'reference' => 'INV/' . $sale->reference,
                        'amount' => $paymentTotals['applied'],
                        'sale_id' => $sale->id,
                        'payment_method' => $paymentMethod,
                    ]);
                }

                return $sale;
            });
        } catch (SyncApiException $e) {
            return $this->jsonApiError($e->title, $e->getMessage(), $e->status);
        }

        $cache->refreshProducts();
        $cache->touch();

        return $this->saleResponse($sale->fresh(), $request, false, 201);
    }

    private function saleResponse(Sale $sale, Request $request, bool $duplicate, int $status): JsonResponse
    {
        return $this->jsonApiResponse(
            $this->resourceData(new SaleResource($sale), $request),
            [
                'duplicate' => $duplicate,
                'server_time' => now()->toIso8601String(),
            ],
            $status
        );
    }

    private function cents(float|int|string $value): int
    {
        return (int) round(((float) $value) * 100);
    }
}
