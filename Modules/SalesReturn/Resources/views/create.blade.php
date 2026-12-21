@extends('layouts.app')

@section('title', 'Create Sale Return')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('sale-returns.index') }}">Sale Returns</a></li>
        <li class="breadcrumb-item active">Add</li>
    </ol>
@endsection

@section('content')
    @php
        $customers = \Modules\People\Entities\Customer::orderBy('customer_name')->get();
        $customerOptions = $customers->map(fn ($customer) => [
            'value' => $customer->id,
            'label' => $customer->customer_name,
            'subtitle' => trim(($customer->customer_email ?? '') . ($customer->customer_phone ? ' · ' . $customer->customer_phone : '')),
        ])->all();
        $saleOptions = \Modules\Sale\Entities\Sale::where('status', '!=', 'Void')->orderByDesc('id')->limit(100)->get()
            ->mapWithKeys(fn ($sale) => [$sale->id => $sale->reference . ' · ' . $sale->customer_name . ' · ' . format_currency($sale->total_amount)])
            ->all();
    @endphp
    <form id="sale_return-form" action="{{ route('sale-returns.store') }}" method="POST" class="space-y-5" data-guard-unsaved>
        @csrf
        <x-ui.card title="Sale Return Details" subtitle="Reference, customer and payment information.">
            <div class="admin-form-grid-3">
                <x-ui.input label="Reference" name="reference" required readonly :value="'SLRN'" hint="Generated when the return is saved." />
                <x-ui.combobox label="Customer" name="customer_id" required placeholder="Select customer" search-placeholder="Search customers…" empty-text="No customers found" :options="$customerOptions" :selected="old('customer_id')" />
                <x-ui.input label="Date" name="date" type="date" required :value="now()->format('Y-m-d')" />
            </div>
            <div class="admin-form-grid-3">
                <x-ui.select label="Original Sale (optional)" name="sale_id" placeholder="No linked sale" :options="$saleOptions" :selected="old('sale_id')" hint="Linked returns block voiding the sale to prevent double stock restore." />
            </div>
            <div class="admin-form-grid-3">
                <x-ui.select label="Status" name="status" required hint="Returned stock is restored when status is Completed.">
                    <option value="Pending" @selected(old('status', 'Pending') === 'Pending')>Pending</option>
                    <option value="Shipped" @selected(old('status', 'Pending') === 'Shipped')>Shipped</option>
                    <option value="Completed" @selected(old('status', 'Pending') === 'Completed')>Completed</option>
                </x-ui.select>
                <x-ui.select label="Payment Method" name="payment_method" required>
                    <option value="Cash" @selected(old('payment_method', 'Cash') === 'Cash')>Cash</option>
                    <option value="Other" @selected(old('payment_method') === 'Other')>Other</option>
                </x-ui.select>
                <x-ui.currency-input label="Amount Received" name="paid_amount" id="paid_amount" required :value="old('paid_amount')" hint="Use the button to copy the live cart total.">
                    <button id="getTotalAmount" class="btn btn-secondary shrink-0" type="button" data-fill-cart-total title="Fill cart total" aria-label="Fill cart total"><i class="bi bi-check-square"></i></button>
                </x-ui.currency-input>
            </div>
        </x-ui.card>
        <x-ui.card title="Products" subtitle="Search products by name or code and add them to this return.">
            <div class="mb-4"><livewire:search-product /></div>
            <livewire:product-cart :cartInstance="'sale_return'" />
        </x-ui.card>
        <x-ui.card title="Note">
            <x-ui.textarea label="Note (If Needed)" name="note" rows="3" :value="old('note')" placeholder="Optional notes for this sale return" />
        </x-ui.card>
        <div class="admin-sticky-actions">
            <a href="{{ route('sale-returns.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Create Sale Return</button>
        </div>
    </form>
@endsection
