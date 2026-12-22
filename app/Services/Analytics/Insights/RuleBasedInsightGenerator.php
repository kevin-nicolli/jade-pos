<?php

namespace App\Services\Analytics\Insights;

class RuleBasedInsightGenerator
{
    /**
     * Build deterministic executive summary and 3-5 actionable recommendations
     * from the aggregated analytics overview.
     *
     * @param  array<string, mixed>  $overview
     * @return array{summary: string, recommendations: array<int, string>}
     */
    public function generate(string $reportType, array $overview): array
    {
        $kpis = $overview['kpis'] ?? [];
        $range = $overview['range'] ?? [];
        $revenue = (float) ($kpis['revenue']['value'] ?? 0);
        $gross = (float) ($kpis['gross_profit']['value'] ?? 0);
        $expenses = (float) ($kpis['expenses']['value'] ?? 0);
        $net = (float) ($kpis['net_profit']['value'] ?? 0);
        $transactions = (int) ($kpis['transactions']['value'] ?? 0);
        $basket = (float) ($kpis['average_basket']['value'] ?? 0);
        $lowStock = (int) ($kpis['low_stock_count']['value'] ?? 0);
        $revenueDelta = $kpis['revenue']['delta_percent'] ?? null;
        $netDelta = $kpis['net_profit']['delta_percent'] ?? null;
        $margin = $revenue > 0 ? round(($net / $revenue) * 100, 1) : 0.0;
        $periodLabel = $range['label'] ?? 'the selected period';
        $reportLabel = str_replace('_', ' ', $reportType);

        if ($transactions === 0 && $revenue === 0.0) {
            $summary = "No completed sales were recorded for {$periodLabel}. "
                . "Expenses totaled " . $this->peso($expenses) . ", giving a net result of " . $this->peso($net) . '. '
                . 'Use this quieter period to review stock levels, clear slow items and prepare promotions.';
        } else {
            $deltaText = $revenueDelta === null
                ? ''
                : ($revenueDelta >= 0 ? ' (up ' : ' (down ') . number_format(abs((float) $revenueDelta), 1) . '% vs previous period)';
            $summary = "For {$periodLabel}, the {$reportLabel} view shows net revenue of " . $this->peso($revenue) . $deltaText
                . ' from ' . number_format($transactions) . ' completed transactions (average basket ' . $this->peso($basket) . '). '
                . 'Gross profit reached ' . $this->peso($gross) . ' and expenses were ' . $this->peso($expenses)
                . ', leaving net profit of ' . $this->peso($net) . " ({$margin}% net margin).";
        }

        $recommendations = [];
        $slow = $overview['products']['slow'] ?? [];
        $payments = $overview['payments'] ?? [];
        $peak = $overview['peak'] ?? [];
        $exceptions = $overview['exceptions'] ?? [];
        $cash = $overview['cash_summary'] ?? [];

        if ($lowStock > 0) {
            $lowStockNames = collect($overview['low_stock_items'] ?? [])->pluck('name')->filter()->take(3)->implode(', ');
            $suffix = $lowStockNames !== '' ? " Check {$lowStockNames} first." : ' Reorder before the next selling day.';
            $recommendations[] = "Restock {$lowStock} low-stock item" . ($lowStock === 1 ? '' : 's') . '.' . $suffix;
        }

        if ($revenue > 0 && ($net < 0 || $margin < 10)) {
            $recommendations[] = 'Margin warning: net margin is ' . number_format($margin, 1) . '%. Review prices, supplier costs and expenses.';
        } elseif ($gross > 0 && ($gross / max($revenue, 0.01)) < 0.2) {
            $recommendations[] = 'Gross margin is under 20%. Check product costs and bundle pricing on low-margin items.';
        }

        if ($expenses > 0 && $revenue > 0 && $expenses > ($revenue * 0.4)) {
            $recommendations[] = 'Expenses are ' . number_format(($expenses / $revenue) * 100, 1) . '% of revenue. Review the largest recurring costs.';
        }

        if (($peak['peak_hour_revenue'] ?? 0) > 0 && !empty($peak['peak_hour'])) {
            $recommendations[] = 'Staff and prepare stock for the peak hour around ' . $peak['peak_hour']
                . (!empty($peak['peak_day']) ? ' (busiest day: ' . $peak['peak_day'] . ')' : '') . '.';
        }

        if (count($slow) > 0) {
            $slowName = (string) ($slow[0]['name'] ?? 'slow-moving items');
            $slowCount = count($slow);
            $recommendations[] = "Run a promo or bundle for {$slowCount} slow/dead-stock item" . ($slowCount === 1 ? '' : 's')
                . ", starting with {$slowName}.";
        }

        $openCredit = (float) ($payments['open_credit_balance'] ?? 0);
        if ($openCredit > 0) {
            $recommendations[] = 'Follow up on ' . $this->peso($openCredit) . ' in open credit/utang before month-end.';
        } elseif (($payments['open_credit_sales'] ?? 0) === 0) {
            $recommendations[] = 'Open credit is clear. Keep recording utang payments to protect cash flow.';
        }

        $returnCount = (int) ($exceptions['sale_returns']['count'] ?? 0);
        $voidCount = (int) ($exceptions['voids']['count'] ?? 0);
        if ($returnCount > 0 || $voidCount > 0) {
            $recommendations[] = "Review {$voidCount} voided sale(s) and {$returnCount} completed return(s) to find recurring causes.";
        }

        $discountTotal = (float) ($exceptions['discounts']['total_amount'] ?? 0);
        if ($discountTotal > 0 && $revenue > 0 && $discountTotal > ($revenue * 0.15)) {
            $recommendations[] = 'Discounts equal ' . number_format(($discountTotal / $revenue) * 100, 1) . '% of revenue. Tighten promo approvals.';
        }

        $netCash = (float) ($cash['net_cash'] ?? 0);
        if ($netCash < 0) {
            $recommendations[] = 'Cash outflow exceeded inflow by ' . $this->peso(abs($netCash)) . '. Delay non-essential purchases.';
        } elseif ($cash !== [] && ($cash['cash_in'] ?? 0) > 0 && $netCash > 0) {
            $recommendations[] = 'Net cash is positive at ' . $this->peso($netCash) . '. Set aside part of it for restocking.';
        }

        $recommendations[] = 'Keep recording payments and stock adjustments daily so insights stay accurate.';

        $recommendations = array_values(array_unique($recommendations));
        $recommendations = array_slice($recommendations, 0, 5);

        // Guarantee at least three useful recommendations even for very small stores.
        $fallbacks = [
            'Review top-selling products and keep their shelf stock above alert level.',
            'Check the highest-discount sales to protect gross margin.',
            'Encourage cash and e-wallet payments to keep the open credit balance low.',
        ];
        foreach ($fallbacks as $fallback) {
            if (count($recommendations) >= 3) {
                break;
            }
            if (!in_array($fallback, $recommendations, true)) {
                $recommendations[] = $fallback;
            }
        }

        return [
            'summary' => $summary,
            'recommendations' => array_slice($recommendations, 0, 5),
        ];
    }

    private function peso(float $amount): string
    {
        $sign = $amount < 0 ? '-' : '';
        return $sign . '₱' . number_format(abs($amount), 2);
    }
}
