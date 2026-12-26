@extends('layouts.app')

@section('title', 'Customer Utang')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('customers.index') }}">Customers</a></li>
        <li class="breadcrumb-item"><a href="{{ route('utang.index') }}">Utang</a></li>
        <li class="breadcrumb-item active">{{ $customer->customer_name }}</li>
    </ol>
@endsection

@section('content')
    @php $paymentLink = fn ($saleId) => route('sale-payments.create', $inboxId ? ['sale_id' => $saleId, 'inbox_id' => $inboxId] : $saleId); @endphp
    <div class="space-y-5">
        @if(!empty($inboxId))
            <x-inbox-draft-banner :inbox-id="$inboxId" note="Choose an open utang sale and tap Add payment." />
        @endif
        <div class="flex flex-wrap items-start justify-between gap-3 rounded-2xl border border-stone-200 bg-white p-4 shadow-sm sm:p-5">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-lg font-bold text-stone-900">{{ $customer->customer_name }}</h2>
                    <x-ui.badge :variant="$customer->saleChannel()->tone()">{{ $customer->saleChannel()->label() }}</x-ui.badge>
                    <x-ui.badge :variant="$summary['balance_cents'] > 0 ? 'red' : 'emerald'">{{ $summary['balance_cents'] > 0 ? 'With utang' : 'No open utang' }}</x-ui.badge>
                </div>
                <p class="mt-0.5 text-xs text-stone-500">Running balance and payment history across all dates. Not limited to a report date range.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('utang.index') }}" class="btn btn-secondary"><i class="bi bi-arrow-left"></i> Back to Utang</a>
                <a href="{{ route('customers.show', $customer) }}" class="btn btn-secondary"><i class="bi bi-person"></i> Customer details</a>
            </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <x-ui.stat label="Current balance" :value="format_currency($summary['balance_cents'] / 100)" icon="coins" :tone="$summary['balance_cents'] > 0 ? 'red' : 'emerald'" hint="All-time open utang" data-testid="utang-current-balance" />
            <x-ui.stat label="Total utang" :value="format_currency($summary['charged_cents'] / 100)" icon="cart" tone="amber" :hint="$summary['sale_count'] . ' completed ' . ($summary['sale_count'] === 1 ? 'sale' : 'sales')" />
            <x-ui.stat label="Total paid" :value="format_currency($summary['paid_cents'] / 100)" icon="wallet" tone="emerald" hint="Payments recorded against sales" />
            <x-ui.stat label="Open utang sales" :value="(string) $summary['open_sales_count']" icon="clipboard" :tone="$summary['open_sales_count'] > 0 ? 'amber' : 'emerald'" :hint="format_currency($summary['open_sales_due_cents'] / 100) . ' due'" />
        </div>

        <x-ui.card title="Open Utang Sales" subtitle="Completed sales that still have a balance. Add a payment from the sale to collect.">
            @if($openSales->isNotEmpty())
                <div class="admin-table-wrap hidden md:block">
                    <table>
                        <thead>
                        <tr>
                            <th>Date</th>
                            <th>Sale</th>
                            <th class="text-right">Total</th>
                            <th class="text-right">Paid</th>
                            <th class="text-right">Due</th>
                            <th>Status</th>
                            <th class="text-center">Action</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($openSales as $sale)
                            <tr>
                                <td class="whitespace-nowrap tabular-nums">{{ \Carbon\Carbon::parse($sale->date)->format('d M, Y') }}</td>
                                <td class="font-semibold text-stone-900">{{ $sale->reference }}</td>
                                <td class="text-right tabular-nums">{{ format_currency($sale->total_amount / 100) }}</td>
                                <td class="text-right tabular-nums">{{ format_currency($sale->paid_amount / 100) }}</td>
                                <td class="text-right font-semibold tabular-nums text-red-600">{{ format_currency($sale->due_amount / 100) }}</td>
                                <td><x-ui.badge variant="amber">{{ $sale->payment_status ?: 'Partial' }}</x-ui.badge></td>
                                <td class="text-center">
                                    @can('access_sale_payments')
                                        <a href="{{ $paymentLink($sale->id) }}" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg"></i> Add payment</a>
                                    @else
                                        @can('show_sales')
                                            <a href="{{ route('sales.show', $sale->id) }}" class="btn btn-sm btn-secondary">View sale</a>
                                        @endcan
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="space-y-3 md:hidden">
                    @foreach($openSales as $sale)
                        <div class="rounded-xl border border-stone-200 bg-stone-50 p-3">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="text-sm font-bold text-stone-900">{{ $sale->reference }}</div>
                                    <div class="text-[11px] text-stone-500">{{ \Carbon\Carbon::parse($sale->date)->format('d M, Y') }}</div>
                                </div>
                                <div class="text-right">
                                    <div class="text-[10px] uppercase text-stone-400">Due</div>
                                    <div class="text-sm font-bold tabular-nums text-red-600">{{ format_currency($sale->due_amount / 100) }}</div>
                                </div>
                            </div>
                            <dl class="mt-2 grid grid-cols-2 gap-2 text-xs">
                                <div><dt class="text-[10px] uppercase text-stone-400">Total</dt><dd class="font-medium tabular-nums">{{ format_currency($sale->total_amount / 100) }}</dd></div>
                                <div><dt class="text-[10px] uppercase text-stone-400">Paid</dt><dd class="font-medium tabular-nums">{{ format_currency($sale->paid_amount / 100) }}</dd></div>
                            </dl>
                            <div class="mt-3 flex flex-wrap gap-2">
                                @can('show_sales')
                                    <a href="{{ route('sales.show', $sale->id) }}" class="btn btn-secondary min-h-[48px] flex-1">View sale</a>
                                @endcan
                                @can('access_sale_payments')
                                    <a href="{{ $paymentLink($sale->id) }}" class="btn btn-primary min-h-[48px] flex-1">Add payment</a>
                                @endcan
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <x-ui.empty-state title="No open utang sales" description="Every completed sale for this customer is fully paid." icon="coins" />
            @endif
        </x-ui.card>

        <x-ui.card title="Running Balance" subtitle="Completed utang sales and payments in date order, across all dates.">
            @if($ledger->isNotEmpty())
                <div class="admin-table-wrap hidden md:block">
                    <table data-testid="utang-ledger-table">
                        <thead>
                        <tr>
                            <th>Date</th>
                            <th>Type</th>
                            <th>Reference</th>
                            <th>Details</th>
                            <th class="text-right">Charge</th>
                            <th class="text-right">Payment</th>
                            <th class="text-right">Balance</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($ledger as $row)
                            <tr data-testid="utang-ledger-row">
                                <td class="whitespace-nowrap tabular-nums">{{ \Carbon\Carbon::parse($row['date'])->format('d M, Y') }}</td>
                                <td><x-ui.badge :variant="$row['type'] === 'Sale' ? 'amber' : 'emerald'">{{ $row['type'] }}</x-ui.badge></td>
                                <td class="font-medium text-stone-900">
                                    @if($row['type'] === 'Sale')
                                        @can('show_sales')
                                            <a href="{{ route('sales.show', $row['sale_id']) }}" class="text-emerald-700 hover:underline">{{ $row['reference'] }}</a>
                                        @else
                                            {{ $row['reference'] }}
                                        @endcan
                                    @elseif(!$row['is_synthetic'] && $row['payment_id'])
                                        @can('access_sale_payments')
                                            <a href="{{ route('sale-payments.edit', [$row['sale_id'], $row['payment_id']]) }}" class="text-emerald-700 hover:underline">{{ $row['reference'] }}</a>
                                        @else
                                            {{ $row['reference'] }}
                                        @endcan
                                    @else
                                        {{ $row['reference'] }}
                                    @endif
                                </td>
                                <td class="text-xs text-stone-500">{{ $row['details'] }}@if($row['note']) · {{ $row['note'] }}@endif</td>
                                <td class="text-right tabular-nums">{{ $row['charge_cents'] > 0 ? format_currency($row['charge_cents'] / 100) : '—' }}</td>
                                <td class="text-right tabular-nums text-emerald-700">{{ $row['payment_cents'] > 0 ? format_currency($row['payment_cents'] / 100) : '—' }}</td>
                                <td class="text-right font-semibold tabular-nums" data-testid="utang-ledger-balance">{{ format_currency($row['balance_cents'] / 100) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="space-y-3 md:hidden">
                    @foreach($ledger as $row)
                        <div class="rounded-xl border border-stone-200 bg-stone-50 p-3" data-testid="utang-ledger-card">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <x-ui.badge :variant="$row['type'] === 'Sale' ? 'amber' : 'emerald'">{{ $row['type'] }}</x-ui.badge>
                                        <span class="truncate text-sm font-bold text-stone-900">{{ $row['reference'] }}</span>
                                    </div>
                                    <div class="mt-0.5 text-[11px] text-stone-500">{{ \Carbon\Carbon::parse($row['date'])->format('d M, Y') }} · {{ $row['details'] }}@if($row['note']) · {{ $row['note'] }}@endif</div>
                                </div>
                                <div class="shrink-0 text-right">
                                    <div class="text-[10px] uppercase text-stone-400">Balance</div>
                                    <div class="text-sm font-bold tabular-nums">{{ format_currency($row['balance_cents'] / 100) }}</div>
                                </div>
                            </div>
                            <dl class="mt-2 grid grid-cols-2 gap-2 text-xs">
                                <div><dt class="text-[10px] uppercase text-stone-400">Charge</dt><dd class="font-medium tabular-nums">{{ $row['charge_cents'] > 0 ? format_currency($row['charge_cents'] / 100) : '—' }}</dd></div>
                                <div><dt class="text-[10px] uppercase text-stone-400">Payment</dt><dd class="font-medium tabular-nums text-emerald-700">{{ $row['payment_cents'] > 0 ? format_currency($row['payment_cents'] / 100) : '—' }}</dd></div>
                            </dl>
                        </div>
                    @endforeach
                </div>
                @if($ledger->hasPages())
                    <div class="mt-4">{{ $ledger->links() }}</div>
                @endif
            @else
                <x-ui.empty-state title="No utang activity yet" description="Completed utang sales and payments for this customer will appear here." icon="inbox" />
            @endif
        </x-ui.card>

        <x-ui.card title="Payment History" subtitle="Payments recorded against this customer's sales, newest first.">
            @if($paymentHistory->isNotEmpty())
                <div class="admin-table-wrap hidden md:block">
                    <table data-testid="utang-payment-history-table">
                        <thead>
                        <tr>
                            <th>Date</th>
                            <th>Sale</th>
                            <th>Payment reference</th>
                            <th>Method</th>
                            <th class="text-right">Amount</th>
                            <th>Note</th>
                            <th class="text-center">Action</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($paymentHistory as $payment)
                            <tr data-testid="utang-payment-row">
                                <td class="whitespace-nowrap tabular-nums">{{ \Carbon\Carbon::parse($payment['date'])->format('d M, Y') }}</td>
                                <td class="font-medium text-stone-900">{{ $payment['sale_reference'] ?? '—' }}</td>
                                <td>{{ $payment['reference'] }}</td>
                                <td><x-ui.badge variant="stone">{{ $payment['payment_method'] ?: 'Payment' }}</x-ui.badge></td>
                                <td class="text-right font-semibold tabular-nums">{{ format_currency($payment['payment_cents'] / 100) }}</td>
                                <td class="text-xs text-stone-500">{{ $payment['note'] ?: '—' }}</td>
                                <td class="text-center">
                                    @if(!$payment['is_synthetic'] && $payment['payment_id'])
                                        @can('access_sale_payments')
                                            <a href="{{ route('sale-payments.edit', [$payment['sale_id'], $payment['payment_id']]) }}" class="btn btn-sm btn-secondary" title="Edit payment" aria-label="Edit payment"><i class="bi bi-pencil"></i> <span class="action-label">Edit</span></a>
                                        @else
                                            <span class="text-xs text-stone-400">—</span>
                                        @endcan
                                    @else
                                        <span class="text-xs text-stone-400">Recorded with sale</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="space-y-3 md:hidden">
                    @foreach($paymentHistory as $payment)
                        <div class="rounded-xl border border-stone-200 bg-stone-50 p-3" data-testid="utang-payment-card">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="truncate text-sm font-bold text-stone-900">{{ $payment['reference'] }}</div>
                                    <div class="text-[11px] text-stone-500">{{ \Carbon\Carbon::parse($payment['date'])->format('d M, Y') }}@if($payment['sale_reference']) · Sale {{ $payment['sale_reference'] }}@endif</div>
                                </div>
                                <div class="text-right text-sm font-bold tabular-nums">{{ format_currency($payment['payment_cents'] / 100) }}</div>
                            </div>
                            <div class="mt-2 flex flex-wrap items-center gap-2">
                                <x-ui.badge variant="stone">{{ $payment['payment_method'] ?: 'Payment' }}</x-ui.badge>
                                @if($payment['note'])<span class="text-[11px] text-stone-500">{{ $payment['note'] }}</span>@endif
                            </div>
                            @if(!$payment['is_synthetic'] && $payment['payment_id'])
                                @can('access_sale_payments')
                                    <a href="{{ route('sale-payments.edit', [$payment['sale_id'], $payment['payment_id']]) }}" class="btn btn-secondary mt-2 min-h-[48px] w-full">Edit payment</a>
                                @endcan
                            @endif
                        </div>
                    @endforeach
                </div>
                @if($paymentHistory->hasPages())
                    <div class="mt-4">{{ $paymentHistory->links() }}</div>
                @endif
            @else
                <x-ui.empty-state title="No payments recorded" description="Payments collected against this customer's utang sales will appear here." icon="coins" />
            @endif
        </x-ui.card>
    </div>
@endsection
