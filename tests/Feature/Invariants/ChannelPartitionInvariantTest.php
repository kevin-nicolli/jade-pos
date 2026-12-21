<?php

namespace Tests\Feature\Invariants;

use App\Services\Analytics\AnalyticsService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Modules\Sale\Entities\Sale;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class ChannelPartitionInvariantTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();
        $this->actingAs($this->adminUser());
        Cache::flush();
    }

    private function makeSale(string $channel, int $totalCents, ?string $date = null): Sale
    {
        return Sale::create([
            'date' => $date ?? CarbonImmutable::today()->toDateString(),
            'reference' => 'TEMP',
            'sale_channel' => $channel,
            'customer_name' => 'Walk-in',
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'paid_amount' => $totalCents,
            'total_amount' => $totalCents,
            'due_amount' => 0,
            'change_amount' => 0,
            'status' => 'Completed',
            'payment_status' => 'Paid',
            'payment_method' => 'Cash',
            'created_by' => $this->adminUser()->id,
        ]);
    }

    public function test_b2c_plus_b2b_equals_all_for_completed_sales_without_returns_or_expenses(): void
    {
        $today = CarbonImmutable::today()->toDateString();
        $this->makeSale('b2c', 10000, $today);
        $this->makeSale('b2b', 25000, $today);

        $service = app(AnalyticsService::class);
        $summaries = [];

        foreach (['all', 'b2c', 'b2b'] as $channel) {
            $range = $service->resolveRange('custom', $today, $today, $channel);
            $summaries[$channel] = $service->profitLossSummary($range);
        }

        foreach (['revenue_amount', 'cogs_amount', 'gross_profit_amount', 'net_profit_amount'] as $key) {
            $this->assertEqualsWithDelta(
                (float) $summaries['all'][$key],
                (float) $summaries['b2c'][$key] + (float) $summaries['b2b'][$key],
                0.0001,
                "B2C + B2B must equal All for {$key}."
            );
        }
    }

    public function test_b2c_plus_b2b_equals_all_with_sale_returns_expenses_and_mixed_wholesale_cart(): void
    {
        $this->markTestIncomplete(
            'Known gap from SYSTEM_E2E_AUDIT.md section 2.2 (Channel rules): sale returns and expenses are not channel-filtered, so B2C + B2B != All. Target behavior is scheduled for Commit 5.'
        );
    }
}
