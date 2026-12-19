<div class="space-y-5">
    <x-ui.card title="Profit / Loss Filters" subtitle="Select a date range to calculate sales, returns, purchases, expenses and payments." class="d-print-none">
        <form wire:submit="generateReport" class="space-y-4">
<div class="grid gap-4 sm:grid-cols-2">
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
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="generateReport">
                    <span wire:target="generateReport" wire:loading class="inline-block h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" role="status" aria-hidden="true"></span>
                    <i wire:target="generateReport" wire:loading.remove class="bi bi-funnel"></i>
                    <span wire:target="generateReport" wire:loading.remove>Apply Filters</span>
                    <span wire:target="generateReport" wire:loading>Loading...</span>
                </button>
                <button type="button" onclick="window.print()" class="btn btn-secondary d-print-none"><i class="bi bi-printer"></i> Print</button>
            </div>
        </form>
    </x-ui.card>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <x-ui.stat label="Sales" :value="format_currency($sales_amount)" icon="cart" tone="emerald" :hint="$total_sales . ' Sales'" />
        <x-ui.stat label="Sale Returns" :value="format_currency($sale_returns_amount)" icon="return" tone="amber" :hint="$total_sale_returns . ' Sale Returns'" />
        <x-ui.stat label="Profit" :value="format_currency($profit_amount)" icon="chart" tone="violet" hint="Net profit for the period" />
        <x-ui.stat label="Purchases" :value="format_currency($purchases_amount)" icon="truck" tone="sky" :hint="$total_purchases . ' Purchases'" />
        <x-ui.stat label="Purchase Returns" :value="format_currency($purchase_returns_amount)" icon="return" tone="amber" :hint="$total_purchase_returns . ' Purchase Returns'" />
        <x-ui.stat label="Expenses" :value="format_currency($expenses_amount)" icon="wallet" tone="red" hint="Total expenses" />
        <x-ui.stat label="Payments Received" :value="format_currency($payments_received_amount)" icon="coins" tone="emerald" hint="Cash received in period" />
        <x-ui.stat label="Payments Sent" :value="format_currency($payments_sent_amount)" icon="coins" tone="red" hint="Cash paid out in period" />
        <x-ui.stat label="Payments Net" :value="format_currency($payments_net_amount)" icon="wallet" tone="stone" hint="Received minus sent" />
    </div>
</div>