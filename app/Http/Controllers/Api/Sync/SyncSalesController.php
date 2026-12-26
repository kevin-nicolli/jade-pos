<?php

namespace App\Http\Controllers\Api\Sync;

use App\Exceptions\SyncApiException;
use App\Http\Controllers\Api\Sync\Concerns\RespondsWithJsonApi;
use App\Http\Requests\SyncSaleRequest;
use App\Http\Resources\SaleResource;
use App\Services\BirInvoiceNumberService;
use App\Services\BirTaxDiscountService;
use App\Services\Payments\PaymentLedgerService;
use App\Services\Pos\PosPricingCalculator;
use App\Services\Pos\SaleCheckoutService;
use App\Services\Pos\SalePaymentService;
use App\Services\Pos\SyncCacheService;
use App\Services\Pos\UnitConversionService;
use App\Services\Sales\SaleChannelService;
use App\Support\Validation\ValidationOptions;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\People\Entities\Customer;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductUnit;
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
        $clientUuid = (string) $request->input('client_uuid');
        $clientTempRef = trim((string) $request->input('client_temp_ref', ''));
        if ($clientTempRef === '') {
            $clientTempRef = $clientUuid;
        }

        $existing = $this->findExistingSale($clientUuid, $clientTempRef);

        if ($existing) {
            return $this->saleResponse($existing, $request, true, 200);
        }

        try {
            $sale = DB::transaction(function () use ($request, $clientTempRef) {
                $customer = $request->model('customer_id', Customer::class);
                if ($request->filled('customer_id') && !$customer) {
                    throw new SyncApiException('Customer not found', 'The selected customer does not exist.');
                }

                $units = app(UnitConversionService::class);
                $pricing = app(PosPricingCalculator::class);
                $defaultDiscountType = Config::string('pos.discounts.default_type', 'fixed');
                $saleChannel = app(SaleChannelService::class)->resolve(
                    $request->input('sale_channel') ?? $request->input('pricing_mode'),
                    $customer
                );
                $pricingMode = $saleChannel->value;
                $prepared = [];

                foreach ($request->input('items', []) as $index => $item) {
                    $isMisc = filter_var($item['is_misc'] ?? false, FILTER_VALIDATE_BOOLEAN);

                    if ($isMisc) {
                        $note = trim((string) ($item['note'] ?? ''));
                        $amountCents = $this->cents($item['amount'] ?? 0);
                        if ($amountCents <= 0) {
                            throw new SyncApiException('Invalid item', "Item {$index} must have an amount greater than zero.");
                        }
                        if ($note === '') {
                            throw new SyncApiException('Invalid item', "Item {$index} must have a note.");
                        }

                        $amount = $amountCents / 100;
                        $prepared[] = [
                            'is_misc' => true,
                            'misc_note' => $note,
                            'product' => null,
                            'product_id' => null,
                            'quantity' => 1.0,
                            'unitInfo' => [
                                'unit_id' => null,
                                'unit_short_name' => null,
                                'conversion_factor' => 1,
                            ],
                            'calc' => [
                                'price' => $amount,
                                'unit_price' => $amount,
                                'product_tax' => 0.0,
                                'sub_total' => $amount,
                                'base_price' => $amount,
                                'product_discount' => 0.0,
                                'product_discount_per_unit' => 0.0,
                                'is_wholesale' => false,
                                'wholesale_price' => null,
                                'conversion_factor' => 1,
                                'base_quantity' => 0.0,
                                'unit_id' => null,
                                'unit_short_name' => null,
                            ],
                            'discountType' => 'fixed',
                        ];
                        continue;
                    }

                    $product = $request->model("items.$index.product_id", Product::class);
                    if (!$product) {
                        throw new SyncApiException('Product not found', "Item {$index} references an unknown or deleted product.");
                    }

                    $unitId = $item['unit_id'] ?? null;
                    $unitShortName = $item['unit_short_name'] ?? null;
                    $resolvedUnitId = null;

                    if ($unitId !== null) {
                        $unitById = Unit::whereKey($unitId)->whereNull('deleted_at')->first();
                        if (!$unitById) {
                            throw new SyncApiException('Unit not found', "Item {$index} references an unknown unit.");
                        }
                        $this->assertUnitBelongsToProduct($product, $unitById, $index);
                        if ($unitShortName !== null && $unitShortName !== ''
                            && strcasecmp((string) $unitShortName, (string) $unitById->short_name) !== 0) {
                            throw new SyncApiException('Invalid unit', "Item {$index} has a unit_id and unit_short_name that do not match.");
                        }
                        $resolvedUnitId = $unitById->id;
                    } elseif ($unitShortName !== null && $unitShortName !== '') {
                        $unitByShort = $this->findProductUnitByShortName($product, (string) $unitShortName, $index);
                        $resolvedUnitId = $unitByShort->id;
                    }

                    $unitInfo = $units->resolveProductUnit($product, $resolvedUnitId, null);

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
                        $unitInfo,
                        $pricingMode
                    );

                    $prepared[] = [
                        'is_misc' => false,
                        'misc_note' => null,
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

                $subtotalCents = 0;
                foreach ($prepared as $line) {
                    $subtotalCents += $this->cents($line['calc']['sub_total']);
                }
                $subtotal = $subtotalCents / 100;

                $taxPercentage = $request->has('tax_percentage') && $request->input('tax_percentage') !== null
                    ? (int) round((float) $request->input('tax_percentage'))
                    : (int) round((float) Config::float('pos.tax.order_default_rate', 0));
                $discountPercentage = (int) round((float) ($request->input('discount_percentage') ?? 0));
                $shipping = round((float) ($request->input('shipping_amount') ?? 0), 2);

                $discountTypeInput = trim((string) $request->input('discount_type', 'none'));
                $beneficiaryName = trim((string) $request->input('beneficiary_name', '')) ?: null;
                $beneficiaryIdNo = trim((string) $request->input('beneficiary_id_no', '')) ?: null;
                $storeTaxMode = (string) (settings()->tax_type ?: 'vat');
                $birSummary = null;
                $isStatutory = false;

                if ($discountTypeInput !== '' && strtolower($discountTypeInput) !== 'none') {
                    $birLines = [];
                    foreach ($prepared as $line) {
                        if ($line['is_misc']) {
                            $birLines[] = [
                                'unit' => 'pc',
                                'unit_price' => number_format((float) $line['calc']['price'], 6, '.', ''),
                                'quantity' => 1,
                                'tax_class' => 'vatable',
                                'is_basic_necessity' => false,
                                'is_20pct_sc_pwd_eligible' => true,
                                'promo_discount' => '0.00',
                            ];
                            continue;
                        }
                        $product = $line['product'];
                        $calc = $line['calc'];
                        $lineQuantity = max(0.0001, (float) $line['quantity']);
                        $promo = max(0.0, (float) ($calc['product_discount'] ?? 0));
                        $lineGross = max(0.0, ((float) $calc['price'] * $lineQuantity) + $promo);
                        $unitPrice = $lineGross / $lineQuantity;
                        $taxClass = strtolower(trim((string) ($product->tax_class ?: 'vatable')));
                        if (! in_array($taxClass, ['vatable', 'vat_exempt', 'zero_rated'], true)) {
                            $taxClass = 'vatable';
                        }
                        $isBasicNecessity = (bool) ($product->is_basic_necessity ?? false);
                        $is20PctEligible = array_key_exists('is_20pct_sc_pwd_eligible', $product->getAttributes())
                            ? (bool) $product->is_20pct_sc_pwd_eligible
                            : ! $isBasicNecessity;
                        $rawUnit = strtolower(trim((string) ($line['unitInfo']['unit_short_name'] ?? $product->product_unit ?? 'pc')));
                        if (
                            str_contains($rawUnit, 'kg')
                            || str_contains($rawUnit, 'kilo')
                            || in_array($rawUnit, ['g', 'gram', 'grams', 'l', 'liter', 'litre', 'liters', 'litres'], true)
                        ) {
                            $birUnit = 'kg';
                        } elseif (str_contains($rawUnit, 'pack')) {
                            $birUnit = 'pack';
                        } elseif (str_contains($rawUnit, 'case')) {
                            $birUnit = 'case';
                        } else {
                            $birUnit = 'pc';
                        }
                        if ($birUnit !== 'kg' && abs($lineQuantity - round($lineQuantity)) > 0.0001) {
                            $birUnit = 'kg';
                        }
                        $birLines[] = [
                            'unit' => $birUnit,
                            'unit_price' => number_format($unitPrice, 6, '.', ''),
                            'quantity' => $lineQuantity,
                            'tax_class' => $taxClass,
                            'is_basic_necessity' => $isBasicNecessity,
                            'is_20pct_sc_pwd_eligible' => $is20PctEligible,
                            'promo_discount' => number_format($promo, 2, '.', ''),
                        ];
                    }

                    $birSummary = app(BirTaxDiscountService::class)->calculate($birLines, $storeTaxMode, $discountTypeInput);
                    $isStatutory = $birSummary['discount_type'] !== 'none';
                }

                if ($isStatutory && $birSummary !== null) {
                    $discountPercentage = 0;
                    $taxPercentage = 0;
                    $discountAmount = (float) $birSummary['discount_amount'];
                    $taxAmount = (float) $birSummary['vat_amount'];
                    $total = round((float) $birSummary['net_payable'] + $shipping, 2);
                } else {
                    $discountAmount = round($subtotal * ($discountPercentage / 100), 2);
                    $taxable = round($subtotal - $discountAmount, 2);
                    $taxAmount = round($taxable * ($taxPercentage / 100), 2);
                    $total = round($taxable + $taxAmount + $shipping, 2);
                }

                $paymentSummary = $this->resolvePayment($request, $total, app(SalePaymentService::class));

                $sale = Sale::create(array_merge([
                    'date' => $request->input('date') ?: now()->format('Y-m-d'),
                    'reference' => 'SYNC',
                    'sale_channel' => $saleChannel->value,
                    'client_uuid' => $request->input('client_uuid'),
                    'client_temp_ref' => $clientTempRef,
                    'customer_id' => $request->input('customer_id'),
                    'customer_name' => $customer?->customer_name ?? 'N/A',
                    'tax_percentage' => $taxPercentage,
                    'tax_amount' => $this->cents($taxAmount),
                    'discount_percentage' => $discountPercentage,
                    'discount_amount' => $this->cents($discountAmount),
                    'shipping_amount' => $this->cents($shipping),
                    'paid_amount' => $this->cents($paymentSummary['paid']),
                    'total_amount' => $this->cents($paymentSummary['total'] ?? $total),
                    'due_amount' => $this->cents($paymentSummary['due']),
                    'change_amount' => $this->cents($paymentSummary['change']),
                    'status' => 'Completed',
                    'payment_status' => $paymentSummary['status'],
                    'payment_method' => $paymentSummary['method'],
                    'note' => $request->input('note'),
                    'created_by' => auth()->id() ?? 1,
                ], $isStatutory ? [
                    'vatable_sales' => $birSummary['vatable_sales'],
                    'vat_exempt_sales' => $birSummary['vat_exempt_sales'],
                    'zero_rated_sales' => $birSummary['zero_rated_sales'],
                    'vat_amount' => $birSummary['vat_amount'],
                    'discount_type' => $birSummary['discount_type'],
                    'beneficiary_name' => $beneficiaryName,
                    'beneficiary_id_no' => $beneficiaryIdNo,
                ] : []));

                app(BirInvoiceNumberService::class)->assignForSale($sale, $clientTempRef);

                $details = collect();
                $checkout = app(SaleCheckoutService::class);

                foreach ($prepared as $line) {
                    $calc = $line['calc'];
                    $unitInfo = $line['unitInfo'];

                    if ($line['is_misc']) {
                        $details->push(SaleDetails::create([
                            'sale_id' => $sale->id,
                            'product_id' => null,
                            'product_name' => $line['misc_note'],
                            'product_code' => 'MISC',
                            'quantity' => 1,
                            'unit_id' => null,
                            'unit_short_name' => null,
                            'conversion_factor' => 1,
                            'base_quantity' => 0,
                            'price' => $this->cents($calc['price']),
                            'unit_price' => $this->cents($calc['unit_price']),
                            'wholesale_price' => 0,
                            'sub_total' => $this->cents($calc['sub_total']),
                            'product_discount_amount' => 0,
                            'product_discount_type' => 'fixed',
                            'product_tax_amount' => 0,
                            'product_tax_type' => 'inclusive',
                            'is_wholesale' => false,
                            'is_misc' => true,
                            'unit_cost' => 0,
                        ]));
                        continue;
                    }

                    $product = $line['product'];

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
                        'is_misc' => false,
                        'unit_cost' => (int) round((float) $product->getRawOriginal('product_cost')),
                    ]));
                }

                $checkout->deductStockForDetails($details, 'sale', (int) $sale->id, 'Sale');

                $ledgerRows = array_map(static fn (array $ledgerRow): array => [
                    'amount_cents' => (int) $ledgerRow['cents'],
                    'payment_method' => $ledgerRow['method'],
                ], $paymentSummary['ledger']);

                app(PaymentLedgerService::class)->reconcile(
                    $sale,
                    SalePayment::class,
                    'sale_id',
                    $ledgerRows,
                    now()->format('Y-m-d')
                );

                return $sale;
            });
        } catch (SyncApiException $e) {
            return $this->jsonApiError($e->title, $e->getMessage(), $e->status);
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first() ?: 'Insufficient stock.';
            return $this->jsonApiError('Insufficient stock', $message, 422);
        } catch (QueryException $e) {
            $existing = $this->findExistingSale($clientUuid, $clientTempRef);

            if ($existing) {
                return $this->saleResponse($existing, $request, true, 200);
            }

            throw $e;
        }

        $cache->refreshProducts();
        $cache->touch();

        return $this->saleResponse($sale->fresh(), $request, false, 201);
    }

    /**
     * @return array{paid: float, total: float, due: float, change: float, applied: float, status: string, method: string, ledger: array<int, array{method: string, cents: int}>}
     */
    private function resolvePayment(Request $request, float $total, SalePaymentService $payments): array
    {
        $totalCents = $this->cents($total);
        $paymentInput = $request->input('payments');

        if (is_array($paymentInput) && $paymentInput !== []) {
            $creditMethods = Config::array('pos.payments.credit_methods', ['Store Credit']);
            $rows = [];
            $paidCents = 0;
            $creditCents = 0;
            $paidMethods = [];

            foreach ($paymentInput as $index => $payment) {
                $method = (string) ($payment['method'] ?? '');
                if (!in_array($method, ValidationOptions::PAYMENT_METHODS, true)) {
                    throw new SyncApiException('Invalid payment', 'Payment ' . ($index + 1) . ' has an unknown payment method.');
                }

                $cents = $this->cents($payment['amount'] ?? 0);
                if ($cents <= 0) {
                    continue;
                }

                $isCredit = in_array($method, $creditMethods, true);
                if ($isCredit) {
                    $creditCents += $cents;
                } else {
                    $paidCents += $cents;
                    $paidMethods[] = $method;
                }
                $rows[] = ['method' => $method, 'cents' => $cents, 'is_credit' => $isCredit];
            }

            if ($rows === []) {
                throw new SyncApiException('Invalid payment', 'At least one payment amount must be greater than zero.');
            }

            $coveredCents = $paidCents + $creditCents;
            $singleCash = count($rows) === 1 && $rows[0]['method'] === 'Cash' && !$rows[0]['is_credit'];

            if ($coveredCents > $totalCents) {
                if (!$singleCash) {
                    throw new SyncApiException('Invalid payment', 'Split payment amounts must add up to the exact total amount.');
                }
            } elseif ($coveredCents < $totalCents) {
                $primaryPartialMethod = $paidMethods[0] ?? $rows[0]['method'];
                if (!$payments->partialAllowed($primaryPartialMethod, 'Completed')) {
                    throw new SyncApiException(
                        'Invalid payment',
                        'The paid amount must be greater than or equal to the total amount unless partial or credit sale is allowed.'
                    );
                }
            }

            if ($paidCents <= 0) {
                $status = 'Unpaid';
            } elseif ($paidCents < $totalCents) {
                $status = 'Partial';
            } else {
                $status = 'Paid';
            }

            $changeCents = $singleCash ? max(0, $coveredCents - $totalCents) : 0;
            $dueCents = max(0, $totalCents - $paidCents);

            $remainingToApply = $totalCents;
            $ledger = [];
            foreach ($rows as $row) {
                if ($row['is_credit']) {
                    continue;
                }
                $apply = min($row['cents'], $remainingToApply);
                if ($apply > 0) {
                    $ledger[] = ['method' => $row['method'], 'cents' => $apply];
                    $remainingToApply -= $apply;
                }
            }

            if (count($rows) === 1) {
                $methodForSale = $rows[0]['method'];
            } else {
                $methodForSale = in_array('Cash', $paidMethods, true)
                    ? 'Cash'
                    : ($paidMethods[0] ?? $rows[0]['method']);
            }

            return [
                'paid' => $paidCents / 100,
                'total' => $total,
                'due' => $dueCents / 100,
                'change' => $changeCents / 100,
                'applied' => min($paidCents, $totalCents) / 100,
                'status' => $status,
                'method' => $methodForSale,
                'ledger' => $ledger,
            ];
        }

        $paid = $request->filled('paid_amount') ? round((float) $request->input('paid_amount'), 2) : $total;
        $paymentMethod = $request->input('payment_method') ?: 'Cash';
        if (!in_array($paymentMethod, ValidationOptions::PAYMENT_METHODS, true)) {
            throw new SyncApiException('Invalid payment', 'The selected payment method is not supported.');
        }

        $paymentTotals = $payments->totals($total, $paid);
        if ($paymentTotals['paid'] < $paymentTotals['total']
            && !$payments->partialAllowed($paymentMethod, 'Completed')) {
            throw new SyncApiException(
                'Invalid payment',
                'The paid amount must be greater than or equal to the total amount unless partial or credit sale is allowed.'
            );
        }

        $appliedCents = $this->cents($paymentTotals['applied']);

        return [
            'paid' => $paymentTotals['paid'],
            'total' => $paymentTotals['total'],
            'due' => $paymentTotals['due'],
            'change' => $paymentTotals['change'],
            'applied' => $paymentTotals['applied'],
            'status' => $paymentTotals['status'],
            'method' => $paymentMethod,
            'ledger' => $appliedCents > 0 ? [['method' => $paymentMethod, 'cents' => $appliedCents]] : [],
        ];
    }

    private function assertUnitBelongsToProduct(Product $product, Unit $unit, int $index): void
    {
        if (!$this->unitBelongsToProduct($product, $unit)) {
            throw new SyncApiException(
                'Invalid unit',
                "Item {$index} uses a unit that is not available for product {$product->product_name}."
            );
        }
    }

    private function unitBelongsToProduct(Product $product, Unit $unit): bool
    {
        $isBaseUnit = ($product->base_unit_id !== null && (int) $product->base_unit_id === (int) $unit->id)
            || ($product->base_unit_id === null && $product->product_unit === $unit->short_name);

        return $isBaseUnit
            || ProductUnit::where('product_id', $product->id)->where('unit_id', $unit->id)->exists();
    }

    private function findProductUnitByShortName(Product $product, string $shortName, int $index): Unit
    {
        $candidates = Unit::where('short_name', $shortName)->whereNull('deleted_at')->orderBy('id')->get();
        if ($candidates->isEmpty()) {
            throw new SyncApiException('Unit not found', "Item {$index} references an unknown unit.");
        }

        foreach ($candidates as $candidate) {
            if ($this->unitBelongsToProduct($product, $candidate)) {
                return $candidate;
            }
        }

        throw new SyncApiException(
            'Invalid unit',
            "Item {$index} uses a unit that is not available for product {$product->product_name}."
        );
    }

    private function findExistingSale(string $clientUuid, string $clientTempRef): ?Sale
    {
        $existing = Sale::withTrashed()->where('client_uuid', $clientUuid)->first();
        if ($existing) {
            return $existing;
        }

        if ($clientTempRef === '') {
            return null;
        }

        return Sale::withTrashed()
            ->where('client_temp_ref', $clientTempRef)
            ->whereNotNull('invoice_number')
            ->first();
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
