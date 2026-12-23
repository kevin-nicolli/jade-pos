@extends('layouts.app')

@section('title', 'Sale Details')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('sales.index') }}">Sales</a></li>
        <li class="breadcrumb-item active">Details</li>
    </ol>
@endsection

@section('content')
@php
    $doc = $sale;
    $customerModel = $sale->customer_id ? \Modules\People\Entities\Customer::find($sale->customer_id) : null;
    if (!$customerModel) {
        $customerModel = (object) ['customer_name' => is_string($customer ?? null) ? $customer : '-', 'address' => '-', 'customer_email' => '-', 'customer_phone' => '-'];
    }
@endphp
@php
    $statusKey = strtolower($doc->status ?? '');
    $statusTone = in_array($statusKey, ['completed', 'paid', 'sent']) ? 'emerald' : ($statusKey === 'shipped' ? 'sky' : (in_array($statusKey, ['pending', 'ordered']) ? 'amber' : 'stone'));
    $payKey = strtolower($doc->payment_status ?? '');
    $payTone = in_array($payKey, ['paid', 'completed']) ? 'emerald' : (in_array($payKey, ['partial', 'pending', 'due']) ? 'amber' : 'red');
@endphp
@php
    $discountTypeKey = strtolower(trim((string) ($sale->discount_type ?? '')));
    $isScPwd = in_array($discountTypeKey, ['sc', 'pwd', 'sc_pwd', 'senior'], true)
        || trim((string) $sale->beneficiary_name) !== ''
        || trim((string) $sale->beneficiary_id_no) !== '';
    $showBirBreakdown = $isScPwd
        || (float) $sale->vatable_sales > 0
        || (float) $sale->vat_exempt_sales > 0
        || (float) $sale->zero_rated_sales > 0
        || (float) $sale->vat_amount > 0;
    $grossSales = (float) $sale->total_amount + ($isScPwd ? (float) $sale->discount_amount : 0.0);
@endphp
    <div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3 rounded-2xl border border-stone-200 bg-white p-4 shadow-sm sm:p-5 d-print-none">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="text-lg font-bold text-stone-900">Reference: {{ $sale->reference }}</h2>
                <x-ui.badge variant="{{ $sale->saleChannel()->tone() }}">{{ $sale->saleChannel()->label() }}</x-ui.badge>
                <x-ui.badge variant="{{ $statusTone }}" dot>{{ $sale->status }}</x-ui.badge>
                <x-ui.badge variant="{{ $payTone }}">{{ $sale->payment_status }}</x-ui.badge>
            </div>
            <p class="mt-0.5 text-xs text-stone-500">Sale transaction details and printable invoice.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('sales.index') }}" class="btn btn-secondary"><i class="bi bi-arrow-left"></i> Back to list</a>
@can('access_reports')
<a href="{{ route('audit-history.index', ['record_type' => $sale::class, 'record_id' => $sale->getKey()]) }}" class="btn btn-secondary"><i class="bi bi-clock-history"></i> Audit History</a>
@endcan
<a target="_blank" rel="noopener" class="btn btn-secondary" href="{{ route('sales.receipt', $sale->id) }}"><i class="bi bi-receipt"></i> Print Receipt</a>
<a target="_blank" rel="noopener" class="btn btn-secondary" href="{{ route('sales.pdf', $sale->id) }}"><i class="bi bi-printer"></i> Print</a>
<a target="_blank" rel="noopener" class="btn btn-secondary" href="{{ route('sales.pdf', $sale->id) }}"><i class="bi bi-download"></i> Save PDF</a>
@can('edit_sales')<a href="{{ route('sales.edit', $sale->id) }}" class="btn btn-primary"><i class="bi bi-pencil"></i> Edit</a>@endcan
@can('access_sale_payments')<a href="{{ route('sale-payments.index', $sale->id) }}" class="btn btn-secondary"><i class="bi bi-cash-coin"></i> Payments</a>@endcan
@can('access_sale_payments')@if($sale->due_amount > 0)<a href="{{ route('sale-payments.create', $sale->id) }}" class="btn btn-secondary"><i class="bi bi-plus-lg"></i> Add Payment</a>@endif@endcan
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
            <x-ui.card title="Customer Info">
                <div class="space-y-1 text-sm text-stone-700">
                    <div class="font-semibold text-stone-900">{{ $customerModel->customer_name }}</div>
                    @if($sale->isB2B())
                        <div>Business Name: <strong>{{ $customerModel->business_name ?? '-' }}</strong></div>
                        <div>TIN: <strong>{{ $customerModel->tin ?? '-' }}</strong></div>
                    @endif
                    <div>{{ $customerModel->address }}</div>
                    <div class="break-all">Email: {{ $customerModel->customer_email }}</div>
                    <div>Phone: {{ $customerModel->customer_phone }}</div>
                </div>
            </x-ui.card>
            <x-ui.card title="Invoice Info">
                <dl class="space-y-2 text-sm">
                    <div class="flex items-center justify-between gap-2"><dt class="text-stone-500">Invoice</dt><dd class="font-semibold text-stone-900">INV/{{ $sale->reference }}</dd></div>
                    @if($sale->quotation_reference)
                        <div class="flex items-center justify-between gap-2"><dt class="text-stone-500">Quotation</dt><dd class="font-semibold text-stone-900">{{ $sale->quotation_reference }}</dd></div>
                    @endif
                    <div class="flex items-center justify-between gap-2"><dt class="text-stone-500">Date</dt><dd class="font-medium text-stone-900 tabular-nums">{{ \Carbon\Carbon::parse($sale->date)->format('d M, Y') }}</dd></div>
                    <div class="flex items-center justify-between gap-2"><dt class="text-stone-500">Status</dt><dd><x-ui.badge variant="{{ $statusTone }}">{{ $sale->status }}</x-ui.badge></dd></div>
                    <div class="flex items-center justify-between gap-2"><dt class="text-stone-500">Payment</dt><dd><x-ui.badge variant="{{ $payTone }}">{{ $sale->payment_status }}</x-ui.badge></dd></div>
                </dl>
            </x-ui.card>
        </div>
        <x-ui.card title="Items">
            @php $total_product_tax_amount = 0; $total_product_discount_amount = 0; @endphp
            <div class="admin-table-wrap hidden md:block">
                <table>
                    <thead><tr><th>Product</th><th class="text-right">Net Unit Price</th><th class="text-right">Quantity</th><th class="text-right">Discount</th><th class="text-right">VAT</th><th class="text-right">Sub Total</th></tr></thead>
                    <tbody>
                    @foreach($sale->saleDetails as $item)
                        @php $total_product_discount_amount += $item->product_discount_amount; $total_product_tax_amount += $item->product_tax_amount; @endphp
                        <tr>
                            <td>
                                @if($item->is_misc)
                                    <span class="font-semibold text-stone-900">{{ $item->product_name }}</span><br>
                                    <span class="inline-flex items-center rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-amber-800" data-testid="misc-item-badge">Open Price / Misc · Review</span>
                                @else
                                    <a href="{{ route('products.show', $item->product_id) }}" class="font-semibold text-emerald-700 hover:underline">{{ $item->product_name }}</a><br><span class="text-xs text-stone-500">{{ $item->product_code }}</span>
                                @endif
                            </td>
                            <td class="text-right tabular-nums">
                                @if($item->is_wholesale)
                                    <span class="block text-xs text-stone-400 line-through">{{ format_currency($item->unit_price) }}</span>
                                    <strong>{{ format_currency($item->price) }}</strong>
                                    <span class="block text-[10px] font-semibold text-emerald-600">Wholesale Price</span>
                                @else
                                    {{ format_currency($item->price) }}
                                @endif
                            </td>
                            <td class="text-right tabular-nums">{{ $item->is_misc ? '—' : $item->quantity }}</td>
                            <td class="text-right tabular-nums">{{ format_currency($item->product_discount_amount) }}</td>
                            <td class="text-right tabular-nums">{{ format_currency($item->product_tax_amount) }}</td>
                            <td class="text-right font-semibold tabular-nums">{{ format_currency($item->sub_total) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="space-y-3 md:hidden">
                @foreach($sale->saleDetails as $item)
                    <div class="rounded-xl border border-stone-200 bg-stone-50 p-3">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                @if($item->is_misc)
                                    <span class="text-sm font-bold text-stone-900">{{ $item->product_name }}</span>
                                    <div><span class="inline-flex items-center rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-amber-800" data-testid="misc-item-badge">Open Price / Misc · Review</span></div>
                                @else
                                    <a href="{{ route('products.show', $item->product_id) }}" class="text-sm font-bold text-emerald-700">{{ $item->product_name }}</a><div class="text-[11px] text-stone-500">{{ $item->product_code }}</div>
                                @endif
                            </div>
                            <div class="text-sm font-bold text-stone-900 tabular-nums">{{ format_currency($item->sub_total) }}</div>
                        </div>
                        <dl class="mt-2 grid grid-cols-2 gap-2 text-xs">
                            <div><dt class="text-[10px] uppercase text-stone-400">Price</dt><dd class="font-medium tabular-nums">@if($item->is_wholesale){{ format_currency($item->price) }} <span class="text-emerald-600">(Wholesale)</span>@else{{ format_currency($item->price) }}@endif</dd></div>
                            <div><dt class="text-[10px] uppercase text-stone-400">Quantity</dt><dd class="font-medium tabular-nums">{{ $item->is_misc ? 'Open Price' : $item->quantity }}</dd></div>
                            <div><dt class="text-[10px] uppercase text-stone-400">Discount</dt><dd class="font-medium tabular-nums">{{ format_currency($item->product_discount_amount) }}</dd></div>
                            <div><dt class="text-[10px] uppercase text-stone-400">VAT</dt><dd class="font-medium tabular-nums">{{ format_currency($item->product_tax_amount) }}</dd></div>
                        </dl>
                    </div>
                @endforeach
            </div>
        </x-ui.card>
        @if($isScPwd || $showBirBreakdown)
        <div class="grid gap-4 {{ $isScPwd && $showBirBreakdown ? 'md:grid-cols-2' : '' }}">
            @if($isScPwd)
            <x-ui.card title="SC/PWD Beneficiary">
                <div class="space-y-2 text-sm text-stone-700">
                    <div>Name: <strong class="text-stone-900">{{ $sale->beneficiary_name ?: '-' }}</strong></div>
                    <div>OSCA/PWD ID: <strong class="text-stone-900">{{ $sale->beneficiary_id_no ?: '-' }}</strong></div>
                    <div class="pt-2 text-stone-500">Signature: ____________________</div>
                </div>
            </x-ui.card>
            @endif
            @if($showBirBreakdown)
            <x-ui.card title="BIR VAT Breakdown">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-stone-500">VATable Sales</dt><dd class="font-medium tabular-nums">{{ format_currency($sale->vatable_sales) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-stone-500">VAT-Exempt Sales</dt><dd class="font-medium tabular-nums">{{ format_currency($sale->vat_exempt_sales) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-stone-500">Zero-Rated Sales</dt><dd class="font-medium tabular-nums">{{ format_currency($sale->zero_rated_sales) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-stone-500">VAT Amount (12%)</dt><dd class="font-medium tabular-nums">{{ format_currency($sale->vat_amount) }}</dd></div>
                </dl>
            </x-ui.card>
            @endif
        </div>
        @endif
        <div class="flex justify-end">
            <x-ui.card class="w-full sm:w-96" title="Summary">
                @php $change = $sale->paid_amount - $sale->total_amount; @endphp
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-stone-500">Discount</dt><dd class="font-medium tabular-nums">{{ format_currency($total_product_discount_amount) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-stone-500">VAT ({{ config('cart.product_tax') }}%)</dt><dd class="font-medium tabular-nums">{{ format_currency($total_product_tax_amount) }}</dd></div>
                    @if($isScPwd)
                    <div class="flex justify-between gap-3"><dt class="text-stone-500">Gross Sales</dt><dd class="font-medium tabular-nums">{{ format_currency($grossSales) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-stone-500">SC/PWD Discount</dt><dd class="font-medium tabular-nums">{{ format_currency($sale->discount_amount) }}</dd></div>
                    @endif
                    @if(!$isScPwd && settings()->enable_order_discount)
                    <div class="flex justify-between gap-3"><dt class="text-stone-500">Checkout Discount ({{ $sale->discount_percentage }}%)</dt><dd class="font-medium tabular-nums">{{ format_currency($sale->discount_amount) }}</dd></div>
                    @endif
                    @if(!$isScPwd && settings()->enable_order_tax)
                    <div class="flex justify-between gap-3"><dt class="text-stone-500">Checkout VAT ({{ $sale->tax_percentage }}%)</dt><dd class="font-medium tabular-nums">{{ format_currency($sale->tax_amount) }}</dd></div>
                    @endif
                    @if(settings()->enable_shipping)
                    <div class="flex justify-between gap-3"><dt class="text-stone-500">Shipping</dt><dd class="font-medium tabular-nums">{{ format_currency($sale->shipping_amount) }}</dd></div>
                    @endif
                    <div class="flex justify-between gap-3 border-t border-stone-200 pt-2 text-base font-bold"><dt>Grand Total</dt><dd class="tabular-nums">{{ format_currency($sale->total_amount) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-stone-500">Paid By {{ $sale->payment_method }}</dt><dd class="font-medium tabular-nums">{{ format_currency($sale->paid_amount) }}</dd></div>
                    <div class="flex justify-between gap-3 border-t border-stone-100 pt-2"><dt class="font-semibold">{{ $change >= 0 ? 'Change' : 'Due Amount' }}</dt><dd class="font-bold tabular-nums {{ $change < 0 ? 'text-red-600' : 'text-emerald-700' }}">{{ format_currency($change) }}</dd></div>
                </dl>
            </x-ui.card>
        </div>
    </div>
@endsection
