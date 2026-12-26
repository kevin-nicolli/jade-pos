<?php

namespace Tests\Feature\Api;

use App\Http\Middleware\PreventRequestForgery;
use App\Http\Resources\ProductResource;
use App\Http\Resources\SaleDetailResource;
use App\Http\Resources\SaleResource;
use App\Http\Resources\SettingResource;
use App\Http\Resources\UnitResource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductUnit;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleDetails;
use Modules\Sale\Entities\SalePayment;
use Modules\Setting\Entities\Setting;
use Modules\Setting\Entities\Unit;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class SyncApiTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    private string $token = 'sync-test-token';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();

        $user = $this->adminUser();
        $user->forceFill(['api_token' => $this->token])->save();
    }

    private function apiHeaders(): array
    {
        return [
            'Authorization' => 'Bearer ' . $this->token,
            'Accept' => 'application/vnd.api+json',
        ];
    }

    private function salePayload(string $uuid, array $items, array $overrides = []): array
    {
        return array_merge([
            'client_uuid' => $uuid,
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'paid_amount' => 20,
            'payment_method' => 'Cash',
            'items' => $items,
        ], $overrides);
    }

    public function test_sync_endpoints_require_api_token_authentication(): void
    {
        $this->getJson('/api/v1/sync/products')->assertStatus(401);
        $this->getJson('/api/v1/sync/units')->assertStatus(401);
        $this->getJson('/api/v1/sync/settings')->assertStatus(401);
        $this->postJson('/api/v1/sync/sales', $this->salePayload(
            '11111111-1111-4111-8111-111111111111',
            [['product_id' => 1, 'quantity' => 1]]
        ))->assertStatus(401);
    }

    public function test_products_pull_returns_jsonapi_paginated_delta_and_tombstones(): void
    {
        $productA = $this->createProduct(['product_name' => 'Alpha']);
        $productB = $this->createProduct(['product_name' => 'Beta']);

        $first = $this->withHeaders($this->apiHeaders())
            ->get('/api/v1/sync/products?limit=1');

        $first->assertOk();
        $this->assertStringStartsWith('application/vnd.api+json', $first->headers->get('content-type'));
        $first->assertJsonPath('jsonapi.version', '1.0');
        $first->assertJsonPath('data.0.type', 'products');
        $this->assertIsString($first->json('data.0.id'));
        $first->assertJsonStructure(['data', 'meta' => ['next_cursor', 'server_time']]);
        $this->assertNotNull($first->json('meta.next_cursor'));
        $this->assertTrue(Cache::has('pos.catalog.products'));
        $this->assertTrue(Cache::has('pos.settings'));

        $cursor = $first->json('meta.next_cursor');
        $second = $this->withHeaders($this->apiHeaders())
            ->get('/api/v1/sync/products?limit=1&cursor=' . urlencode($cursor));

        $second->assertOk();
        $second->assertJsonPath('data.0.id', (string) $productB->id);
        $this->assertNull($second->json('meta.next_cursor'));

        $productB->delete();

        $delta = $this->withHeaders($this->apiHeaders())
            ->get('/api/v1/sync/products?updated_since=' . urlencode(now()->subMinute()->toDateTimeString()));

        $delta->assertOk();
        $tombstone = collect($delta->json('data'))->firstWhere('id', (string) $productB->id);
        $this->assertNotNull($tombstone);
        $this->assertNotNull($tombstone['attributes']['deleted_at']);
        $this->assertArrayHasKey('attributes', $tombstone);

        $future = $this->withHeaders($this->apiHeaders())
            ->get('/api/v1/sync/products?updated_since=' . urlencode(now()->addMinute()->toDateTimeString()));

        $future->assertOk();
        $future->assertJsonCount(0, 'data');
    }

    public function test_units_pull_includes_conversion_fields_and_tombstones(): void
    {
        $pack = Unit::where('short_name', 'pack')->firstOrFail();
        $pack->update(['conversion_factor' => 12]);
        $pack->delete();

        $response = $this->withHeaders($this->apiHeaders())
            ->get('/api/v1/sync/units?updated_since=' . urlencode(now()->subMinute()->toDateTimeString()));

        $response->assertOk();
        $this->assertStringStartsWith('application/vnd.api+json', $response->headers->get('content-type'));
        $response->assertJsonPath('jsonapi.version', '1.0');

        $row = collect($response->json('data'))->firstWhere('id', (string) $pack->id);
        $this->assertNotNull($row);
        $this->assertSame('units', $row['type']);
        $this->assertEquals(12.0, $row['attributes']['conversion_factor']);
        $this->assertFalse($row['attributes']['allow_decimal']);
        $this->assertNotNull($row['attributes']['deleted_at']);
        $this->assertArrayHasKey('meta', $response->json());
        $response->assertJsonPath('meta.next_cursor', null);
        $this->assertTrue(Cache::has('pos.catalog.units'));
    }

    public function test_settings_pull_returns_currency_and_warm_cache(): void
    {
        $response = $this->withHeaders($this->apiHeaders())
            ->get('/api/v1/sync/settings');

        $response->assertOk();
        $this->assertStringStartsWith('application/vnd.api+json', $response->headers->get('content-type'));
        $response->assertJsonPath('jsonapi.version', '1.0');
        $response->assertJsonPath('data.0.type', 'settings');
        $response->assertJsonPath('data.0.attributes.company_name', 'Jade Store');
        $response->assertJsonPath('data.0.attributes.currency.code', 'PHP');
        $response->assertJsonStructure(['meta' => ['next_cursor', 'server_time']]);
        $this->assertTrue(Cache::has('pos.settings'));
        $this->assertTrue(Cache::has('pos.catalog.products'));
    }

    public function test_settings_pull_normalizes_legacy_non_utf8_text(): void
    {
        DB::table('settings')->update([
            'footer_text' => "Jade Store \xA9 2024",
            'updated_at' => now(),
        ]);

        $response = $this->withHeaders($this->apiHeaders())
            ->get('/api/v1/sync/settings');

        $response->assertOk();
        $this->assertSame('Jade Store © 2024', $response->json('data.0.attributes.footer_text'));
    }

    public function test_jsonapi_resource_shapes_for_products_units_sales_details_and_settings(): void
    {
        $product = $this->createProduct(['product_name' => 'Resource Product']);
        $unit = Unit::where('short_name', 'pc')->firstOrFail();
        $setting = Setting::with('currency')->firstOrFail();

        $request = JsonApiRequest::createFrom(Request::create('/api/v1/sync/products', 'GET'));

        $productResource = new ProductResource($product);
        $this->assertSame('products', $productResource->toType($request));
        $this->assertSame((string) $product->id, $productResource->toId($request));
        $this->assertArrayHasKey('product_name', $productResource->toAttributes($request));
        $this->assertArrayHasKey('baseUnit', $productResource->toRelationships($request));

        $unitResource = new UnitResource($unit);
        $this->assertSame('units', $unitResource->toType($request));
        $this->assertSame((string) $unit->id, $unitResource->toId($request));
        $this->assertArrayHasKey('conversion_factor', $unitResource->toAttributes($request));

        $settingResource = new SettingResource($setting);
        $this->assertSame('settings', $settingResource->toType($request));
        $this->assertArrayHasKey('currency', $settingResource->toAttributes($request));

        $sale = Sale::create([
            'date' => now()->toDateString(),
            'reference' => 'TEMP',
            'customer_name' => 'N/A',
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'paid_amount' => 1000,
            'total_amount' => 1000,
            'due_amount' => 0,
            'change_amount' => 0,
            'status' => 'Completed',
            'payment_status' => 'Paid',
            'payment_method' => 'Cash',
            'created_by' => 1,
        ]);

        $detail = SaleDetails::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'product_name' => $product->product_name,
            'product_code' => $product->product_code,
            'quantity' => 1,
            'unit_id' => $unit->id,
            'unit_short_name' => 'pc',
            'conversion_factor' => 1,
            'base_quantity' => 1,
            'price' => 1000,
            'unit_price' => 1000,
            'wholesale_price' => 0,
            'sub_total' => 1000,
            'product_discount_amount' => 0,
            'product_discount_type' => 'fixed',
            'product_tax_amount' => 0,
            'product_tax_type' => 'inclusive',
            'is_wholesale' => false,
        ]);

        $saleResource = new SaleResource($sale->load('saleDetails'));
        $this->assertSame('sales', $saleResource->toType($request));
        $this->assertSame((string) $sale->id, $saleResource->toId($request));
        $this->assertArrayHasKey('client_uuid', $saleResource->toAttributes($request));
        $this->assertSame(SaleDetailResource::class, $saleResource->toRelationships($request)['saleDetails']);

        $detailResource = new SaleDetailResource($detail);
        $this->assertSame('sale-details', $detailResource->toType($request));
        $this->assertSame((string) $detail->id, $detailResource->toId($request));
        $this->assertArrayHasKey('base_quantity', $detailResource->toAttributes($request));
        $relationships = $detailResource->toRelationships($request);
        $this->assertArrayHasKey('sale', $relationships);
        $this->assertArrayHasKey('product', $relationships);
        $this->assertArrayHasKey('unit', $relationships);
    }

    public function test_sync_sale_duplicate_client_uuid_does_not_double_deduct_stock(): void
    {
        $product = $this->createProduct([
            'product_price' => 10,
            'product_quantity' => 10,
            'product_unit' => 'pc',
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        $uuid = '22222222-2222-4222-8222-222222222222';
        $payload = $this->salePayload($uuid, [['product_id' => $product->id, 'quantity' => 2]]);

        $first = $this->withHeaders($this->apiHeaders())
            ->postJson(route('api.sync.sales.store'), $payload);

        $first->assertStatus(201);
        $this->assertStringStartsWith('application/vnd.api+json', $first->headers->get('content-type'));
        $first->assertJsonPath('jsonapi.version', '1.0');
        $first->assertJsonPath('data.type', 'sales');
        $first->assertJsonPath('data.attributes.client_uuid', $uuid);
        $first->assertJsonPath('meta.duplicate', false);
        $this->assertNotEmpty($first->json('meta.server_time'));

        $saleId = $first->json('data.id');
        $sale = Sale::findOrFail($saleId);
        $this->assertSame($uuid, $sale->client_uuid);
        $this->assertEquals(20.0, $sale->total_amount);
        $this->assertEquals(8.0, (float) $product->fresh()->product_quantity);

        $detail = SaleDetails::where('sale_id', $sale->id)->firstOrFail();
        $this->assertSame(2, (int) DB::table('sale_details')->where('id', $detail->id)->value('quantity'));
        $this->assertSame(2, (int) DB::table('sale_details')->where('id', $detail->id)->value('base_quantity'));
        $this->assertSame(1000, (int) DB::table('sale_details')->where('id', $detail->id)->value('price'));
        $this->assertSame(1, SalePayment::where('sale_id', $sale->id)->count());

        $second = $this->withHeaders($this->apiHeaders())
            ->postJson(route('api.sync.sales.store'), $payload);

        $second->assertStatus(200);
        $second->assertJsonPath('data.id', (string) $sale->id);
        $second->assertJsonPath('meta.duplicate', true);
        $this->assertEquals(8.0, (float) $product->fresh()->product_quantity);
        $this->assertSame(1, Sale::count());
        $this->assertSame(1, SaleDetails::count());
        $this->assertSame(1, SalePayment::count());
    }

    public function test_sync_sale_recalculates_multi_unit_prices_and_deducts_base_stock(): void
    {
        $pack = Unit::where('short_name', 'pack')->firstOrFail();
        $product = $this->createProduct([
            'product_price' => 10,
            'product_quantity' => 24,
            'product_unit' => 'pc',
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        ProductUnit::create([
            'product_id' => $product->id,
            'unit_id' => $pack->id,
            'conversion_factor' => 12,
            'b2c_price' => 12000,
            'b2b_price' => null,
            'b2b_min_qty' => null,
            'is_default' => false,
        ]);

        $response = $this->withHeaders($this->apiHeaders())
            ->postJson(route('api.sync.sales.store'), $this->salePayload(
                '33333333-3333-4333-8333-333333333333',
                [['product_id' => $product->id, 'unit_id' => $pack->id, 'quantity' => 1]],
                ['paid_amount' => 120]
            ));

        $response->assertStatus(201);

        $sale = Sale::firstOrFail();
        $this->assertEquals(120.0, $sale->total_amount);
        $this->assertEquals(120.0, $sale->paid_amount);
        $this->assertEquals(12.0, (float) $product->fresh()->product_quantity);

        $detail = SaleDetails::firstOrFail();
        $this->assertSame('pack', $detail->unit_short_name);
        $this->assertEquals(12.0, (float) $detail->conversion_factor);
        $this->assertEquals(12.0, (float) $detail->base_quantity);
        $this->assertEquals(1.0, (float) $detail->quantity);
        $this->assertSame(12000, (int) DB::table('sale_details')->where('id', $detail->id)->value('price'));
        $this->assertSame(12000, (int) DB::table('sale_details')->where('id', $detail->id)->value('sub_total'));
    }

    public function test_sync_sale_accepts_product_unit_when_duplicate_short_name_exists(): void
    {
        $existingPack = Unit::where('short_name', 'pack')->firstOrFail();
        $duplicatePack = Unit::create([
            'name' => 'Pack Duplicate',
            'short_name' => 'pack',
            'conversion_factor' => 12,
            'allow_decimal' => false,
            'is_active' => true,
            'created_by' => 1,
        ]);
        $this->assertGreaterThan((int) $existingPack->id, (int) $duplicatePack->id);

        $product = $this->createProduct([
            'product_price' => 10,
            'product_quantity' => 24,
            'product_unit' => 'pc',
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        ProductUnit::create([
            'product_id' => $product->id,
            'unit_id' => $duplicatePack->id,
            'conversion_factor' => 12,
            'b2c_price' => 12000,
            'b2b_price' => null,
            'b2b_min_qty' => null,
            'is_default' => false,
        ]);

        $response = $this->withHeaders($this->apiHeaders())
            ->postJson(route('api.sync.sales.store'), $this->salePayload(
                '77777777-7777-4777-8777-777777777777',
                [[
                    'product_id' => $product->id,
                    'unit_id' => $duplicatePack->id,
                    'unit_short_name' => 'pack',
                    'quantity' => 1,
                ]],
                ['paid_amount' => 120]
            ));

        $response->assertStatus(201);
        $sale = Sale::firstOrFail();
        $this->assertEquals(120.0, $sale->total_amount);
        $detail = SaleDetails::where('sale_id', $sale->id)->firstOrFail();
        $this->assertSame((int) $duplicatePack->id, (int) $detail->unit_id);
        $this->assertSame('pack', $detail->unit_short_name);
        $this->assertEquals(12.0, (float) $detail->base_quantity);
        $this->assertEquals(12.0, (float) $product->fresh()->product_quantity);
    }

    public function test_sync_sale_accepts_unit_short_name_only_with_duplicate_short_name_rows(): void
    {
        $existingPack = Unit::where('short_name', 'pack')->firstOrFail();
        $duplicatePack = Unit::create([
            'name' => 'Pack Duplicate Short Only',
            'short_name' => 'pack',
            'conversion_factor' => 12,
            'allow_decimal' => false,
            'is_active' => true,
            'created_by' => 1,
        ]);
        $this->assertGreaterThan((int) $existingPack->id, (int) $duplicatePack->id);

        $product = $this->createProduct([
            'product_price' => 10,
            'product_quantity' => 24,
            'product_unit' => 'pc',
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        ProductUnit::create([
            'product_id' => $product->id,
            'unit_id' => $duplicatePack->id,
            'conversion_factor' => 12,
            'b2c_price' => 12000,
            'b2b_price' => null,
            'b2b_min_qty' => null,
            'is_default' => false,
        ]);

        $response = $this->withHeaders($this->apiHeaders())
            ->postJson(route('api.sync.sales.store'), $this->salePayload(
                '88888888-8888-4888-8888-888888888888',
                [[
                    'product_id' => $product->id,
                    'unit_short_name' => 'pack',
                    'quantity' => 1,
                ]],
                ['paid_amount' => 120]
            ));

        $response->assertStatus(201);
        $sale = Sale::firstOrFail();
        $this->assertEquals(120.0, $sale->total_amount);
        $detail = SaleDetails::where('sale_id', $sale->id)->firstOrFail();
        $this->assertSame((int) $duplicatePack->id, (int) $detail->unit_id);
        $this->assertSame('pack', $detail->unit_short_name);
        $this->assertEquals(12.0, (float) $detail->base_quantity);
        $this->assertEquals(12.0, (float) $product->fresh()->product_quantity);
    }

    public function test_sync_sale_b2b_pricing_mode_forces_wholesale_price_below_threshold(): void
    {
        $product = $this->createProduct([
            'product_price' => 10,
            'product_quantity' => 10,
            'product_unit' => 'pc',
            'product_minimum_purchase_as_wholesale' => 5,
            'product_wholesale_price' => 8,
        ]);

        $response = $this->withHeaders($this->apiHeaders())
            ->postJson(route('api.sync.sales.store'), $this->salePayload(
                '66666666-6666-4666-8666-666666666666',
                [['product_id' => $product->id, 'quantity' => 1]],
                ['pricing_mode' => 'b2b', 'paid_amount' => 8]
            ));

        $response->assertStatus(201);

        $sale = Sale::firstOrFail();
        $this->assertEquals(8.0, $sale->total_amount);
        $this->assertEquals(9.0, (float) $product->fresh()->product_quantity);

        $detail = SaleDetails::firstOrFail();
        $this->assertSame(800, (int) DB::table('sale_details')->where('id', $detail->id)->value('price'));
        $this->assertSame(800, (int) DB::table('sale_details')->where('id', $detail->id)->value('sub_total'));
        $this->assertSame(1, (int) DB::table('sale_details')->where('id', $detail->id)->value('is_wholesale'));
    }

    public function test_sync_sale_insufficient_stock_returns_422_with_no_writes(): void
    {
        $product = $this->createProduct([
            'product_price' => 10,
            'product_quantity' => 1,
            'product_unit' => 'pc',
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        $response = $this->withHeaders($this->apiHeaders())
            ->postJson(route('api.sync.sales.store'), $this->salePayload(
                '44444444-4444-4444-8444-444444444444',
                [['product_id' => $product->id, 'quantity' => 2]]
            ));

        $response->assertStatus(422);
        $this->assertStringStartsWith('application/vnd.api+json', $response->headers->get('content-type'));
        $response->assertJsonPath('jsonapi.version', '1.0');
        $response->assertJsonPath('errors.0.status', '422');
        $response->assertJsonPath('errors.0.title', 'Insufficient stock');

        $this->assertSame(0, Sale::count());
        $this->assertSame(0, SaleDetails::count());
        $this->assertSame(0, SalePayment::count());
        $this->assertEquals(1.0, (float) $product->fresh()->product_quantity);
    }

    public function test_sync_sale_rejects_fractional_discrete_quantity_without_writes(): void
    {
        $product = $this->createProduct([
            'product_price' => 10,
            'product_quantity' => 10,
            'product_unit' => 'pc',
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        $response = $this->withHeaders($this->apiHeaders())
            ->postJson(route('api.sync.sales.store'), $this->salePayload(
                '55555555-5555-4555-8555-555555555555',
                [['product_id' => $product->id, 'quantity' => 1.5]]
            ));

        $response->assertStatus(422);
        $response->assertJsonPath('errors.0.title', 'Invalid quantity');
        $this->assertSame(0, Sale::count());
        $this->assertSame(0, SaleDetails::count());
        $this->assertEquals(10.0, (float) $product->fresh()->product_quantity);
    }

    public function test_sync_sale_validation_errors_are_jsonapi_shaped(): void
    {
        $response = $this->withHeaders($this->apiHeaders())
            ->postJson(route('api.sync.sales.store'), [
                'client_uuid' => 'not-a-uuid',
                'items' => [],
            ]);

        $response->assertStatus(422);
        $this->assertStringStartsWith('application/vnd.api+json', $response->headers->get('content-type'));
        $response->assertJsonPath('jsonapi.version', '1.0');
        $response->assertJsonStructure(['errors' => [['status', 'title', 'detail', 'source' => ['pointer']]]]);
    }

    public function test_laravel13_csrf_middleware_cache_config_and_typed_config_getters(): void
    {
        $this->assertTrue(class_exists(PreventRequestForgery::class));
        $this->assertFileDoesNotExist(app_path('Http/Middleware/VerifyCsrfToken.php'));

        $kernel = app(\App\Http\Kernel::class);
        $reflection = new \ReflectionClass($kernel);
        $property = $reflection->getProperty('middlewareGroups');
        $property->setAccessible(true);
        $groups = $property->getValue($kernel);

        $this->assertContains(PreventRequestForgery::class, $groups['web']);
        $this->assertNotContains('App\\Http\\Middleware\\VerifyCsrfToken', $groups['web']);

        $this->assertFalse(config('cache.serializable_classes'));

        $this->assertIsString(Config::string('pos.currency.code'));
        $this->assertIsArray(Config::array('pos.payments.credit_methods'));
        $this->assertIsBool(Config::boolean('pos.payments.allow_partial'));
        $this->assertSame(100, Config::integer('pos.sync.page_size', 100));
        $this->assertSame(2.0, Config::float('pos.currency.decimal_places', 2));

        $user = User::where('email', 'super.admin@test.com')->firstOrFail();
        $this->assertArrayNotHasKey('api_token', $user->toArray());
        $this->assertArrayNotHasKey('password', $user->toArray());
    }
}
