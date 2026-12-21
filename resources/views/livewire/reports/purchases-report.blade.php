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
            <div class="grid gap-4 sm:grid-cols-3">
                <div class="space-y-1.5">
                    <label class="block text-sm font-semibold text-stone-700">Supplier</label>
                    <select wire:model="supplier_id" name="supplier_id" class="w-full min-h-[48px] rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                        <option value="0">All Suppliers</option>
                        @foreach($suppliers as $supplier)
                            <option value="{{ $supplier->id }}">{{ $supplier->supplier_name }}</option>
                        @endforeach
</select>
                    
                </div>
                <div class="space-y-1.5">
                    <label class="block text-sm font-semibold text-stone-700">Status</label>
                    <select wire:model="purchase_status" name="purchase_status" class="w-full min-h-[48px] rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                        <option value="">All Statuses</option>
                        <option value="Pending">Pending</option>
                        <option value="Ordered">Ordered</option>
                        <option value="Completed">Completed</option>
</select>
                    
                </div>
                <div class="space-y-1.5">
                    <label class="block text-sm font-semibold text-stone-700">Payment Status</label>
                    <select wire:model="payment_status" name="payment_status" class="w-full min-h-[48px] rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                        <option value="">All Payment Statuses</option>
                        <option value="Paid">Paid</option>
                        <option value="Unpaid">Unpaid</option>
                        <option value="Partial">Partial</option>
</select>
                    
                </div>
            </div>
            @if(($channel ?? 'all') !== 'all')
                <p class="rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800">Purchases are store-wide. Choose All Channels to view purchase records.</p>
            @endif
            <div class="flex flex-wrap items-center gap-2">
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="generateReport">
                    <span wire:target="generateReport" wire:loading class="inline-block h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" role="status" aria-hidden="true"></span>
                    <i wire:target="generateReport" wire:loading.remove class="bi bi-funnel"></i>
                    <span wire:target="generateReport" wire:loading.remove>Apply Filters</span>
                    <span wire:target="generateReport" wire:loading>Loading...</span>
                </button>
                <button type="button" onclick="window.print()" class="btn btn-secondary d-print-none"><i class="bi bi-printer"></i> Print</button>
                <button type="button" class="btn btn-secondary d-print-none" data-export-csv="purchases-report-table" data-export-filename="purchases-report.csv"><i class="bi bi-download"></i> Export CSV</button>
            </div>
        </form>
    </x-ui.card>

    <x-ui.card title="Purchase Results" subtitle="Results update after applying filters." class="relative">
        <div wire:loading.flex wire:target="generateReport" class="absolute inset-0 z-10 items-center justify-center rounded-2xl bg-white/70">
            <span class="inline-block h-7 w-7 animate-spin rounded-full border-2 border-emerald-200 border-t-emerald-600" role="status" aria-label="Loading"></span>
        </div>
        <div class="admin-table-wrap hidden md:block print-table">
            <table id="purchases-report-table">
                <thead><tr><th>Date</th><th>Reference</th><th>Supplier</th><th>Status</th><th class="text-right">Total</th><th class="text-right">Paid</th><th class="text-right">Due</th><th>Payment Status</th></tr></thead>
                <tbody>
                @forelse($purchases as $row)
                    @php $purchase = $row; @endphp
@php
    $st = strtolower($purchase->status ?? '');
    $stTone = in_array($st, ['completed']) ? 'emerald' : ($st === 'shipped' ? 'sky' : (in_array($st, ['ordered']) ? 'violet' : 'amber'));
    $paySt = strtolower($purchase->payment_status ?? '');
    $payTone = in_array($paySt, ['paid', 'completed']) ? 'emerald' : ($paySt === 'partial' ? 'amber' : 'red');
@endphp
                    <tr>
                        <td class="whitespace-nowrap tabular-nums">{{ \Carbon\Carbon::parse($purchase->date)->format('d M, Y') }}</td>
                        <td><a href="{{ route('purchases.show', $purchase->id) }}" class="font-semibold text-emerald-700 hover:underline">{{ $purchase->reference }}</a></td>
                        <td>{{ $purchase->supplier_name }}</td>
                        <td><x-ui.badge variant="{{ $stTone }}">{{ $purchase->status }}</x-ui.badge></td>
                        <td class="text-right tabular-nums">{{ format_currency($purchase->total_amount) }}</td>
                        <td class="text-right tabular-nums">{{ format_currency($purchase->paid_amount) }}</td>
                        <td class="text-right tabular-nums">{{ format_currency($purchase->due_amount) }}</td>
                        <td><x-ui.badge variant="{{ $payTone }}">{{ $purchase->payment_status }}</x-ui.badge></td>
                    </tr>
                @empty
                    <tr><td colspan="8">
                        <x-ui.empty-state title="No purchases found" description="Try a different date range or clear the filters." icon="chart" />
                    </td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="space-y-3 md:hidden print-cards">
            @forelse($purchases as $row)
                    @php $purchase = $row; @endphp
@php
    $st = strtolower($purchase->status ?? '');
    $stTone = in_array($st, ['completed']) ? 'emerald' : ($st === 'shipped' ? 'sky' : (in_array($st, ['ordered']) ? 'violet' : 'amber'));
    $paySt = strtolower($purchase->payment_status ?? '');
    $payTone = in_array($paySt, ['paid', 'completed']) ? 'emerald' : ($paySt === 'partial' ? 'amber' : 'red');
@endphp
                    <div class="rounded-xl border border-stone-200 bg-stone-50 p-3">
                        <div class="flex items-start justify-between gap-2">
                            <div><a href="{{ route('purchases.show', $purchase->id) }}" class="text-sm font-bold text-emerald-700">{{ $purchase->reference }}</a><div class="text-[11px] text-stone-500">{{ $purchase->supplier_name }} · {{ \Carbon\Carbon::parse($purchase->date)->format('d M, Y') }}</div></div>
                            <div class="text-sm font-bold tabular-nums">{{ format_currency($purchase->total_amount) }}</div>
                        </div>
                        <div class="mt-2 flex flex-wrap items-center gap-2"><x-ui.badge variant="{{ $stTone }}">{{ $purchase->status }}</x-ui.badge><x-ui.badge variant="{{ $payTone }}">{{ $purchase->payment_status }}</x-ui.badge></div>
                        <dl class="mt-2 grid grid-cols-2 gap-2 text-xs">
                            <div><dt class="text-[10px] uppercase text-stone-400">Paid</dt><dd class="font-medium tabular-nums">{{ format_currency($purchase->paid_amount) }}</dd></div>
                            <div><dt class="text-[10px] uppercase text-stone-400">Due</dt><dd class="font-medium tabular-nums">{{ format_currency($purchase->due_amount) }}</dd></div>
                        </dl>
                    </div>
            @empty
                <x-ui.empty-state title="No purchases found" description="Try a different date range or clear the filters." icon="chart" />
            @endforelse
        </div>
        @if($purchases->hasPages())
            <div class="mt-4">{{ $purchases->links() }}</div>
        @endif
    </x-ui.card>
</div>
