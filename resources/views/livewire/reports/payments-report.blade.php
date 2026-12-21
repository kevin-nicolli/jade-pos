<div class="space-y-5">
<x-ui.card title="Report Filters" subtitle="Choose a date range and optional filters." class="d-print-none">
        <form wire:submit="generateReport" class="space-y-4">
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
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="space-y-1.5">
                    <label class="block text-sm font-semibold text-stone-700">Payments</label>
                    <select wire:model.live="payments" name="payments" class="w-full min-h-[48px] rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                        <option value="">Select Payments</option>
                        <option value="sale">Sales</option>
                        <option value="sale_return">Sale Returns</option>
                        <option value="purchase">Purchase</option>
                        <option value="purchase_return">Purchase Returns</option>
</select>
                    @error('payments')<p class="text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                </div>
                <div class="space-y-1.5">
                    <label class="block text-sm font-semibold text-stone-700">Payment Method</label>
                    <select wire:model="payment_method" name="payment_method" class="w-full min-h-[48px] rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                        <option value="">All Payment Methods</option>
                        @foreach($paymentMethods as $method)
                            <option value="{{ $method }}">{{ $method }}</option>
                        @endforeach
                    </select>
                    @error('payment_method')<p class="text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                </div>
            </div>
            @if(($channel ?? 'all') !== 'all' && in_array($payments, ['purchase', 'purchase_return'], true))
                <p class="rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800">Purchase payments are store-wide. Choose All Channels or a sales payment type.</p>
            @endif
            <div class="flex flex-wrap items-center gap-2">
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="generateReport">
                    <span wire:target="generateReport" wire:loading class="inline-block h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" role="status" aria-hidden="true"></span>
                    <i wire:target="generateReport" wire:loading.remove class="bi bi-funnel"></i>
                    <span wire:target="generateReport" wire:loading.remove>Apply Filters</span>
                    <span wire:target="generateReport" wire:loading>Loading...</span>
                </button>
                <button type="button" onclick="window.print()" class="btn btn-secondary d-print-none"><i class="bi bi-printer"></i> Print</button>
                <button type="button" class="btn btn-secondary d-print-none" data-export-csv="payments-report-table" data-export-filename="payments-report.csv"><i class="bi bi-download"></i> Export CSV</button>
            </div>
        </form>
    </x-ui.card>

    @if($information->isNotEmpty())
    <x-ui.card title="Payment Results" subtitle="Results update after applying filters." class="relative">
        <div wire:loading.flex wire:target="generateReport" class="absolute inset-0 z-10 items-center justify-center rounded-2xl bg-white/70">
            <span class="inline-block h-7 w-7 animate-spin rounded-full border-2 border-emerald-200 border-t-emerald-600" role="status" aria-label="Loading"></span>
        </div>
        <div class="admin-table-wrap hidden md:block print-table">
            <table id="payments-report-table">
                <thead><tr><th>Date</th><th>Reference</th><th>{{ ucwords(str_replace('_', ' ', $payments)) }}</th><th class="text-right">Total</th><th>Payment Method</th></tr></thead>
                <tbody>
                @forelse($information as $row)
                    @php $data = $row; @endphp
                    <tr>
                        <td class="whitespace-nowrap tabular-nums">{{ \Carbon\Carbon::parse($data->date)->format('d M, Y') }}</td>
                        <td class="font-medium text-stone-900">{{ $data->reference }}</td>
                        <td>
                            @if($payments == 'sale') {{ $data->sale->reference }}
                            @elseif($payments == 'purchase') {{ $data->purchase->reference }}
                            @elseif($payments == 'sale_return') {{ $data->saleReturn->reference }}
                            @elseif($payments == 'purchase_return') {{ $data->purchaseReturn->reference }}
                            @endif
                        </td>
                        <td class="text-right font-semibold tabular-nums">{{ format_currency($data->amount) }}</td>
                        <td><x-ui.badge variant="stone">{{ $data->payment_method }}</x-ui.badge></td>
                    </tr>
                @empty
                    <tr><td colspan="5">
                        <x-ui.empty-state title="No payments found" description="Try a different date range or payment type." icon="chart" />
                    </td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="space-y-3 md:hidden print-cards">
            @forelse($information as $row)
                    @php $data = $row; @endphp
                    <div class="rounded-xl border border-stone-200 bg-stone-50 p-3">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="text-sm font-bold text-stone-900">{{ $data->reference }}</div>
                                <div class="text-[11px] text-stone-500">
                                    {{ \Carbon\Carbon::parse($data->date)->format('d M, Y') }} ·
                                    @if($payments == 'sale') {{ $data->sale->reference }}
                                    @elseif($payments == 'purchase') {{ $data->purchase->reference }}
                                    @elseif($payments == 'sale_return') {{ $data->saleReturn->reference }}
                                    @elseif($payments == 'purchase_return') {{ $data->purchaseReturn->reference }}
                                    @endif
                                </div>
                            </div>
                            <div class="text-sm font-bold tabular-nums">{{ format_currency($data->amount) }}</div>
                        </div>
                        <div class="mt-2"><x-ui.badge variant="stone">{{ $data->payment_method }}</x-ui.badge></div>
                    </div>
            @empty
                <x-ui.empty-state title="No payments found" description="Try a different date range or payment type." icon="chart" />
            @endforelse
        </div>
        @if($information->hasPages())
            <div class="mt-4">{{ $information->links() }}</div>
        @endif
    </x-ui.card>
    @else
        <x-ui.card title="Payment Results">
            <x-ui.empty-state title="No payment data available" description="Choose a date range and payment type to generate this report." icon="coins" />
        </x-ui.card>
    @endif
</div>
