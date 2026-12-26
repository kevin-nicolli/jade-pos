@extends('layouts.app')

@section('title', 'Customer Utang')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('customers.index') }}">Customers</a></li>
        <li class="breadcrumb-item active">Utang</li>
    </ol>
@endsection

@section('content')
    @php
        $inboxLink = fn ($customerId) => route('utang.show', $inboxId ? ['customer' => $customerId, 'inbox_id' => $inboxId] : $customerId);
        $tabs = ['open' => 'With utang', 'settled' => 'Settled', 'all' => 'All customers'];
    @endphp
    <div class="space-y-5">
        @if(!empty($inboxId))
            <x-inbox-draft-banner :inbox-id="$inboxId" note="Choose a customer to continue to the pre-filled utang payment form." />
        @endif
        <div class="flex flex-wrap items-start justify-between gap-3 rounded-2xl border border-stone-200 bg-white p-4 shadow-sm sm:p-5">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-lg font-bold text-stone-900">Customer Utang</h2>
                    <x-ui.badge variant="amber">All-time balances</x-ui.badge>
                </div>
                <p class="mt-0.5 text-xs text-stone-500">Open utang, running balances and payment history across all dates. Not limited to a report date range.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('customers.index') }}" class="btn btn-secondary"><i class="bi bi-arrow-left"></i> Customers</a>
            </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-3">
            <x-ui.stat label="Open utang" :value="format_currency($summary['open_utang_cents'] / 100)" icon="coins" :tone="$summary['open_utang_cents'] > 0 ? 'red' : 'emerald'" hint="All unpaid customer balances" data-testid="utang-total-open" />
            <x-ui.stat label="Customers with utang" :value="(string) $summary['customers_with_utang']" icon="users" :tone="$summary['customers_with_utang'] > 0 ? 'amber' : 'emerald'" :hint="'Out of ' . $summary['customers_total'] . ' customers'" data-testid="utang-customers-with-balance" />
            <x-ui.stat label="Open utang sales" :value="(string) $summary['open_sales_count']" icon="cart" tone="sky" hint="Completed sales with a balance due" data-testid="utang-open-sales" />
        </div>

        <x-ui.card title="Customer Balances" subtitle="Choose a customer to see the running balance and payment history.">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="inline-flex rounded-xl border border-stone-200 bg-stone-50 p-1" role="group" aria-label="Filter customers by utang status">
                    @foreach($tabs as $key => $label)
                        <a href="{{ route('utang.index', array_filter(['status' => $key, 'q' => $search])) }}"
                           class="rounded-lg px-3 py-1.5 text-xs font-semibold transition {{ $status === $key ? 'bg-emerald-600 text-white shadow-sm' : 'text-stone-600 hover:bg-white' }}"
                           @if($status === $key) aria-current="true" @endif>
                            {{ $label }}
                        </a>
                    @endforeach
                </div>
                <form method="GET" action="{{ route('utang.index') }}" class="flex min-w-0 flex-1 flex-wrap items-center justify-end gap-2">
                    <input type="hidden" name="status" value="{{ $status }}">
                    <label class="sr-only" for="utang-search">Search customers</label>
                    <input id="utang-search" type="search" name="q" value="{{ $search }}" placeholder="Search name, phone or email" class="min-h-[48px] w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm sm:w-64">
                    <button type="submit" class="btn btn-secondary"><i class="bi bi-search"></i> Search</button>
                    @if($search !== '')
                        <a href="{{ route('utang.index', ['status' => $status]) }}" class="btn btn-secondary">Clear</a>
                    @endif
                </form>
            </div>

            <div class="mt-4">
                @if($customers->isNotEmpty())
                    <div class="admin-table-wrap hidden md:block">
                        <table>
                            <thead>
                            <tr>
                                <th>Customer</th>
                                <th>Channel</th>
                                <th class="text-right">Open sales</th>
                                <th class="text-right">Total utang</th>
                                <th class="text-right">Total paid</th>
                                <th class="text-right">Open balance</th>
                                <th>Last sale</th>
                                <th class="text-center">Action</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach($customers as $row)
                                <tr>
                                    <td>
                                        <div class="font-semibold text-stone-900">{{ $row['customer_name'] }}</div>
                                        @if($row['business_name'])<div class="text-xs text-stone-500">{{ $row['business_name'] }}</div>@endif
                                        <div class="text-xs text-stone-500">{{ $row['customer_phone'] }}@if($row['customer_email']) · {{ $row['customer_email'] }}@endif</div>
                                    </td>
                                    <td><x-ui.badge :variant="$row['channel']->tone()">{{ $row['channel']->label() }}</x-ui.badge></td>
                                    <td class="text-right tabular-nums">{{ $row['open_sales'] }}</td>
                                    <td class="text-right tabular-nums">{{ format_currency($row['charged_cents'] / 100) }}</td>
                                    <td class="text-right tabular-nums">{{ format_currency($row['paid_cents'] / 100) }}</td>
                                    <td class="text-right font-semibold tabular-nums {{ $row['due_cents'] > 0 ? 'text-red-600' : 'text-emerald-700' }}">{{ format_currency($row['due_cents'] / 100) }}</td>
                                    <td class="whitespace-nowrap tabular-nums">{{ $row['last_sale_date'] ? \Carbon\Carbon::parse($row['last_sale_date'])->format('d M, Y') : '—' }}</td>
                                    <td class="text-center">
                                        @can('show_customers')
                                            <a href="{{ $inboxLink($row['id']) }}" class="btn btn-sm btn-secondary" title="View utang" aria-label="View utang for {{ $row['customer_name'] }}"><i class="bi bi-cash-coin"></i> <span class="action-label">View utang</span></a>
                                        @else
                                            <span class="text-xs text-stone-400">—</span>
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="space-y-3 md:hidden">
                        @foreach($customers as $row)
                            <div class="rounded-xl border border-stone-200 bg-stone-50 p-3">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="truncate text-sm font-bold text-stone-900">{{ $row['customer_name'] }}</div>
                                        <div class="text-[11px] text-stone-500">{{ $row['customer_phone'] }}</div>
                                    </div>
                                    <div class="text-right">
                                        <div class="text-[10px] font-semibold uppercase tracking-wide text-stone-500">Open balance</div>
                                        <div class="text-sm font-bold tabular-nums {{ $row['due_cents'] > 0 ? 'text-red-600' : 'text-emerald-700' }}">{{ format_currency($row['due_cents'] / 100) }}</div>
                                    </div>
                                </div>
                                <dl class="mt-2 grid grid-cols-2 gap-2 text-xs">
                                    <div><dt class="text-[10px] uppercase text-stone-400">Channel</dt><dd class="mt-0.5"><x-ui.badge :variant="$row['channel']->tone()">{{ $row['channel']->label() }}</x-ui.badge></dd></div>
                                    <div><dt class="text-[10px] uppercase text-stone-400">Open sales</dt><dd class="font-medium tabular-nums">{{ $row['open_sales'] }}</dd></div>
                                    <div><dt class="text-[10px] uppercase text-stone-400">Total utang</dt><dd class="font-medium tabular-nums">{{ format_currency($row['charged_cents'] / 100) }}</dd></div>
                                    <div><dt class="text-[10px] uppercase text-stone-400">Last sale</dt><dd class="font-medium tabular-nums">{{ $row['last_sale_date'] ? \Carbon\Carbon::parse($row['last_sale_date'])->format('d M, Y') : '—' }}</dd></div>
                                </dl>
                                @can('show_customers')
                                    <a href="{{ $inboxLink($row['id']) }}" class="btn btn-secondary mt-3 min-h-[48px] w-full">View utang <i class="bi bi-arrow-right"></i></a>
                                @endcan
                            </div>
                        @endforeach
                    </div>
                    @if($customers->hasPages())
                        <div class="mt-4">{{ $customers->links() }}</div>
                    @endif
                @else
                    <x-ui.empty-state title="No customers found" description="Try a different search or filter. Customers with utang appear under With utang." icon="users" />
                @endif
            </div>
        </x-ui.card>
    </div>
@endsection
