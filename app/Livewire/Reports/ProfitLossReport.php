<?php

namespace App\Livewire\Reports;

use App\Services\Analytics\AnalyticsService;
use Livewire\Component;
use Throwable;

class ProfitLossReport extends Component
{
    public $start_date;
    public $end_date;
    public $channel = 'all';
    public $total_sales, $sales_amount;
    public $total_purchases, $purchases_amount;
    public $total_sale_returns, $sale_returns_amount;
    public $total_purchase_returns, $purchase_returns_amount;
    public $expenses_amount;
    public $revenue_amount;
    public $cogs_amount;
    public $gross_profit_amount;
    public $net_profit_amount;
    public $profit_amount;
    public $transactions_count;
    public $average_basket;
    public $payments_received_amount;
    public $payments_sent_amount;
    public $payments_net_amount;

    protected $rules = [
        'start_date' => 'required|date|before_or_equal:end_date',
        'end_date' => 'required|date|after_or_equal:start_date',
    ];

    public function mount()
    {
        $this->start_date = today()->subDays(29)->format('Y-m-d');
        $this->end_date = today()->format('Y-m-d');
        $this->channel = 'all';
        $this->total_sales = 0;
        $this->sales_amount = 0;
        $this->total_sale_returns = 0;
        $this->sale_returns_amount = 0;
        $this->total_purchases = 0;
        $this->purchases_amount = 0;
        $this->total_purchase_returns = 0;
        $this->purchase_returns_amount = 0;
        $this->expenses_amount = 0;
        $this->revenue_amount = 0;
        $this->cogs_amount = 0;
        $this->gross_profit_amount = 0;
        $this->net_profit_amount = 0;
        $this->profit_amount = 0;
        $this->transactions_count = 0;
        $this->average_basket = 0;
        $this->payments_received_amount = 0;
        $this->payments_sent_amount = 0;
        $this->payments_net_amount = 0;
    }

    public function render()
    {
        $this->setValues();

        return view('livewire.reports.profit-loss-report');
    }

    public function generateReport()
    {
        $this->validate();

        try {
            app(AnalyticsService::class)->resolveRange('custom', $this->start_date, $this->end_date, $this->channel ?: 'all');
        } catch (Throwable $exception) {
            $this->addError('end_date', $exception->getMessage());
        }
    }

    public function setValues()
    {
        $summary = $this->reportSummary();
        if ($summary === null) {
            return;
        }

        $this->total_sales = (int) $summary['total_sales'];
        $this->sales_amount = (float) $summary['sales_amount'];
        $this->total_purchases = (int) $summary['total_purchases'];
        $this->purchases_amount = (float) $summary['purchases_amount'];
        $this->total_sale_returns = (int) $summary['total_sale_returns'];
        $this->sale_returns_amount = (float) $summary['sale_returns_amount'];
        $this->total_purchase_returns = (int) $summary['total_purchase_returns'];
        $this->purchase_returns_amount = (float) $summary['purchase_returns_amount'];
        $this->expenses_amount = (float) $summary['expenses_amount'];
        $this->revenue_amount = (float) $summary['revenue_amount'];
        $this->cogs_amount = (float) $summary['cogs_amount'];
        $this->gross_profit_amount = (float) $summary['gross_profit_amount'];
        $this->net_profit_amount = (float) $summary['net_profit_amount'];
        $this->profit_amount = (float) $summary['profit_amount'];
        $this->transactions_count = (int) $summary['transactions_count'];
        $this->average_basket = (float) $summary['average_basket'];
        $this->payments_received_amount = (float) $summary['payments_received_amount'];
        $this->payments_sent_amount = (float) $summary['payments_sent_amount'];
        $this->payments_net_amount = (float) $summary['payments_net_amount'];
    }

    public function calculateProfit()
    {
        $summary = $this->reportSummary();

        return $summary === null ? 0.0 : (float) $summary['net_profit_amount'];
    }

    public function calculatePaymentsReceived()
    {
        $summary = $this->reportSummary();

        return $summary === null ? 0.0 : (float) $summary['payments_received_amount'];
    }

    public function calculatePaymentsSent()
    {
        $summary = $this->reportSummary();

        return $summary === null ? 0.0 : (float) $summary['payments_sent_amount'];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function reportSummary(): ?array
    {
        $analytics = app(AnalyticsService::class);

        try {
            $range = $analytics->resolveRange('custom', $this->start_date, $this->end_date, $this->channel ?: 'all');
        } catch (Throwable) {
            return null;
        }

        return $analytics->profitLossSummary($range);
    }
}
