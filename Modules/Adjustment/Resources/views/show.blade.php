@extends('layouts.app')

@section('title', 'Adjustment Details')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('adjustments.index') }}">Stock Adjustments</a></li>
        <li class="breadcrumb-item active">Details</li>
    </ol>
@endsection

@section('content')
    <div class="space-y-5">
        <div class="flex flex-wrap items-start justify-between gap-3 rounded-2xl border border-stone-200 bg-white p-4 shadow-sm sm:p-5 d-print-none">
            <div>
                <h2 class="text-lg font-bold text-stone-900">Reference: {{ $adjustment->reference }}</h2>
                <p class="mt-0.5 text-xs text-stone-500">Stock adjustment dated {{ \Carbon\Carbon::parse($adjustment->date)->format('d M, Y') }}.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('adjustments.index') }}" class="btn btn-secondary"><i class="bi bi-arrow-left"></i> Back to list</a>
                <button type="button" onclick="window.print()" class="btn btn-secondary"><i class="bi bi-printer"></i> Print</button>
                @can('edit_adjustments')
                <a href="{{ route('adjustments.edit', $adjustment) }}" class="btn btn-primary"><i class="bi bi-pencil"></i> Edit</a>
                @endcan
            </div>
        </div>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <x-ui.card title="Date"><div class="admin-detail-value">{{ \Carbon\Carbon::parse($adjustment->date)->format('d M, Y') }}</div></x-ui.card>
            <x-ui.card title="Reference"><div class="admin-detail-value">{{ $adjustment->reference }}</div></x-ui.card>
            <x-ui.card title="Note" class="sm:col-span-2 lg:col-span-1"><div class="text-sm text-stone-700">{{ $adjustment->note ?: '—' }}</div></x-ui.card>
        </div>
        <x-ui.card title="Adjusted Products">
            <div class="admin-table-wrap hidden md:block">
                <table>
                    <thead><tr><th>Product Name</th><th>Code</th><th class="text-right">Quantity</th><th>Type</th></tr></thead>
                    <tbody>
                    @forelse($adjustment->adjustedProducts as $adjustedProduct)
                        <tr>
                            <td class="font-semibold text-stone-900">{{ $adjustedProduct->product->product_name }}</td>
                            <td>{{ $adjustedProduct->product->product_code }}</td>
                            <td class="text-right tabular-nums">{{ $adjustedProduct->quantity }}</td>
                            <td>@if($adjustedProduct->type == 'add')<x-ui.badge variant="emerald">(+) Addition</x-ui.badge>@else<x-ui.badge variant="red">(-) Subtraction</x-ui.badge>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="4"><x-ui.empty-state title="No adjusted products" description="This adjustment has no product lines." /></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="space-y-3 md:hidden">
                @forelse($adjustment->adjustedProducts as $adjustedProduct)
                    <div class="rounded-xl border border-stone-200 bg-stone-50 p-3">
                        <div class="flex items-start justify-between gap-2">
                            <div><div class="text-sm font-bold text-stone-900">{{ $adjustedProduct->product->product_name }}</div><div class="text-[11px] text-stone-500">{{ $adjustedProduct->product->product_code }}</div></div>
                            @if($adjustedProduct->type == 'add')<x-ui.badge variant="emerald">(+) Addition</x-ui.badge>@else<x-ui.badge variant="red">(-) Subtraction</x-ui.badge>@endif
                        </div>
                        <div class="mt-2 text-xs text-stone-500">Quantity: <span class="font-semibold text-stone-900 tabular-nums">{{ $adjustedProduct->quantity }}</span></div>
                    </div>
                @empty
                    <x-ui.empty-state title="No adjusted products" description="This adjustment has no product lines." />
                @endforelse
            </div>
        </x-ui.card>
    </div>
@endsection
