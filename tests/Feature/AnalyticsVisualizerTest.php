<?php

namespace Tests\Feature;

use App\Ai\Agents\AnalyticsVisualizerAgent;
use App\Ai\Tools\Analytics\CategoryUnitBreakdownTool;
use App\Ai\Tools\Analytics\PeakHoursTool;
use App\Ai\Tools\Analytics\PeriodSalesProfitTrendTool;
use App\Ai\Tools\Analytics\TopSlowProductsTool;
use App\Services\Analytics\AnalyticsAskService;
use App\Services\Analytics\AnalyticsService;
use App\Services\Analytics\ChartSpecValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request as ToolRequest;
use Modules\Expense\Entities\Expense;
use Modules\Expense\Entities\ExpenseCategory;
use Modules\People\Entities\Customer;
use Modules\Product\Entities\Product;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleDetails;
use Modules\SalesReturn\Entities\SaleReturn;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class AnalyticsVisualizerTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();
        $this->actingAs($this->adminUser());
        config(['ai.insights.enabled' => false]);
    }

    private function validAgentPayload(): array
    {
        return [
            'title' => 'Profit vs Expenses — Last 30 days',
            'summary' => 'Revenue stayed ahead of expenses for the selected period.',
            'recommendations' => [
                'Keep monitoring daily expenses against revenue.',
                'Restock fast-moving products before the weekend.',
            ],
            'chart_spec' => [
                'type' => 'line',
                'labels' => ['Nov 21', 'Nov 22'],
                'datasets' => [
                    ['label' => 'Revenue', 'data' => [1200, 1800]],
                    ['label' => 'Expenses', 'data' => [700, 900]],
                ],
                'value_format' => 'currency',
            ],
        ];
    }

    private function createSale(Product $product, array $overrides = []): Sale
    {
        $quantity = (float) ($overrides['quantity'] ?? 2);
        $baseQuantity = array_key_exists('base_quantity', $overrides) ? $overrides['base_quantity'] : $quantity;
        $subTotal = (int) ($overrides['sub_total'] ?? 10000);
        $date = $overrides['date'] ?? now()->toDateString();
        $customerName = $overrides['customer_name'] ?? 'Walk-in';

        $sale = Sale::create([
            'date' => $date,
            'reference' => 'TEMP',
            'customer_id' => $overrides['customer_id'] ?? null,
            'customer_name' => $customerName,
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'paid_amount' => $overrides['paid_amount'] ?? $subTotal,
            'total_amount' => $subTotal,
            'due_amount' => $overrides['due_amount'] ?? 0,
            'status' => 'Completed',
            'payment_status' => 'Paid',
            'payment_method' => $overrides['payment_method'] ?? 'Cash',
            'note' => $overrides['note'] ?? null,
            'created_by' => 1,
        ]);

        SaleDetails::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'product_name' => $product->product_name,
            'product_code' => $product->product_code,
            'quantity' => $quantity,
            'unit_short_name' => $overrides['unit_short_name'] ?? 'pc',
            'conversion_factor' => 1,
            'base_quantity' => $baseQuantity,
            'price' => (int) ($overrides['price'] ?? 5000),
            'unit_price' => (int) ($overrides['price'] ?? 5000),
            'wholesale_price' => 0,
            'sub_total' => $subTotal,
            'product_discount_amount' => 0,
            'product_discount_type' => 'fixed',
            'product_tax_amount' => 0,
            'product_tax_type' => 'inclusive',
            'is_wholesale' => (bool) ($overrides['is_wholesale'] ?? false),
        ]);

        return $sale;
    }

    public function test_agent_is_structured_with_read_only_analytics_tools_and_expected_schema(): void
    {
        $range = app(AnalyticsService::class)->resolveRange('30d');
        $agent = new AnalyticsVisualizerAgent($range);

        $this->assertInstanceOf(HasStructuredOutput::class, $agent);
        $this->assertInstanceOf(HasTools::class, $agent);

        $tools = iterator_to_array($agent->tools());
        $this->assertCount(5, $tools);
        foreach ($tools as $tool) {
            $this->assertInstanceOf(Tool::class, $tool);
            $this->assertStringContainsString('Read-only', (string) $tool->description());
        }
        $this->assertInstanceOf(PeriodSalesProfitTrendTool::class, $tools[0]);
        $this->assertInstanceOf(CategoryUnitBreakdownTool::class, $tools[1]);
        $this->assertInstanceOf(PeakHoursTool::class, $tools[3]);
        $this->assertInstanceOf(TopSlowProductsTool::class, $tools[4]);

        $schema = $agent->schema(new JsonSchemaTypeFactory());
        $this->assertSame(['title', 'summary', 'recommendations', 'chart_spec'], array_keys($schema));

        $encoded = json_encode(array_map(fn ($type) => $type->toArray(), $schema));
        foreach (['title', 'summary', 'recommendations', 'chart_spec', 'labels', 'datasets', 'value_format', 'currency', 'number', 'percent', 'bar', 'line', 'doughnut'] as $needle) {
            $this->assertStringContainsString($needle, (string) $encoded);
        }
    }

    public function test_chart_spec_validator_whitelists_fields_and_rejects_unsafe_or_invalid_specs(): void
    {
        $validator = app(ChartSpecValidator::class);

        $payload = $this->validAgentPayload();
        $payload['chart_spec']['image_url'] = 'https://example.test/ai-chart.png';
        $payload['chart_spec']['datasets'][0]['backgroundImage'] = 'data:image/png;base64,AAAA';

        $validated = $validator->validateResponse($payload);
        $this->assertSame('line', $validated['chart_spec']['type']);
        $this->assertSame('currency', $validated['chart_spec']['value_format']);
        $this->assertArrayNotHasKey('image_url', $validated['chart_spec']);
        $this->assertArrayNotHasKey('backgroundImage', $validated['chart_spec']['datasets'][0]);

        $invalidPayloads = [];

        $badType = $this->validAgentPayload();
        $badType['chart_spec']['type'] = 'pie';
        $invalidPayloads[] = $badType;

        $badImageType = $this->validAgentPayload();
        $badImageType['chart_spec'] = [
            'type' => 'image',
            'image_url' => 'https://example.test/chart.png',
            'labels' => ['A'],
            'datasets' => [['label' => 'X', 'data' => [1]]],
            'value_format' => 'currency',
        ];
        $invalidPayloads[] = $badImageType;

        $badLength = $this->validAgentPayload();
        $badLength['chart_spec']['datasets'][0]['data'] = [1];
        $invalidPayloads[] = $badLength;

        $nonNumeric = $this->validAgentPayload();
        $nonNumeric['chart_spec']['datasets'][0]['data'] = ['100', 'DROP TABLE sales'];
        $invalidPayloads[] = $nonNumeric;

        $badFormat = $this->validAgentPayload();
        $badFormat['chart_spec']['value_format'] = 'html';
        $invalidPayloads[] = $badFormat;

        $emptyRecommendations = $this->validAgentPayload();
        $emptyRecommendations['recommendations'] = [];
        $invalidPayloads[] = $emptyRecommendations;

        $emptyLabels = $this->validAgentPayload();
        $emptyLabels['chart_spec']['labels'] = [];
        $emptyLabels['chart_spec']['datasets'][0]['data'] = [];
        $emptyLabels['chart_spec']['datasets'][1]['data'] = [];
        $invalidPayloads[] = $emptyLabels;

        foreach ($invalidPayloads as $invalid) {
            $rejected = false;
            try {
                $validator->validateResponse($invalid);
            } catch (ValidationException) {
                $rejected = true;
            }
            $this->assertTrue($rejected, 'Invalid AI structured output should be rejected.');
        }
    }

    public function test_disabled_ai_uses_rule_based_fallback_without_prompting_agent(): void
    {
        config(['ai.insights.enabled' => false]);
        AnalyticsVisualizerAgent::fake([$this->validAgentPayload()]);

        $response = $this->postJson(route('analytics.ask'), [
            'question' => 'Profit vs Expenses (30d)',
            'date_range' => '30d',
            'report_type' => 'profit_loss',
        ]);

        $response->assertOk()
            ->assertJsonPath('source', 'rule_based')
            ->assertJsonPath('fallback_reason', 'disabled')
            ->assertJsonPath('cached', false)
            ->assertJsonPath('enabled', false)
            ->assertJsonStructure([
                'title',
                'summary',
                'recommendations',
                'chart_spec' => ['type', 'labels', 'datasets', 'value_format'],
                'range' => ['preset', 'start_date', 'end_date', 'label', 'days'],
            ]);

        $this->assertSame('line', $response->json('chart_spec.type'));
        $this->assertSame('currency', $response->json('chart_spec.value_format'));
        $this->assertCount(30, $response->json('chart_spec.labels'));
        $this->assertNotEmpty($response->json('summary'));
        $this->assertNotEmpty($response->json('recommendations'));
        $this->assertSame(30, app(AnalyticsAskService::class)->cacheMinutes());

        AnalyticsVisualizerAgent::assertNeverPrompted();
    }

    public function test_enabled_ai_response_is_validated_and_cached_by_question_and_date_range(): void
    {
        config(['ai.insights.enabled' => true]);
        Cache::flush();
        AnalyticsVisualizerAgent::fake([$this->validAgentPayload(), $this->validAgentPayload()]);

        $first = $this->postJson(route('analytics.ask'), [
            'question' => 'Profit vs Expenses (30d)',
            'date_range' => '30d',
        ]);
        $first->assertOk()
            ->assertJsonPath('source', 'ai')
            ->assertJsonPath('cached', false)
            ->assertJsonPath('title', 'Profit vs Expenses — Last 30 days')
            ->assertJsonPath('chart_spec.type', 'line');

        $second = $this->postJson(route('analytics.ask'), [
            'question' => '  Profit vs Expenses   (30d) ',
            'date_range' => '30d',
        ]);
        $second->assertOk()
            ->assertJsonPath('source', 'ai')
            ->assertJsonPath('cached', true);

        AnalyticsVisualizerAgent::assertPromptedTimes(1);

        $differentRange = $this->postJson(route('analytics.ask'), [
            'question' => 'Profit vs Expenses (30d)',
            'date_range' => '7d',
        ]);
        $differentRange->assertOk()
            ->assertJsonPath('source', 'ai')
            ->assertJsonPath('cached', false);

        AnalyticsVisualizerAgent::assertPromptedTimes(2);
    }

    public function test_provider_failure_and_invalid_ai_output_fall_back_gracefully(): void
    {
        config(['ai.insights.enabled' => true]);
        Cache::flush();

        AnalyticsVisualizerAgent::fake(function () {
            throw new \RuntimeException('Provider is offline.');
        });

        $this->postJson(route('analytics.ask'), [
            'question' => 'Peak Hours',
            'date_range' => '30d',
        ])->assertOk()
            ->assertJsonPath('source', 'rule_based')
            ->assertJsonPath('fallback_reason', 'provider_error')
            ->assertJsonPath('chart_spec.type', 'bar');

        Cache::flush();
        $invalid = $this->validAgentPayload();
        $invalid['chart_spec']['type'] = 'pie';
        AnalyticsVisualizerAgent::fake([$invalid]);

        $this->postJson(route('analytics.ask'), [
            'question' => 'Top 10 Profit Items',
            'date_range' => '30d',
        ])->assertOk()
            ->assertJsonPath('source', 'rule_based')
            ->assertJsonPath('fallback_reason', 'invalid_output')
            ->assertJsonPath('chart_spec.type', 'bar');

        $validator = app(ChartSpecValidator::class);
        $this->assertSame('bar', $validator->validateResponse([
            'title' => 'Fallback',
            'summary' => 'Summary',
            'recommendations' => ['Action'],
            'chart_spec' => [
                'type' => 'bar',
                'labels' => ['A'],
                'datasets' => [['label' => 'X', 'data' => [1]]],
                'value_format' => 'number',
            ],
        ])['chart_spec']['type']);
    }

    public function test_ask_cache_separates_report_types_and_does_not_cache_provider_errors(): void
    {
        config(['ai.insights.enabled' => true]);
        Cache::flush();
        AnalyticsVisualizerAgent::fake(fn () => $this->validAgentPayload());

        $this->postJson(route('analytics.ask'), [
            'question' => 'Peak Hours',
            'date_range' => '30d',
            'report_type' => 'dashboard',
        ])->assertOk()
            ->assertJsonPath('source', 'ai')
            ->assertJsonPath('cached', false);

        $this->postJson(route('analytics.ask'), [
            'question' => 'Peak Hours',
            'date_range' => '30d',
            'report_type' => 'sales',
        ])->assertOk()
            ->assertJsonPath('source', 'ai')
            ->assertJsonPath('cached', false);

        $this->postJson(route('analytics.ask'), [
            'question' => 'Peak Hours',
            'date_range' => '30d',
            'report_type' => 'dashboard',
        ])->assertOk()
            ->assertJsonPath('source', 'ai')
            ->assertJsonPath('cached', true);

        AnalyticsVisualizerAgent::assertPromptedTimes(2);

        AnalyticsVisualizerAgent::fake(function () {
            throw new \RuntimeException('Provider is offline.');
        });

        $this->postJson(route('analytics.ask'), [
            'question' => 'Payment Mix',
            'date_range' => '30d',
        ])->assertOk()
            ->assertJsonPath('source', 'rule_based')
            ->assertJsonPath('fallback_reason', 'provider_error')
            ->assertJsonPath('cached', false);

        AnalyticsVisualizerAgent::fake(fn () => $this->validAgentPayload());

        $this->postJson(route('analytics.ask'), [
            'question' => 'Payment Mix',
            'date_range' => '30d',
        ])->assertOk()
            ->assertJsonPath('source', 'ai')
            ->assertJsonPath('cached', false);
    }

    public function test_ask_validation_trims_questions_rejects_blank_text_and_enforces_range_limit(): void
    {
        $this->postJson(route('analytics.ask'), [
            'question' => '   ',
            'date_range' => '30d',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('question');

        $this->postJson(route('analytics.ask'), [
            'question' => 'Peak Hours',
            'date_range' => 'custom',
            'start_date' => now()->subDays(367)->toDateString(),
            'end_date' => now()->toDateString(),
        ])->assertStatus(422)
            ->assertJsonValidationErrors('date_range');

        config(['ai.insights.enabled' => false]);

        $this->postJson(route('analytics.ask'), [
            'question' => '  Peak   Hours  ',
            'date_range' => '30d',
        ])->assertOk()
            ->assertJsonPath('question', 'Peak Hours')
            ->assertJsonPath('source', 'rule_based');

        $this->postJson(route('analytics.pin'), [
            'title' => '   ',
            'chart_spec' => $this->validAgentPayload()['chart_spec'],
        ])->assertStatus(422)
            ->assertJsonValidationErrors('title');
    }

    public function test_rule_based_fallback_handles_empty_payments_and_truncates_long_labels(): void
    {
        config(['ai.insights.enabled' => false]);
        Cache::flush();

        $longName = str_repeat('Very Long Product Name ', 6);
        $product = $this->createProduct([
            'product_name' => $longName,
            'product_cost' => 10,
            'product_price' => 15,
            'product_quantity' => 25,
        ]);
        DB::table('products')->where('id', $product->id)->update(['created_at' => now()->subDays(60)]);

        $payments = $this->postJson(route('analytics.ask'), [
            'question' => 'Payment Mix',
            'date_range' => '30d',
        ]);
        $payments->assertOk()
            ->assertJsonPath('source', 'rule_based')
            ->assertJsonPath('chart_spec.labels', ['No payments']);
        $this->assertStringContainsString('No completed payments', $payments->json('summary'));

        $slow = $this->postJson(route('analytics.ask'), [
            'question' => 'Slow moving products',
            'date_range' => '30d',
        ]);
        $slow->assertOk()
            ->assertJsonPath('source', 'rule_based');
        $this->assertLessThanOrEqual(80, mb_strlen($slow->json('chart_spec.labels.0')));
        $this->assertSame(80, mb_strlen($slow->json('chart_spec.labels.0')));
        app(ChartSpecValidator::class)->validateSpec($slow->json('chart_spec'));
    }

    public function test_tools_and_prompt_return_aggregates_with_zero_customer_pii(): void
    {
        $customer = Customer::create([
            'customer_name' => 'Private Customer Name',
            'customer_email' => 'private.customer@example.test',
            'customer_phone' => '+639171112222',
            'city' => 'PrivateCity',
            'country' => 'PH',
            'address' => 'Secret Street 42',
            'created_by' => 1,
        ]);

        $product = $this->createProduct([
            'product_name' => 'Analytics Rice',
            'product_cost' => 40,
            'product_price' => 50,
            'product_quantity' => 20,
        ]);

        $this->createSale($product, [
            'customer_id' => $customer->id,
            'customer_name' => 'Private Customer Name',
            'note' => 'Secret note for private.customer@example.test phone 09179998888',
            'payment_method' => 'Cash',
            'sub_total' => 10000,
            'quantity' => 2,
            'base_quantity' => 2,
            'unit_short_name' => 'pc',
            'is_wholesale' => false,
        ]);

        $this->createSale($product, [
            'customer_id' => $customer->id,
            'customer_name' => 'Private Customer Name',
            'note' => 'Secret note for private.customer@example.test phone 09179998888',
            'payment_method' => 'GCash',
            'sub_total' => 6000,
            'quantity' => 1,
            'base_quantity' => 0.5,
            'unit_short_name' => 'kg',
            'is_wholesale' => true,
        ]);

        $unsold = $this->createProduct([
            'product_name' => 'Slow Product',
            'product_quantity' => 50,
            'product_cost' => 10,
            'product_price' => 20,
        ]);
        DB::table('products')->where('id', $unsold->id)->update(['created_at' => now()->subDays(60)]);

        $range = app(AnalyticsService::class)->resolveRange('30d');
        $agent = new AnalyticsVisualizerAgent($range);
        $tools = iterator_to_array($agent->tools());

        $requests = [
            new ToolRequest(['group_by' => 'daily']),
            new ToolRequest(['dimension' => 'category']),
            new ToolRequest([]),
            new ToolRequest([]),
            new ToolRequest(['mode' => 'top', 'metric' => 'profit', 'limit' => 10]),
        ];

        $payloads = [];
        foreach ($tools as $index => $tool) {
            $payload = (string) $tool->handle($requests[$index]);
            $decoded = json_decode($payload, true);
            $this->assertIsArray($decoded);
            $this->assertArrayNotHasKey('customer_name', $decoded);
            $this->assertArrayNotHasKey('customer_email', $decoded);
            $this->assertArrayNotHasKey('customer_phone', $decoded);
            $payloads[] = $payload;
        }

        $payloads[] = (string) $tools[1]->handle(new ToolRequest(['dimension' => 'unit']));
        $payloads[] = (string) $tools[1]->handle(new ToolRequest(['dimension' => 'channel']));
        $payloads[] = (string) $tools[4]->handle(new ToolRequest(['mode' => 'slow', 'limit' => 5]));

        $joined = implode("\n", $payloads);
        foreach ([
            'Private Customer Name',
            'private.customer@example.test',
            '+639171112222',
            '09179998888',
            'Secret Street 42',
            'Secret note',
        ] as $pii) {
            $this->assertStringNotContainsString($pii, $joined);
        }

        $channelPayload = json_decode($payloads[6], true);
        $this->assertContains('B2C', $channelPayload['labels']);
        $this->assertContains('B2B', $channelPayload['labels']);

        $slowPayload = json_decode($payloads[7], true);
        $this->assertContains($unsold->product_name, $slowPayload['labels']);

        config(['ai.insights.enabled' => true]);
        Cache::flush();
        $capturedPrompt = null;
        AnalyticsVisualizerAgent::fake(function ($prompt) use (&$capturedPrompt) {
            $capturedPrompt = (string) $prompt;

            return $this->validAgentPayload();
        });

        $this->postJson(route('analytics.ask'), [
            'question' => 'Top 10 Profit Items',
            'date_range' => '30d',
            'report_type' => 'sales',
        ])->assertOk()->assertJsonPath('source', 'ai');

        $this->assertIsString($capturedPrompt);
        $this->assertStringContainsString('Top 10 Profit Items', $capturedPrompt);
        $this->assertStringContainsString('Use the read-only analytics tools', $capturedPrompt);
        foreach (['Private Customer Name', 'private.customer@example.test', '+639171112222', 'Secret Street 42'] as $pii) {
            $this->assertStringNotContainsString($pii, $capturedPrompt);
        }
    }

    public function test_analytics_service_computes_aggregates_with_unit_conversion_returns_and_expenses(): void
    {
        $category = $this->createCategory('Staples');
        $product = $this->createProduct([
            'category_id' => $category->id,
            'product_name' => 'Rice Sack',
            'product_cost' => 40,
            'product_price' => 50,
            'product_quantity' => 20,
        ]);
        $unsold = $this->createProduct([
            'product_name' => 'No Sales Item',
            'product_cost' => 10,
            'product_price' => 20,
            'product_quantity' => 12,
        ]);
        DB::table('products')->where('id', $unsold->id)->update(['created_at' => now()->subDays(60)]);

        $this->createSale($product, [
            'sub_total' => 10000,
            'quantity' => 2,
            'base_quantity' => 2,
            'unit_short_name' => 'pc',
            'is_wholesale' => false,
            'payment_method' => 'Cash',
        ]);

        $this->createSale($product, [
            'sub_total' => 6000,
            'quantity' => 1,
            'base_quantity' => 0.5,
            'unit_short_name' => 'kg',
            'is_wholesale' => true,
            'payment_method' => 'GCash',
        ]);

        SaleReturn::create([
            'date' => now()->toDateString(),
            'reference' => 'TEMP',
            'customer_name' => 'Walk-in',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'paid_amount' => 1000,
            'total_amount' => 1000,
            'due_amount' => 0,
            'status' => 'Completed',
            'payment_status' => 'Paid',
            'payment_method' => 'Cash',
            'created_by' => 1,
        ]);

        $expenseCategory = ExpenseCategory::create([
            'category_name' => 'Utilities',
            'category_description' => 'Test category',
        ]);
        Expense::create([
            'category_id' => $expenseCategory->id,
            'date' => now()->toDateString(),
            'reference' => 'TEMP',
            'details' => 'Electric bill',
            'amount' => 3,
            'created_by' => 1,
        ]);

        $service = app(AnalyticsService::class);
        $range = $service->resolveRange('30d');

        $trend = $service->salesProfitTrend($range);
        $this->assertEquals(150.0, $trend['totals']['revenue']);
        $this->assertEquals(50.0, $trend['totals']['gross_profit']);
        $this->assertEquals(3.0, $trend['totals']['expenses']);
        $this->assertEquals(47.0, $trend['totals']['net_profit']);

        $channel = $service->channelBreakdown($range);
        $rows = collect($channel['rows'])->keyBy('bucket');
        $this->assertEquals(100.0, $rows['B2C']['revenue']);
        $this->assertEquals(20.0, $rows['B2C']['profit']);
        $this->assertEquals(60.0, $rows['B2B']['revenue']);
        $this->assertEquals(40.0, $rows['B2B']['profit']);
        $this->assertEquals(66.7, $rows['B2B']['margin_percent']);

        $categories = $service->categoryUnitBreakdown($range, 'category');
        $this->assertContains('Staples', $categories['labels']);

        $units = $service->categoryUnitBreakdown($range, 'unit');
        $this->assertContains('pc', $units['labels']);
        $this->assertContains('kg', $units['labels']);

        $payments = $service->paymentMix($range);
        $this->assertContains('Cash', $payments['labels']);
        $this->assertContains('GCash', $payments['labels']);
        $this->assertEquals(160.0, array_sum($payments['datasets'][0]['data']));

        $peaks = $service->peakHours($range);
        $this->assertCount(24, $peaks['labels']);
        $this->assertCount(7, $peaks['weekday_labels']);
        $this->assertNotSame('', $peaks['peak_hour']);

        $top = $service->topProducts($range, 'profit', 10);
        $this->assertSame(['Rice Sack'], $top['labels']);
        $this->assertEquals(60.0, $top['rows'][0]['profit']);

        $slow = $service->slowProducts($range, 10);
        $this->assertContains($unsold->product_name, $slow['labels']);
        $this->assertNotContains($product->product_name, $slow['labels']);
    }

    public function test_pin_to_dashboard_renders_validated_chart_and_can_be_removed(): void
    {
        $spec = $this->validAgentPayload()['chart_spec'];
        $spec['image_url'] = 'https://example.test/should-not-render.png';

        $pinResponse = $this->postJson(route('analytics.pin'), [
            'title' => 'Pinned Profit Trend',
            'chart_spec' => $spec,
        ]);

        $pinResponse->assertOk()->assertJsonPath('pinned', true);
        $this->assertArrayNotHasKey('image_url', $pinResponse->json('pin.chart_spec'));
        $pinId = $pinResponse->json('pin.id');

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Pinned charts')
            ->assertSee('Pinned Profit Trend')
            ->assertSee('data-pinned-charts', false)
            ->assertSee('data-analytics-chart-root', false)
            ->assertSee('build/assets/analytics-', false)
            ->assertDontSee('should-not-render.png', false);

        $this->delete(route('analytics.unpin'), ['id' => $pinId])
            ->assertRedirect();

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Pinned Profit Trend');
    }

    public function test_reports_page_renders_ask_your_data_bar_chips_and_chart_wrapper(): void
    {
        $this->get(route('profit-loss-report.index'))
            ->assertOk()
            ->assertSee('Ask Your Data')
            ->assertSee('Profit vs Expenses (30d)')
            ->assertSee('Peak Hours')
            ->assertSee('B2C vs B2B Margin')
            ->assertSee('Top 10 Profit Items')
            ->assertSee('data-ask-root', false)
            ->assertSee('data-ask-fallback', false)
            ->assertSee('data-analytics-chart-root', false)
            ->assertSee('Business brief')
            ->assertSee('data-insights-root', false)
            ->assertSee('Export CSV')
            ->assertSee('Pin to Dashboard');
    }
}
