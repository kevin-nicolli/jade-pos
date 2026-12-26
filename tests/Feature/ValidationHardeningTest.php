<?php

namespace Tests\Feature;

use App\Models\User;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Expense\Entities\ExpenseCategory;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductUnit;
use Modules\PurchasesReturn\Entities\PurchaseReturn;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Modules\Setting\Entities\Unit;
use Modules\Upload\Entities\Upload;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class ValidationHardeningTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();
        $this->actingAs($this->adminUser());
    }

    private function productPayload(array $overrides = []): array
    {
        return array_merge([
            'product_name' => 'Validation Product',
            'product_code' => 'VAL-0001',
            'product_barcode_symbology' => 'C128',
            'product_unit' => 'pc',
            'product_quantity' => 5,
            'product_cost' => 5,
            'product_price' => 10,
            'product_stock_alert' => 1,
            'product_order_tax' => 0,
            'product_tax_type' => 1,
            'category_id' => $this->createCategory()->id,
            'product_note' => null,
        ], $overrides);
    }

    private function syncHeaders(string $token = 'validation-sync-token'): array
    {
        $this->adminUser()->forceFill(['api_token' => $token])->save();

        return [
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/vnd.api+json',
        ];
    }

    private function saleForLedger(int $totalCents = 10000, int $paidCents = 4000): Sale
    {
        return Sale::create([
            'date' => '2026-12-20',
            'reference' => 'LEDGER',
            'customer_name' => 'N/A',
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'paid_amount' => $paidCents,
            'total_amount' => $totalCents,
            'due_amount' => max(0, $totalCents - $paidCents),
            'change_amount' => max(0, $paidCents - $totalCents),
            'status' => 'Completed',
            'payment_status' => $paidCents <= 0 ? 'Unpaid' : ($paidCents < $totalCents ? 'Partial' : 'Paid'),
            'payment_method' => 'Cash',
            'created_by' => $this->adminUser()->id,
        ]);
    }

    public function test_adjustment_rejects_zero_negative_and_fractional_discrete_quantities_but_accepts_decimal_kg(): void
    {
        $kg = Unit::where('short_name', 'kg')->firstOrFail();
        $this->assertTrue((bool) $kg->allow_decimal);

        $pcProduct = $this->createProduct(['product_unit' => 'pc', 'product_quantity' => 10, 'product_code' => 'ADJ-PC']);
        $kgProduct = $this->createProduct(['product_unit' => 'kg', 'product_quantity' => 5, 'product_code' => 'ADJ-KG']);

        $base = [
            'reference' => 'ADJ',
            'date' => '2026-12-20',
            'note' => null,
            'product_ids' => [$pcProduct->id],
            'types' => ['sub'],
        ];

        $this->post(route('adjustments.store'), array_merge($base, ['quantities' => [0]]))
            ->assertSessionHasErrors('quantities.0');
        $this->post(route('adjustments.store'), array_merge($base, ['quantities' => [-2]]))
            ->assertSessionHasErrors('quantities.0');
        $this->post(route('adjustments.store'), array_merge($base, ['quantities' => [0.5]]))
            ->assertSessionHasErrors('quantities.0');
        $this->post(route('adjustments.store'), array_merge($base, ['quantities' => [11]]))
            ->assertSessionHasErrors('quantities.0');
        $this->post(route('adjustments.store'), array_merge($base, ['quantities' => [1], 'types' => ['bogus']]))
            ->assertSessionHasErrors('types.0');
        $this->assertSame(10, (int) $pcProduct->fresh()->product_quantity);

        $this->post(route('adjustments.store'), [
            'reference' => 'ADJ',
            'date' => '2026-12-20',
            'note' => 'Half kilo',
            'product_ids' => [$kgProduct->id],
            'quantities' => [0.5],
            'types' => ['sub'],
        ])->assertRedirect(route('adjustments.index'));

        $this->assertEquals(4.5, (float) $kgProduct->fresh()->product_quantity);
    }

    public function test_product_code_trimming_leading_zeros_duplicates_and_numeric_barcode_rules(): void
    {
        $this->post(route('products.store'), $this->productPayload(['product_code' => '  000123  ']))
            ->assertRedirect(route('products.index'));
        $product = Product::where('product_code', '000123')->firstOrFail();

        $this->post(route('products.store'), $this->productPayload(['product_code' => ' 000123 ']))
            ->assertSessionHasErrors('product_code');

        $this->patch(route('products.update', $product), $this->productPayload(['product_code' => '000123']))
            ->assertRedirect(route('products.index'));

        $second = $this->createProduct(['product_code' => 'SECOND-CODE']);
        $this->patch(route('products.update', $second), $this->productPayload(['product_code' => '000123']))
            ->assertSessionHasErrors('product_code');

        $this->post(route('products.store'), $this->productPayload([
            'product_code' => 'ABC-123',
            'product_barcode_symbology' => 'EAN13',
        ]))->assertSessionHasErrors('product_code');

        $this->post(route('products.store'), $this->productPayload([
            'product_code' => 'BAD-SYMBOLOGY',
            'product_barcode_symbology' => 'INVALID',
        ]))->assertSessionHasErrors('product_barcode_symbology');

        $this->post(route('products.store'), $this->productPayload([
            'product_code' => 'BAD-TAX',
            'product_tax_type' => 99,
        ]))->assertSessionHasErrors('product_tax_type');
    }

    public function test_product_money_normalization_rounding_free_price_and_blank_wholesale(): void
    {
        $this->post(route('products.store'), $this->productPayload([
            'product_code' => 'MONEY-1',
            'product_cost' => '₱1,234.56',
            'product_price' => '19.99',
            'product_wholesale_price' => '   ',
            'product_minimum_purchase_as_wholesale' => '',
        ]))->assertRedirect(route('products.index'));

        $product = Product::where('product_code', 'MONEY-1')->firstOrFail();
        $raw = DB::table('products')->where('id', $product->id)->first();

        $this->assertSame(123456, (int) $raw->product_cost);
        $this->assertSame(1999, (int) $raw->product_price);
        $this->assertNull($raw->product_wholesale_price);
        $this->assertNull($raw->product_minimum_purchase_as_wholesale);

        $defaultUnit = ProductUnit::where('product_id', $product->id)->where('is_default', true)->firstOrFail();
        $this->assertNull($defaultUnit->b2b_price);
        $this->assertNull($defaultUnit->b2b_min_qty);

        $this->post(route('products.store'), $this->productPayload([
            'product_code' => 'FREE-1',
            'product_cost' => 0,
            'product_price' => 0,
        ]))->assertRedirect(route('products.index'));

        $this->post(route('products.store'), $this->productPayload([
            'product_code' => 'NEG-1',
            'product_price' => -1,
        ]))->assertSessionHasErrors('product_price');

        $this->post(route('products.store'), $this->productPayload([
            'product_code' => 'BAD-WHOLESALE',
            'product_minimum_purchase_as_wholesale' => 'abc',
        ]))->assertSessionHasErrors('product_minimum_purchase_as_wholesale');
    }

    public function test_cart_saves_reject_fractional_quantities_for_whole_number_units(): void
    {
        $product = $this->createProduct(['product_unit' => 'pc', 'product_quantity' => 10]);
        $supplier = $this->createSupplier();
        $customer = $this->createCustomer();
        $staleOptions = [
            'allow_decimal' => true,
            'unit_short_name' => 'pc',
            'conversion_factor' => 1,
            'base_quantity' => 1.5,
            'product_discount_type' => 'fixed',
        ];

        $modules = [
            [
                'instance' => 'purchase',
                'route' => 'purchases.store',
                'table' => 'purchases',
                'payload' => [
                    'supplier_id' => $supplier->id,
                    'date' => '2026-12-20',
                    'reference' => 'PUR-FRAC',
                    'tax_percentage' => 0,
                    'discount_percentage' => 0,
                    'shipping_amount' => 0,
                    'total_amount' => 15,
                    'paid_amount' => 0,
                    'status' => 'Pending',
                    'payment_method' => 'Cash',
                    'note' => null,
                ],
            ],
            [
                'instance' => 'quotation',
                'route' => 'quotations.store',
                'table' => 'quotations',
                'payload' => [
                    'customer_id' => $customer->id,
                    'date' => '2026-12-20',
                    'reference' => 'QT-FRAC',
                    'tax_percentage' => 0,
                    'discount_percentage' => 0,
                    'shipping_amount' => 0,
                    'total_amount' => 15,
                    'status' => 'Pending',
                    'sale_channel' => 'b2c',
                    'note' => null,
                ],
            ],
            [
                'instance' => 'sale',
                'route' => 'sales.store',
                'table' => 'sales',
                'payload' => [
                    'customer_id' => $customer->id,
                    'date' => '2026-12-20',
                    'reference' => 'SALE-FRAC',
                    'tax_percentage' => 0,
                    'discount_percentage' => 0,
                    'shipping_amount' => 0,
                    'total_amount' => 15,
                    'paid_amount' => 0,
                    'status' => 'Pending',
                    'payment_method' => 'Cash',
                    'sale_channel' => 'b2c',
                    'note' => null,
                ],
            ],
            [
                'instance' => 'sale_return',
                'route' => 'sale-returns.store',
                'table' => 'sale_returns',
                'payload' => [
                    'customer_id' => $customer->id,
                    'date' => '2026-12-20',
                    'reference' => 'SR-FRAC',
                    'tax_percentage' => 0,
                    'discount_percentage' => 0,
                    'shipping_amount' => 0,
                    'total_amount' => 15,
                    'paid_amount' => 0,
                    'status' => 'Pending',
                    'payment_method' => 'Cash',
                    'return_condition' => 'resellable',
                    'restock' => '1',
                    'note' => null,
                ],
            ],
            [
                'instance' => 'purchase_return',
                'route' => 'purchase-returns.store',
                'table' => 'purchase_returns',
                'payload' => [
                    'supplier_id' => $supplier->id,
                    'date' => '2026-12-20',
                    'reference' => 'PR-FRAC',
                    'tax_percentage' => 0,
                    'discount_percentage' => 0,
                    'shipping_amount' => 0,
                    'total_amount' => 15,
                    'paid_amount' => 0,
                    'status' => 'Pending',
                    'payment_method' => 'Cash',
                    'note' => null,
                ],
            ],
        ];

        foreach ($modules as $module) {
            Cart::instance($module['instance'])->destroy();
            $this->addCartItem($module['instance'], $product, 1.5, 10.0, $staleOptions);
            $before = DB::table($module['table'])->count();

            $this->post(route($module['route']), $module['payload'])
                ->assertSessionHasErrors('quantities');

            $this->assertSame($before, DB::table($module['table'])->count(), $module['instance'] . ' saved a fractional quantity.');
        }
    }

    public function test_cart_saves_accept_decimal_kg_quantities(): void
    {
        $kg = Unit::where('short_name', 'kg')->firstOrFail();
        $product = $this->createProduct(['product_unit' => 'kg', 'product_quantity' => 10]);
        $supplier = $this->createSupplier();
        $customer = $this->createCustomer();
        $cartOptions = [
            'allow_decimal' => false,
            'unit_id' => $kg->id,
            'unit_short_name' => 'kg',
            'conversion_factor' => 1,
            'base_quantity' => 0.5,
            'product_discount_type' => 'fixed',
        ];

        $modules = [
            [
                'instance' => 'purchase',
                'route' => 'purchases.store',
                'redirect' => 'purchases.index',
                'table' => 'purchases',
                'detail_table' => 'purchase_details',
                'payload' => [
                    'supplier_id' => $supplier->id,
                    'date' => '2026-12-20',
                    'reference' => 'PUR-KG',
                    'tax_percentage' => 0,
                    'discount_percentage' => 0,
                    'shipping_amount' => 0,
                    'total_amount' => 5,
                    'paid_amount' => 0,
                    'status' => 'Pending',
                    'payment_method' => 'Cash',
                    'note' => null,
                ],
            ],
            [
                'instance' => 'quotation',
                'route' => 'quotations.store',
                'redirect' => 'quotations.index',
                'table' => 'quotations',
                'detail_table' => 'quotation_details',
                'payload' => [
                    'customer_id' => $customer->id,
                    'date' => '2026-12-20',
                    'reference' => 'QT-KG',
                    'tax_percentage' => 0,
                    'discount_percentage' => 0,
                    'shipping_amount' => 0,
                    'total_amount' => 5,
                    'status' => 'Pending',
                    'sale_channel' => 'b2c',
                    'note' => null,
                ],
            ],
            [
                'instance' => 'sale',
                'route' => 'sales.store',
                'redirect' => 'sales.index',
                'table' => 'sales',
                'detail_table' => 'sale_details',
                'payload' => [
                    'customer_id' => $customer->id,
                    'date' => '2026-12-20',
                    'reference' => 'SALE-KG',
                    'tax_percentage' => 0,
                    'discount_percentage' => 0,
                    'shipping_amount' => 0,
                    'total_amount' => 5,
                    'paid_amount' => 0,
                    'status' => 'Pending',
                    'payment_method' => 'Cash',
                    'sale_channel' => 'b2c',
                    'note' => null,
                ],
            ],
            [
                'instance' => 'sale_return',
                'route' => 'sale-returns.store',
                'redirect' => 'sale-returns.index',
                'table' => 'sale_returns',
                'detail_table' => 'sale_return_details',
                'payload' => [
                    'customer_id' => $customer->id,
                    'date' => '2026-12-20',
                    'reference' => 'SR-KG',
                    'tax_percentage' => 0,
                    'discount_percentage' => 0,
                    'shipping_amount' => 0,
                    'total_amount' => 5,
                    'paid_amount' => 0,
                    'status' => 'Pending',
                    'payment_method' => 'Cash',
                    'return_condition' => 'resellable',
                    'restock' => '1',
                    'note' => null,
                ],
            ],
            [
                'instance' => 'purchase_return',
                'route' => 'purchase-returns.store',
                'redirect' => 'purchase-returns.index',
                'table' => 'purchase_returns',
                'detail_table' => 'purchase_return_details',
                'payload' => [
                    'supplier_id' => $supplier->id,
                    'date' => '2026-12-20',
                    'reference' => 'PR-KG',
                    'tax_percentage' => 0,
                    'discount_percentage' => 0,
                    'shipping_amount' => 0,
                    'total_amount' => 5,
                    'paid_amount' => 0,
                    'status' => 'Pending',
                    'payment_method' => 'Cash',
                    'note' => null,
                ],
            ],
        ];

        foreach ($modules as $module) {
            Cart::instance($module['instance'])->destroy();
            $this->addCartItem($module['instance'], $product, 0.5, 10.0, $cartOptions);
            $before = DB::table($module['table'])->count();

            $this->post(route($module['route']), $module['payload'])
                ->assertSessionHasNoErrors()
                ->assertRedirect(route($module['redirect']));

            $this->assertSame($before + 1, DB::table($module['table'])->count(), $module['instance'] . ' did not save decimal kg quantity.');
            $this->assertEquals(0.5, (float) DB::table($module['detail_table'])->orderByDesc('id')->value('quantity'), $module['instance'] . ' saved wrong quantity.');
        }
    }

    public function test_purchase_return_save_rejects_out_of_stock_and_update_rolls_back(): void
    {
        $product = $this->createProduct(['product_unit' => 'pc', 'product_quantity' => 2]);
        $supplier = $this->createSupplier();

        $payload = [
            'supplier_id' => $supplier->id,
            'date' => '2026-12-20',
            'reference' => 'PR-STOCK',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 12,
            'paid_amount' => 0,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'note' => null,
        ];

        Cart::instance('purchase_return')->destroy();
        $this->addCartItem('purchase_return', $product, 3, 4.0);
        $this->post(route('purchase-returns.store'), $payload)
            ->assertSessionHasErrors('quantities');
        $this->assertSame(0, PurchaseReturn::count());
        $this->assertEquals(2.0, (float) $product->fresh()->product_quantity);
        $this->assertSame(0, DB::table('stock_movements')->where('product_id', $product->id)->where('source_type', 'purchase_return')->count());

        Cart::instance('purchase_return')->destroy();
        $this->addCartItem('purchase_return', $product, 2, 4.0);
        $this->post(route('purchase-returns.store'), $payload)
            ->assertRedirect(route('purchase-returns.index'));
        $purchaseReturn = PurchaseReturn::firstOrFail();
        $this->assertEquals(0.0, (float) $product->fresh()->product_quantity);

        Cart::instance('purchase_return')->destroy();
        $this->addCartItem('purchase_return', $product, 3, 4.0);
        $this->patch(route('purchase-returns.update', $purchaseReturn), array_merge($payload, [
            'reference' => $purchaseReturn->reference,
        ]))->assertSessionHasErrors('quantities');

        $this->assertEquals(0.0, (float) $product->fresh()->product_quantity);
        $this->assertSame('Completed', $purchaseReturn->fresh()->status);
        $this->assertSame(1, DB::table('purchase_return_details')->where('purchase_return_id', $purchaseReturn->id)->count());

        Cart::instance('purchase_return')->destroy();
        $this->addCartItem('purchase_return', $product->fresh(), 2, 4.0);
        $this->patch(route('purchase-returns.update', $purchaseReturn), array_merge($payload, [
            'reference' => $purchaseReturn->reference,
        ]))->assertRedirect(route('purchase-returns.index'));

        $this->assertEquals(0.0, (float) $product->fresh()->product_quantity);
        $this->assertSame(1, DB::table('purchase_return_details')->where('purchase_return_id', $purchaseReturn->id)->count());
    }

    public function test_sale_payment_overpayment_is_rejected_and_ledger_updates_and_delete_are_recalculated(): void
    {
        $sale = $this->saleForLedger(10000, 4000);
        $firstPayment = SalePayment::create([
            'date' => '2026-12-20',
            'reference' => 'PAY-1',
            'amount' => 40,
            'sale_id' => $sale->id,
            'payment_method' => 'Cash',
        ]);

        $payload = [
            'date' => '2026-12-20',
            'reference' => 'PAY-2',
            'amount' => '1,000.00',
            'note' => null,
            'sale_id' => $sale->id,
            'payment_method' => 'Cash',
        ];

        // Remaining balance is 60.00; a 1000.00 payment must be rejected without ledger changes.
        $this->post(route('sale-payments.store'), $payload)->assertSessionHasErrors('amount');
        $this->assertSame(1, SalePayment::where('sale_id', $sale->id)->count());
        $this->assertSame(4000, (int) DB::table('sales')->where('id', $sale->id)->value('paid_amount'));

        $second = $this->post(route('sale-payments.store'), array_merge($payload, ['amount' => '60.00', 'reference' => 'PAY-2']))
            ->assertRedirect(route('sales.index'));
        $sale->refresh();
        $this->assertSame(10000, (int) DB::table('sales')->where('id', $sale->id)->value('paid_amount'));
        $this->assertSame(0, (int) DB::table('sales')->where('id', $sale->id)->value('due_amount'));
        $this->assertSame('Paid', $sale->payment_status);

        $secondPayment = SalePayment::where('reference', 'PAY-2')->firstOrFail();

        // Amount above remaining due excluding this payment is rejected.
        $this->patch(route('sale-payments.update', $secondPayment), [
            'date' => '2026-12-20',
            'reference' => 'PAY-2',
            'amount' => '70.00',
            'note' => null,
            'sale_id' => $sale->id,
            'payment_method' => 'Cash',
        ])->assertSessionHasErrors('amount');
        $this->assertSame(6000, (int) DB::table('sale_payments')->where('id', $secondPayment->id)->value('amount'));
        $this->assertSame('Paid', $sale->fresh()->payment_status);

        // Mismatched parent id is rejected.
        $otherSale = $this->saleForLedger();
        $this->patch(route('sale-payments.update', $secondPayment), [
            'date' => '2026-12-20',
            'reference' => 'PAY-2',
            'amount' => '10.00',
            'note' => null,
            'sale_id' => $otherSale->id,
            'payment_method' => 'Cash',
        ])->assertSessionHasErrors('sale_id');

        // Valid update recalculates to paid 50.00 / due 50.00.
        $this->patch(route('sale-payments.update', $secondPayment), [
            'date' => '2026-12-20',
            'reference' => 'PAY-2',
            'amount' => '10.00',
            'note' => null,
            'sale_id' => $sale->id,
            'payment_method' => 'Cash',
        ])->assertRedirect(route('sales.index'));
        $this->assertSame(5000, (int) DB::table('sales')->where('id', $sale->id)->value('paid_amount'));
        $this->assertSame(5000, (int) DB::table('sales')->where('id', $sale->id)->value('due_amount'));
        $this->assertSame('Partial', $sale->fresh()->payment_status);
        $this->assertSame(1000, (int) DB::table('sale_payments')->where('id', $secondPayment->id)->value('amount'));

        // Delete reverses the payment and leaves only the original 40.00 paid.
        $this->delete(route('sale-payments.destroy', $secondPayment))->assertRedirect(route('sales.index'));
        $this->assertSame(4000, (int) DB::table('sales')->where('id', $sale->id)->value('paid_amount'));
        $this->assertSame(6000, (int) DB::table('sales')->where('id', $sale->id)->value('due_amount'));
        $this->assertSame('Partial', $sale->fresh()->payment_status);
        $this->assertNotNull(SalePayment::withTrashed()->find($secondPayment->id));
        $this->assertNotNull($firstPayment->fresh());
    }

    public function test_upload_endpoints_reject_invalid_oversized_and_traversal_files(): void
    {
        $disk = config('filesystems.default', 'local');
        Storage::fake($disk);

        $bigFile = UploadedFile::fake()->image('big.png')->size(1500);
        $this->post(route('dropzone.upload'), ['file' => $bigFile])->assertSessionHasErrors('file');

        $badFile = UploadedFile::fake()->create('shell.php', 5, 'application/x-php');
        $this->post(route('dropzone.upload'), ['file' => $badFile])->assertSessionHasErrors('file');

        $bigImage = UploadedFile::fake()->image('big.png')->size(1500);
        $this->post(route('filepond.upload'), ['image' => $bigImage])->assertSessionHasErrors('image');

        $this->post(route('dropzone.delete'), ['file_name' => '../../.env'])
            ->assertSessionHasErrors('file_name');
        $this->post(route('dropzone.delete'), ['file_name' => 'missing.png'])->assertNotFound();

        $this->call('DELETE', route('filepond.delete'), [], [], [], [], '00000000-0000-0000-0000-000000000000')
            ->assertNotFound();

        $this->assertSame(0, Upload::count());
        Storage::disk($disk)->assertMissing('temp/dropzone/shell.php');
    }

    public function test_settings_enums_and_max_lengths_are_validated(): void
    {
        $payload = [
            'enable_pos' => 1,
            'enable_order_tax' => 1,
            'enable_order_discount' => 1,
            'enable_shipping' => 0,
            'pos_redirect_route' => 'sale_index',
        ];

        $this->patch(route('settings.pos.update'), array_merge($payload, [
            'pos_redirect_route' => str_repeat('a', 256),
        ]))->assertSessionHasErrors('pos_redirect_route');

        $this->patch(route('settings.pos.update'), array_merge($payload, [
            'pos_redirect_route' => 'https://evil.test',
        ]))->assertSessionHasErrors('pos_redirect_route');

        $this->patch(route('settings.pos.update'), $payload)->assertRedirect(route('settings.index'));

        $this->patch(route('settings.update'), [
            'default_currency_id' => 999999,
            'default_currency_position' => 'middle',
        ])->assertSessionHasErrors(['default_currency_id', 'default_currency_position']);
    }

    public function test_customer_and_supplier_phone_normalization_and_garbage_rejection(): void
    {
        $this->post(route('customers.store'), [
            'customer_name' => 'Phone Customer',
            'customer_phone' => '+63 (917) 123-4567',
            'customer_email' => 'phone-customer@example.test',
            'city' => 'Town',
            'country' => 'PH',
            'address' => 'Street',
        ])->assertRedirect(route('customers.index'));

        $customer = DB::table('customers')->where('customer_email', 'phone-customer@example.test')->first();
        $this->assertSame('+639171234567', $customer->customer_phone);

        $this->post(route('customers.store'), [
            'customer_name' => 'Bad Phone',
            'customer_phone' => 'not-a-phone',
            'customer_email' => 'bad-phone@example.test',
            'city' => 'Town',
            'country' => 'PH',
            'address' => 'Street',
        ])->assertSessionHasErrors('customer_phone');

        $this->post(route('suppliers.store'), [
            'supplier_name' => 'Phone Supplier',
            'supplier_phone' => '0917 123 4567',
            'supplier_email' => 'phone-supplier@example.test',
            'city' => 'Town',
            'country' => 'PH',
            'address' => 'Street',
        ])->assertRedirect(route('suppliers.index'));

        $supplier = DB::table('suppliers')->where('supplier_email', 'phone-supplier@example.test')->first();
        $this->assertSame('+639171234567', $supplier->supplier_phone);
    }

    public function test_expense_money_is_normalized_rounded_and_negative_amounts_are_rejected(): void
    {
        $category = ExpenseCategory::create([
            'category_name' => 'Utilities',
            'category_description' => 'Monthly bills',
        ]);

        $payload = [
            'date' => '2026-12-20',
            'reference' => 'EXP-1',
            'category_id' => $category->id,
            'amount' => '₱1,234.56',
            'details' => 'Electric bill',
        ];

        $this->post(route('expenses.store'), $payload)->assertRedirect(route('expenses.index'));
        $expense = DB::table('expenses')->orderByDesc('id')->first();
        $this->assertSame(123456, (int) $expense->amount);

        $this->post(route('expenses.store'), array_merge($payload, ['reference' => 'EXP-2', 'amount' => -5]))
            ->assertSessionHasErrors('amount');
        $this->post(route('expenses.store'), array_merge($payload, ['reference' => 'EXP-3', 'category_id' => 999999]))
            ->assertSessionHasErrors('category_id');
    }

    public function test_unit_rules_cycles_uniqueness_and_delete_in_use_guard(): void
    {
        $this->post(route('units.store'), [
            'name' => 'Validation Dozen',
            'short_name' => 'vdz',
            'conversion_factor' => 12,
            'allow_decimal' => 0,
            'is_active' => 1,
        ])->assertRedirect(route('units.index'));

        $dozen = Unit::where('short_name', 'vdz')->firstOrFail();

        $this->post(route('units.store'), [
            'name' => 'Another Dozen',
            'short_name' => 'vdz',
            'conversion_factor' => 12,
        ])->assertSessionHasErrors('short_name');

        $this->post(route('units.store'), [
            'name' => 'Bad Operator',
            'short_name' => 'badop',
            'operator' => '^',
            'operation_value' => 2,
            'conversion_factor' => 2,
        ])->assertSessionHasErrors('operator');

        $this->post(route('units.store'), [
            'name' => 'Missing Operation Value',
            'short_name' => 'missingop',
            'operator' => '*',
            'conversion_factor' => 2,
        ])->assertSessionHasErrors('operation_value');

        $this->patch(route('units.update', $dozen), [
            'name' => 'Validation Dozen',
            'short_name' => 'vdz',
            'base_unit_id' => $dozen->id,
            'conversion_factor' => 12,
        ])->assertSessionHasErrors('base_unit_id');

        $pc = Unit::where('short_name', 'pc')->firstOrFail();
        $case = Unit::where('short_name', 'case')->firstOrFail();
        $this->patch(route('units.update', $case), [
            'name' => $case->name,
            'short_name' => $case->short_name,
            'base_unit_id' => $pc->id,
            'conversion_factor' => 12,
        ])->assertRedirect(route('units.index'));
        $this->patch(route('units.update', $pc), [
            'name' => $pc->name,
            'short_name' => $pc->short_name,
            'base_unit_id' => $case->id,
            'conversion_factor' => 1,
        ])->assertSessionHasErrors('base_unit_id');

        $product = $this->createProduct(['product_unit' => 'pc']);
        $this->delete(route('units.destroy', $pc))->assertSessionHasErrors();
        $this->assertNotNull($pc->fresh());
    }

    public function test_unit_short_names_are_unique_case_insensitively_and_trimmed(): void
    {
        $pcCount = Unit::whereRaw('LOWER(TRIM(short_name)) = ?', ['pc'])->count();

        $this->post(route('units.store'), [
            'name' => 'Upper Piece',
            'short_name' => 'PC',
            'conversion_factor' => 1,
        ])->assertSessionHasErrors('short_name');

        $this->post(route('units.store'), [
            'name' => 'Trimmed Piece',
            'short_name' => '  pc  ',
            'conversion_factor' => 1,
        ])->assertSessionHasErrors('short_name');

        $case = Unit::where('short_name', 'case')->firstOrFail();
        $this->patch(route('units.update', $case), [
            'name' => $case->name,
            'short_name' => ' PC ',
            'conversion_factor' => 24,
        ])->assertSessionHasErrors('short_name');

        $this->assertSame($pcCount, Unit::whereRaw('LOWER(TRIM(short_name)) = ?', ['pc'])->count());
        $this->assertSame('case', $case->fresh()->short_name);
    }

    public function test_sync_validates_unit_membership_discount_bounds_and_normalizes_currency(): void
    {
        $headers = $this->syncHeaders();
        $product = $this->createProduct([
            'product_price' => 10,
            'product_quantity' => 10,
            'product_unit' => 'pc',
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);
        $pack = Unit::where('short_name', 'pack')->firstOrFail();

        $basePayload = [
            'client_uuid' => (string) Str::uuid(),
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'paid_amount' => 20,
            'payment_method' => 'Cash',
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ];

        $unassigned = $this->withHeaders($headers)->postJson(route('api.sync.sales.store'), array_merge($basePayload, [
            'items' => [['product_id' => $product->id, 'unit_id' => $pack->id, 'quantity' => 1]],
        ]));
        $unassigned->assertStatus(422);
        $unassigned->assertJsonPath('errors.0.title', 'Invalid unit');
        $this->assertSame(0, Sale::count());

        $invalidDiscount = $this->withHeaders($headers)->postJson(route('api.sync.sales.store'), array_merge($basePayload, [
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'discount' => 150, 'discount_type' => 'percentage']],
        ]));
        $invalidDiscount->assertStatus(422);
        $invalidDiscount->assertJsonPath('errors.0.title', 'Validation failed');
        $this->assertSame(0, Sale::count());

        $this->withHeaders($headers)->postJson(route('api.sync.sales.store'), array_merge($basePayload, [
            'paid_amount' => 0,
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'discount' => 999, 'discount_type' => 'fixed']],
        ]))->assertStatus(201);
        $sale = Sale::firstOrFail();
        $this->assertSame(0, (int) DB::table('sales')->where('id', $sale->id)->value('total_amount'));
        $this->assertSame(0, (int) DB::table('sales')->where('id', $sale->id)->value('due_amount'));

        $this->withHeaders($headers)->postJson(route('api.sync.sales.store'), array_merge($basePayload, [
            'client_uuid' => (string) Str::uuid(),
            'paid_amount' => '₱20.00',
        ]))->assertStatus(201);
        $secondSale = Sale::orderByDesc('id')->firstOrFail();
        $this->assertSame(2000, (int) DB::table('sales')->where('id', $secondSale->id)->value('total_amount'));
        $this->assertSame(2000, (int) DB::table('sales')->where('id', $secondSale->id)->value('paid_amount'));
        $this->assertSame(0, (int) DB::table('sales')->where('id', $secondSale->id)->value('due_amount'));
    }

    public function test_non_cash_pos_overpayment_is_rejected_while_cash_overpayment_still_works(): void
    {
        $product = $this->createProduct(['product_price' => 10, 'product_quantity' => 5]);

        $this->post(route('app.pos.store'), [
            'customer_id' => null,
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 10,
            'paid_amount' => 20,
            'payment_method' => 'GCash',
            'note' => null,
        ])->assertSessionHasErrors('paid_amount');
        $this->assertSame(0, Sale::count());

        $this->post(route('app.pos.store'), [
            'customer_id' => null,
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 10,
            'paid_amount' => 20,
            'payment_method' => 'Cash',
            'note' => null,
        ])->assertRedirect();
        $sale = Sale::firstOrFail();
        $this->assertSame(1000, (int) DB::table('sales')->where('id', $sale->id)->value('change_amount'));
    }

    public function test_invalid_status_and_payment_method_are_rejected_without_writes(): void
    {
        $product = $this->createProduct(['product_price' => 10, 'product_quantity' => 5]);

        $this->post(route('sales.store'), [
            'customer_id' => null,
            'date' => '2026-12-20',
            'reference' => 'BAD-ENUM',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 10,
            'paid_amount' => 10,
            'status' => 'Bogus',
            'payment_method' => 'Crypto',
            'note' => null,
        ])->assertSessionHasErrors(['status', 'payment_method']);

        $this->post(route('sales.store'), [
            'customer_id' => null,
            'reference' => 'MISSING-DATE',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 10,
            'paid_amount' => '10',
            'status' => 'Pending',
            'payment_method' => 'Cash',
        ])->assertSessionHasErrors('date');

        $this->assertSame(0, Sale::count());
    }
}
