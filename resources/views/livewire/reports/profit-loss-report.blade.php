<div class="space-y-5">
    <x-ui.card title="Profit / Loss Filters" subtitle="Select a date range to calculate sales, returns, purchases, expenses and payments." class="d-print-none">
        <form wire:submit="generateReport" class="space-y-4">
            <x-ui.date-presets />
            <div class="grid gap-4 sm:grid-cols-3">
                <div class="space-y-1.5">
                    <label class="block text-sm font-semibold text-stone-700">Start Date <span class="text-red-500">*</span></label>
                    <input wire:model="start_date" type="date" name="start_date" class="w-full min-h-[48px] rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                    @error('start_date')<p class="text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                </div>
                <div class="space-y-1.5">
                    <label class="block text-sm font-semibold text-stone-700">End Date <span class="text-red-500">*</span></label>
                    <input wire:model="end_date" type="date" name="end_date" class="w-full min-h-[48px] rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                    @error('end_date')<p class="text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                </div>
                <div class="space-y-1.5">
                    <label class="block text-sm font-semibold text-stone-700">Channel</label>
                    <select wire:model="channel" name="channel" class="w-full min-h-[48px] rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                        <option value="all">All Channels</option>
                        <option value="b2c">B2C Retail</option>
                        <option value="b2b">B2B Wholesale</option>
                    </select>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="generateReport">
                    <span wire:target="generateReport" wire:loading class="inline-block h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" role="status" aria-hidden="true"></span>
                    <i wire:target="generateReport" wire:loading.remove class="bi bi-funnel"></i>
                    <span wire:target="generateReport" wire:loading.remove>Apply Filters</span>
                    <span wire:target="generateReport" wire:loading>Loading...</span>
                </button>
                <button type="button" onclick="window.print()" class="btn btn-secondary d-print-none"><i class="bi bi-printer"></i> Print</button>
                <button type="button" class="btn btn-secondary d-print-none" data-export-csv="profit-loss-report-table" data-export-filename="profit-loss-report.csv"><i class="bi bi-download"></i> Export CSV</button>
            </div>
        </form>
    </x-ui.card>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.stat label="Net Sales" :value="format_currency($revenue_amount)" icon="cart" tone="emerald" :hint="($transactions_count ?? $total_sales) . ' completed sales · net of ' . format_currency($sale_returns_amount) . ' returns'" />
        <x-ui.stat label="Gross Profit" :value="format_currency($gross_profit_amount)" icon="chart" tone="violet" hint="Net sales minus cost of goods sold" />
        <x-ui.stat label="Net Profit" :value="format_currency($net_profit_amount)" icon="chart" tone="violet" hint="Gross profit minus operating expenses" />
        <x-ui.stat label="Expenses" :value="format_currency($expenses_amount)" icon="wallet" tone="red" hint="Total expenses" />
        <x-ui.stat label="Transactions" :value="number_format((int) $transactions_count)" icon="cart" tone="sky" :hint="'Average basket ' . format_currency($average_basket)" />
        <x-ui.stat label="Sales" :value="format_currency($sales_amount)" icon="cart" tone="emerald" :hint="$total_sales . ' Sales'" />
        <x-ui.stat label="Sale Returns" :value="format_currency($sale_returns_amount)" icon="return" tone="amber" :hint="$total_sale_returns . ' Sale Returns'" />
        <x-ui.stat label="Purchases" :value="format_currency($purchases_amount)" icon="truck" tone="sky" :hint="$total_purchases . ' Purchases'" />
        <x-ui.stat label="Purchase Returns" :value="format_currency($purchase_returns_amount)" icon="return" tone="amber" :hint="$total_purchase_returns . ' Purchase Returns'" />
        <x-ui.stat label="Payments Received" :value="format_currency($payments_received_amount)" icon="coins" tone="emerald" hint="Cash received in period" />
        <x-ui.stat label="Payments Sent" :value="format_currency($payments_sent_amount)" icon="coins" tone="red" hint="Cash paid out in period, including expenses" />
        <x-ui.stat label="Payments Net" :value="format_currency($payments_net_amount)" icon="wallet" tone="stone" hint="Received minus sent" />
    </div>

    <x-ui.card title="Profit / Loss Summary" subtitle="Use this summary for printing and CSV export." class="print-table">
        <div class="admin-table-wrap">
            <table id="profit-loss-report-table">
                <thead>
                <tr>
                    <th>Metric</th>
                    <th class="text-right">Amount</th>
                </tr>
                </thead>
                <tbody>
                <tr><td>Completed Sales</td><td class="text-right tabular-nums">{{ format_currency($sales_amount) }}</td></tr>
                <tr><td>Sale Returns</td><td class="text-right tabular-nums">{{ format_currency($sale_returns_amount) }}</td></tr>
                <tr><td class="font-semibold">Net Sales</td><td class="text-right font-semibold tabular-nums">{{ format_currency($revenue_amount) }}</td></tr>
                <tr><td>Cost of Goods Sold</td><td class="text-right tabular-nums">{{ format_currency($cogs_amount) }}</td></tr>
                <tr><td class="font-semibold">Gross Profit</td><td class="text-right font-semibold tabular-nums">{{ format_currency($gross_profit_amount) }}</td></tr>
                <tr><td>Operating Expenses</td><td class="text-right tabular-nums">{{ format_currency($expenses_amount) }}</td></tr>
                <tr><td class="font-semibold">Net Profit</td><td class="text-right font-semibold tabular-nums">{{ format_currency($net_profit_amount) }}</td></tr>
                <tr><td>Net Purchases</td><td class="text-right tabular-nums">{{ format_currency($purchases_amount) }}</td></tr>
                <tr><td>Purchase Returns</td><td class="text-right tabular-nums">{{ format_currency($purchase_returns_amount) }}</td></tr>
                <tr><td>Payments Received (Cash In)</td><td class="text-right tabular-nums">{{ format_currency($payments_received_amount) }}</td></tr>
                <tr><td>Payments Sent (Cash Out)</td><td class="text-right tabular-nums">{{ format_currency($payments_sent_amount) }}</td></tr>
                <tr><td class="font-semibold">Net Cash</td><td class="text-right font-semibold tabular-nums">{{ format_currency($payments_net_amount) }}</td></tr>
                </tbody>
            </table>
        </div>
    </x-ui.card>
</div>
