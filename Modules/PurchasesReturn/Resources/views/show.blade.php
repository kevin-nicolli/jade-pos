@extends('layouts.app')

@section('title', 'Purchase Return Details')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('purchase-returns.index') }}">Purchase Returns</a></li>
        <li class="breadcrumb-item active">Details</li>
    </ol>
@endsection

@section('content')
@php $doc = $purchase_return; @endphp
@php
    $statusKey = strtolower($doc->status ?? '');
    $statusTone = in_array($statusKey, ['completed', 'paid', 'sent']) ? 'emerald' : ($statusKey === 'shipped' ? 'sky' : (in_array($statusKey, ['pending', 'ordered']) ? 'amber' : 'stone'));
    $payKey = strtolower($doc->payment_status ?? '');
    $payTone = in_array($payKey, ['paid', 'completed']) ? 'emerald' : (in_array($payKey, ['partial', 'pending', 'due']) ? 'amber' : 'red');
@endphp
    <div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3 rounded-2xl border border-stone-200 bg-white p-4 shadow-sm sm:p-5 d-print-none">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="text-lg font-bold text-stone-900">Reference: {{ $purchase_return->reference }}</h2>
                <x-ui.badge variant="{{ $statusTone }}" dot>{{ $purchase_return->status }}</x-ui.badge>
                
            </div>
            <p class="mt-0.5 text-xs text-stone-500">Purchase Return details and printable invoice.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('purchase-returns.index') }}" class="btn btn-secondary"><i class="bi bi-arrow-left"></i> Back to list</a>
@can('access_reports')
<a href="{{ route('audit-history.index', ['record_type' => $purchase_return::class, 'record_id' => $purchase_return->getKey()]) }}" class="btn btn-secondary"><i class="bi bi-clock-history"></i> Audit History</a>
@endcan
<a target="_blank" rel="noopener" class="btn btn-secondary" href="{{ route('purchase-returns.pdf', $purchase_return->id) }}"><i class="bi bi-printer"></i> Print</a>
<a target="_blank" rel="noopener" class="btn btn-secondary" href="{{ route('purchase-returns.pdf', $purchase_return->id) }}"><i class="bi bi-download"></i> Save PDF</a>
@can('edit_purchase_returns')<a href="{{ route('purchase-returns.edit', $purchase_return->id) }}" class="btn btn-primary"><i class="bi bi-pencil"></i> Edit</a>@endcan
@can('access_purchase_return_payments')<a href="{{ route('purchase-return-payments.index', $purchase_return->id) }}" class="btn btn-secondary"><i class="bi bi-cash-coin"></i> Payments</a>@endcan
@can('access_purchase_return_payments')@if($purchase_return->due_amount > 0)<a href="{{ route('purchase-return-payments.create', $purchase_return->id) }}" class="btn btn-secondary"><i class="bi bi-plus-lg"></i> Add Payment</a>@endif@endcan
        </div>
    </div>
        <div class="grid gap-4 lg:grid-cols-3">
            <x-ui.card title="Company Info">
                <div class="space-y-1 text-sm text-stone-700">
                    <div class="font-semibold text-stone-900">{{ settings()->company_name }}</div>
                    <div>{{ settings()->company_address }}</div>
                    <div>Email: {{ settings()->company_email }}</div>
                    <div>Phone: {{ settings()->company_phone }}</div>
                </div>
            </x-ui.card>
            <x-ui.card title="Supplier Info">
                <div class="space-y-1 text-sm text-stone-700">
                    <div class="font-semibold text-stone-900">{{ $supplier->supplier_name }}</div>
                    <div>{{ $supplier->address }}</div>
                    <div class="break-all">Email: {{ $supplier->supplier_email }}</div>
                    <div>Phone: {{ $supplier->supplier_phone }}</div>
                </div>
            </x-ui.card>
            <x-ui.card title="Invoice Info">
                <dl class="space-y-2 text-sm">
                    <div class="flex items-center justify-between gap-2"><dt class="text-stone-500">Invoice</dt><dd class="font-semibold text-stone-900">INV/{{ $purchase_return->reference }}</dd></div>
                    <div class="flex items-center justify-between gap-2"><dt class="text-stone-500">Date</dt><dd class="font-medium text-stone-900 tabular-nums">{{ \Carbon\Carbon::parse($purchase_return->date)->format('d M, Y') }}</dd></div>
                    <div class="flex items-center justify-between gap-2"><dt class="text-stone-500">Status</dt><dd><x-ui.badge variant="{{ $statusTone }}">{{ $purchase_return->status }}</x-ui.badge></dd></div>
                    
                </dl>
            </x-ui.card>
        </div>
        <x-ui.card title="Items">
            <div class="admin-table-wrap hidden md:block">
                <table>
                    <thead><tr><th>Product</th><th class="text-right">Net Unit Price</th><th class="text-right">Quantity</th><th class="text-right">Discount</th><th class="text-right">Tax</th><th class="text-right">Sub Total</th></tr></thead>
                    <tbody>
                    @foreach($purchase_return->purchaseReturnDetails as $item)
                        <tr>
                            <td><div class="font-semibold text-stone-900">{{ $item->product_name }}</div><span class="text-xs text-stone-500">{{ $item->product_code }}</span></td>
                            <td class="text-right tabular-nums">{{ format_currency($item->unit_price) }}</td>
                            <td class="text-right tabular-nums">{{ $item->quantity }}</td>
                            <td class="text-right tabular-nums">{{ format_currency($item->product_discount_amount) }}</td>
                            <td class="text-right tabular-nums">{{ format_currency($item->product_tax_amount) }}</td>
                            <td class="text-right font-semibold tabular-nums">{{ format_currency($item->sub_total) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="space-y-3 md:hidden">
                @foreach($purchase_return->purchaseReturnDetails as $item)
                    <div class="rounded-xl border border-stone-200 bg-stone-50 p-3">
                        <div class="flex items-start justify-between gap-2">
                            <div><div class="text-sm font-bold text-stone-900">{{ $item->product_name }}</div><div class="text-[11px] text-stone-500">{{ $item->product_code }}</div></div>
                            <div class="text-sm font-bold tabular-nums">{{ format_currency($item->sub_total) }}</div>
                        </div>
                        <dl class="mt-2 grid grid-cols-2 gap-2 text-xs">
                            <div><dt class="text-[10px] uppercase text-stone-400">Unit Price</dt><dd class="font-medium tabular-nums">{{ format_currency($item->unit_price) }}</dd></div>
                            <div><dt class="text-[10px] uppercase text-stone-400">Quantity</dt><dd class="font-medium tabular-nums">{{ $item->quantity }}</dd></div>
                            <div><dt class="text-[10px] uppercase text-stone-400">Discount</dt><dd class="font-medium tabular-nums">{{ format_currency($item->product_discount_amount) }}</dd></div>
                            <div><dt class="text-[10px] uppercase text-stone-400">Tax</dt><dd class="font-medium tabular-nums">{{ format_currency($item->product_tax_amount) }}</dd></div>
                        </dl>
                    </div>
                @endforeach
            </div>
        </x-ui.card>
        <div class="flex justify-end">
            <x-ui.card class="w-full sm:w-96" title="Summary">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-stone-500">Discount ({{ $purchase_return->discount_percentage }}%)</dt><dd class="font-medium tabular-nums">{{ format_currency($purchase_return->discount_amount) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-stone-500">Tax ({{ $purchase_return->tax_percentage }}%)</dt><dd class="font-medium tabular-nums">{{ format_currency($purchase_return->tax_amount) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-stone-500">Shipping</dt><dd class="font-medium tabular-nums">{{ format_currency($purchase_return->shipping_amount) }}</dd></div>
                    <div class="flex justify-between gap-3 border-t border-stone-200 pt-2 text-base font-bold"><dt>Grand Total</dt><dd class="tabular-nums">{{ format_currency($purchase_return->total_amount) }}</dd></div>
                </dl>
            </x-ui.card>
        </div>
    </div>
@endsection
