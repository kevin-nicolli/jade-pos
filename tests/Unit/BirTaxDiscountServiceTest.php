<?php

namespace Tests\Unit;

use App\Services\BirTaxDiscountService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class BirTaxDiscountServiceTest extends TestCase
{
    private BirTaxDiscountService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new BirTaxDiscountService();
    }

    public function test_regular_vatable_item_extracts_vat_from_inclusive_price(): void
    {
        $result = $this->service->calculate([[
            'unit_price' => '112.00',
            'quantity' => 1,
            'unit' => 'pc',
            'tax_class' => 'vatable',
            'is_basic_necessity' => false,
        ]], 'vat', 'none');

        $this->assertSame('112.00', $result['gross_total']);
        $this->assertSame('100.00', $result['vatable_sales']);
        $this->assertSame('0.00', $result['vat_exempt_sales']);
        $this->assertSame('0.00', $result['zero_rated_sales']);
        $this->assertSame('12.00', $result['vat_amount']);
        $this->assertSame('0.00', $result['discount_amount']);
        $this->assertSame('112.00', $result['net_payable']);

        $line = $result['lines'][0];
        $this->assertSame('none', $line['discount_source']);
        $this->assertSame('100.00', $line['vatable_sales']);
        $this->assertSame('12.00', $line['vat_amount']);
    }

    public function test_non_vat_store_keeps_zero_vat_without_dividing_by_1_12(): void
    {
        $result = $this->service->calculate([[
            'unit_price' => '112.00',
            'quantity' => 1,
            'unit' => 'pc',
            'tax_class' => 'vatable',
        ]], 'non_vat', 'none');

        $this->assertSame('112.00', $result['vatable_sales']);
        $this->assertSame('0.00', $result['vat_amount']);
        $this->assertSame('112.00', $result['net_payable']);
    }

    public function test_vat_exempt_and_zero_rated_items_use_their_own_sales_buckets(): void
    {
        $result = $this->service->calculate([
            [
                'unit_price' => '50.00',
                'quantity' => 1,
                'unit' => 'pc',
                'tax_class' => 'vat_exempt',
            ],
            [
                'unit_price' => '75.00',
                'quantity' => 1,
                'unit' => 'pc',
                'tax_class' => 'zero_rated',
            ],
        ]);

        $this->assertSame('0.00', $result['vatable_sales']);
        $this->assertSame('50.00', $result['vat_exempt_sales']);
        $this->assertSame('75.00', $result['zero_rated_sales']);
        $this->assertSame('0.00', $result['vat_amount']);
        $this->assertSame('125.00', $result['net_payable']);
    }

    public function test_twenty_percent_sc_pwd_discount_on_vatable_eligible_item(): void
    {
        $result = $this->service->calculate([[
            'unit_price' => '112.00',
            'quantity' => 1,
            'unit' => 'pc',
            'tax_class' => 'vatable',
            'is_20pct_sc_pwd_eligible' => true,
        ]], 'vat', 'sc');

        $this->assertSame('0.00', $result['vatable_sales']);
        $this->assertSame('100.00', $result['vat_exempt_sales']);
        $this->assertSame('0.00', $result['vat_amount']);
        $this->assertSame('20.00', $result['discount_amount']);
        $this->assertSame('80.00', $result['net_payable']);
        $this->assertSame('0.00', $result['bnpc_discount_used']);
        $this->assertSame('statutory_20pct', $result['lines'][0]['discount_source']);
    }

    public function test_twenty_percent_sc_pwd_discount_on_non_vat_store(): void
    {
        $result = $this->service->calculate([[
            'unit_price' => '112.00',
            'quantity' => 1,
            'unit' => 'pc',
            'tax_class' => 'vatable',
            'is_20pct_sc_pwd_eligible' => true,
        ]], 'non_vat', 'pwd');

        $this->assertSame('0.00', $result['vat_amount']);
        $this->assertSame('112.00', $result['vat_exempt_sales']);
        $this->assertSame('22.40', $result['discount_amount']);
        $this->assertSame('89.60', $result['net_payable']);
    }

    public function test_dual_status_sc_pwd_customer_gets_only_one_statutory_discount(): void
    {
        $result = $this->service->calculate([[
            'unit_price' => '112.00',
            'quantity' => 1,
            'unit' => 'pc',
            'tax_class' => 'vatable',
            'is_20pct_sc_pwd_eligible' => true,
        ]], 'vat', ['sc', 'pwd']);

        $this->assertSame('sc_pwd', $result['discount_type']);
        $this->assertSame('20.00', $result['discount_amount']);
        $this->assertSame('80.00', $result['net_payable']);
        $this->assertSame('statutory_20pct', $result['lines'][0]['discount_source']);
    }

    public function test_five_percent_bnpc_on_vatable_grocery_item_keeps_vat_intact(): void
    {
        $result = $this->service->calculate([[
            'unit_price' => '112.00',
            'quantity' => 1,
            'unit' => 'pc',
            'tax_class' => 'vatable',
            'is_basic_necessity' => true,
            'is_20pct_sc_pwd_eligible' => false,
        ]], 'vat', 'sc');

        $this->assertSame('100.00', $result['vatable_sales']);
        $this->assertSame('0.00', $result['vat_exempt_sales']);
        $this->assertSame('12.00', $result['vat_amount']);
        $this->assertSame('5.60', $result['discount_amount']);
        $this->assertSame('106.40', $result['net_payable']);
        $this->assertSame('5.60', $result['bnpc_discount_used']);
        $this->assertSame('119.40', $result['remaining_bnpc_cap']);
        $this->assertSame('bnpc_5pct', $result['lines'][0]['discount_source']);
    }

    public function test_five_percent_bnpc_weekly_cap_limits_basket_discount_to_125(): void
    {
        $line = [
            'unit_price' => '1500.00',
            'quantity' => 1,
            'unit' => 'pc',
            'tax_class' => 'vatable',
            'is_basic_necessity' => true,
            'is_20pct_sc_pwd_eligible' => false,
        ];

        $result = $this->service->calculate([$line, $line], 'vat', 'pwd');

        $this->assertSame('3000.00', $result['gross_total']);
        $this->assertSame('125.00', $result['discount_amount']);
        $this->assertSame('125.00', $result['bnpc_discount_used']);
        $this->assertSame('0.00', $result['remaining_bnpc_cap']);
        $this->assertSame('2875.00', $result['net_payable']);
        $this->assertSame('75.00', $result['lines'][0]['discount_amount']);
        $this->assertSame('50.00', $result['lines'][1]['discount_amount']);
    }

    public function test_custom_remaining_bnpc_cap_is_respected(): void
    {
        $result = $this->service->calculate([[
            'unit_price' => '1000.00',
            'quantity' => 1,
            'unit' => 'pc',
            'tax_class' => 'vatable',
            'is_basic_necessity' => true,
        ]], 'vat', 'sc', '25.00');

        $this->assertSame('25.00', $result['discount_amount']);
        $this->assertSame('25.00', $result['bnpc_discount_used']);
        $this->assertSame('0.00', $result['remaining_bnpc_cap']);
    }

    public function test_fractional_kg_quantity_rounds_line_total_and_parts_sum_to_total(): void
    {
        $result = $this->service->calculate([[
            'unit_price' => '68.50',
            'quantity' => 1.375,
            'unit' => 'kg',
            'tax_class' => 'vatable',
        ]], 'vat', 'none');

        $line = $result['lines'][0];
        $this->assertSame('1.3750', $line['quantity']);
        $this->assertSame('94.19', $line['line_gross']);
        $this->assertSame('84.10', $line['vatable_sales']);
        $this->assertSame('10.09', $line['vat_amount']);
        $this->assertSame('94.19', $line['net_payable']);
        $this->assertSame('94.19', $result['gross_total']);
        $this->assertSame('84.10', $result['vatable_sales']);
        $this->assertSame('10.09', $result['vat_amount']);
        $this->assertSame(
            $this->decimalToCents($result['vatable_sales']) + $this->decimalToCents($result['vat_amount']),
            $this->decimalToCents($result['gross_total'])
        );
    }

    public function test_case_pack_and_pc_line_rounding_sums_exactly_to_receipt_totals(): void
    {
        $result = $this->service->calculate([
            [
                'unit_price' => '100.00',
                'quantity' => 1,
                'unit' => 'case',
                'tax_class' => 'vatable',
            ],
            [
                'unit_price' => '50.00',
                'quantity' => 2,
                'unit' => 'pack',
                'tax_class' => 'vatable',
            ],
            [
                'unit_price' => '33.33',
                'quantity' => 3,
                'unit' => 'pc',
                'tax_class' => 'vatable',
            ],
        ], 'vat', 'none');

        $sumGross = 0;
        $sumVatable = 0;
        $sumVat = 0;
        $sumNet = 0;

        foreach ($result['lines'] as $line) {
            $sumGross += $this->decimalToCents($line['line_gross']);
            $sumVatable += $this->decimalToCents($line['vatable_sales']);
            $sumVat += $this->decimalToCents($line['vat_amount']);
            $sumNet += $this->decimalToCents($line['net_payable']);

            $this->assertSame(
                $this->decimalToCents($line['line_gross']),
                $this->decimalToCents($line['vatable_sales']) + $this->decimalToCents($line['vat_amount'])
            );
        }

        $this->assertSame($sumGross, $this->decimalToCents($result['gross_total']));
        $this->assertSame($sumVatable, $this->decimalToCents($result['vatable_sales']));
        $this->assertSame($sumVat, $this->decimalToCents($result['vat_amount']));
        $this->assertSame($sumNet, $this->decimalToCents($result['net_payable']));
        $this->assertSame('299.99', $result['gross_total']);
        $this->assertSame('267.86', $result['vatable_sales']);
        $this->assertSame('32.13', $result['vat_amount']);
        $this->assertSame('299.99', $result['net_payable']);
    }

    public function test_promo_discount_wins_only_when_it_gives_lower_net_than_statutory_twenty_percent(): void
    {
        $line = [
            'unit_price' => '112.00',
            'quantity' => 1,
            'unit' => 'pc',
            'tax_class' => 'vatable',
            'is_20pct_sc_pwd_eligible' => true,
        ];

        $statutoryWins = $this->service->calculate([
            $line + ['promo_discount' => '10.00'],
        ], 'vat', 'sc');

        $this->assertSame('statutory_20pct', $statutoryWins['lines'][0]['discount_source']);
        $this->assertSame('20.00', $statutoryWins['discount_amount']);
        $this->assertSame('80.00', $statutoryWins['net_payable']);
        $this->assertSame('0.00', $statutoryWins['vat_amount']);

        $promoWins = $this->service->calculate([
            $line + ['promo_discount' => '35.00'],
        ], 'vat', 'sc');

        $this->assertSame('promo', $promoWins['lines'][0]['discount_source']);
        $this->assertSame('35.00', $promoWins['discount_amount']);
        $this->assertSame('77.00', $promoWins['net_payable']);
        $this->assertSame('100.00', $promoWins['vatable_sales']);
        $this->assertSame('12.00', $promoWins['vat_amount']);
        $this->assertSame('0.00', $promoWins['vat_exempt_sales']);
    }

    public function test_promo_and_bnpc_are_never_stacked_and_higher_discount_is_applied(): void
    {
        $line = [
            'unit_price' => '112.00',
            'quantity' => 1,
            'unit' => 'pc',
            'tax_class' => 'vatable',
            'is_basic_necessity' => true,
            'is_20pct_sc_pwd_eligible' => false,
        ];

        $bnpcWins = $this->service->calculate([
            $line + ['promo_discount' => '4.00'],
        ], 'vat', 'sc');

        $this->assertSame('bnpc_5pct', $bnpcWins['lines'][0]['discount_source']);
        $this->assertSame('5.60', $bnpcWins['discount_amount']);
        $this->assertSame('5.60', $bnpcWins['bnpc_discount_used']);
        $this->assertSame('106.40', $bnpcWins['net_payable']);
        $this->assertSame('119.40', $bnpcWins['remaining_bnpc_cap']);

        $promoWins = $this->service->calculate([
            $line + ['promo_discount' => '8.00'],
        ], 'vat', 'sc');

        $this->assertSame('promo', $promoWins['lines'][0]['discount_source']);
        $this->assertSame('8.00', $promoWins['discount_amount']);
        $this->assertSame('0.00', $promoWins['bnpc_discount_used']);
        $this->assertSame('104.00', $promoWins['net_payable']);
        $this->assertSame('125.00', $promoWins['remaining_bnpc_cap']);
    }

    public function test_promo_discount_applies_without_statutory_discount_type_and_is_capped_at_line_gross(): void
    {
        $result = $this->service->calculate([[
            'unit_price' => '112.00',
            'quantity' => 1,
            'unit' => 'pc',
            'tax_class' => 'vatable',
            'promo_discount' => '200.00',
        ]], 'vat', 'none');

        $this->assertSame('promo', $result['lines'][0]['discount_source']);
        $this->assertSame('112.00', $result['discount_amount']);
        $this->assertSame('0.00', $result['net_payable']);
        $this->assertSame('12.00', $result['vat_amount']);
    }

    public function test_calculate_line_returns_drop_in_breakdown(): void
    {
        $line = $this->service->calculateLine([
            'unit_price' => '112.00',
            'quantity' => 1,
            'unit' => 'pc',
            'tax_class' => 'vatable',
            'is_20pct_sc_pwd_eligible' => true,
        ], 'vat', 'pwd');

        $this->assertSame('100.00', $line['vat_exempt_sales']);
        $this->assertSame('0.00', $line['vat_amount']);
        $this->assertSame('20.00', $line['discount_amount']);
        $this->assertSame('80.00', $line['net_payable']);
    }

    public function test_invalid_unit_tax_class_and_fractional_discrete_quantity_are_rejected(): void
    {
        try {
            $this->service->calculate([[
                'unit_price' => '10.00',
                'quantity' => 1,
                'unit' => 'box',
                'tax_class' => 'vatable',
            ]]);
            $this->fail('Unsupported unit should fail.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        try {
            $this->service->calculate([[
                'unit_price' => '10.00',
                'quantity' => 1,
                'unit' => 'pc',
                'tax_class' => 'luxury',
            ]]);
            $this->fail('Unsupported tax class should fail.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        try {
            $this->service->calculate([[
                'unit_price' => '10.00',
                'quantity' => 1.5,
                'unit' => 'pc',
                'tax_class' => 'vatable',
            ]]);
            $this->fail('Fractional discrete quantity should fail.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
    }

    private function decimalToCents(string $value): int
    {
        return (int) bcadd(bcmul($value, '100', 10), '0.5', 0);
    }
}
