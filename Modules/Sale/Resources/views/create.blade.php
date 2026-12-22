@extends('layouts.app')

@section('title', 'Create Sale')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('sales.index') }}">Sales</a></li>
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
        $customerChannels = $customers->mapWithKeys(fn ($customer) => [(string) $customer->id => $customer->saleChannel()->value])->all();
        $saleChannel = old('sale_channel', app(\App\Services\Sales\SaleChannelService::class)->defaultChannel()->value);
    @endphp
    <form id="sale-form" action="{{ route('sales.store') }}" method="POST" class="space-y-5" data-guard-unsaved>
        @csrf
        <x-ui.card title="Sale Details" subtitle="Reference, customer and payment information.">
            <div class="mt-4 mb-4">
                <x-sale-channel-switch :value="$saleChannel" :customer-channels="$customerChannels" />
            </div>
            <div class="admin-form-grid-3">
                <x-ui.input label="Reference" name="reference" required readonly :value="'SL'" hint="Generated when the sale is saved." />
                <x-ui.combobox label="Customer" name="customer_id" required placeholder="Select customer" search-placeholder="Search customers…" empty-text="No customers found" :options="$customerOptions" :selected="old('customer_id')" />
                <x-ui.input label="Date" name="date" type="date" required :value="now()->format('Y-m-d')" />
            </div>
            <div class="admin-form-grid-3">
                <x-ui.select label="Status" name="status" required>
                    <option value="Pending" @selected(old('status', 'Pending') === 'Pending')>Pending</option>
                    @if(settings()->enable_shipping)<option value="Shipped" @selected(old('status', 'Pending') === 'Shipped')>Shipped</option>@endif
                    <option value="Completed" @selected(old('status', 'Pending') === 'Completed')>Completed</option>
                </x-ui.select>
                <x-ui.select label="Payment Method" name="payment_method" required>
                    <option value="Cash" @selected(old('payment_method', 'Cash') === 'Cash')>Cash</option>
                    <option value="GCash" @selected(old('payment_method') === 'GCash')>GCash</option>
                    <option value="Store Credit" @selected(old('payment_method') === 'Store Credit')>Store Credit</option>
                    <option value="Other" @selected(old('payment_method') === 'Other')>Other</option>
                </x-ui.select>
                <x-ui.currency-input label="Amount Received" name="paid_amount" id="paid_amount" required :value="old('paid_amount')" hint="Use the button to copy the live cart total.">
                    <button id="getTotalAmount" class="btn btn-secondary shrink-0" type="button" data-fill-cart-total title="Fill cart total" aria-label="Fill cart total"><i class="bi bi-check-square"></i></button>
                </x-ui.currency-input>
            </div>
        </x-ui.card>
        <x-ui.card title="Products" subtitle="Search and add products to this sale.">
            <div class="mb-4"><livewire:search-product /></div>
            <livewire:product-cart :cartInstance="'sale'" :saleChannel="$saleChannel" />
        </x-ui.card>
        <x-ui.card title="Note">
            <x-ui.textarea label="Note (If Needed)" name="note" rows="3" :value="old('note')" placeholder="Optional notes for this sale" />
        </x-ui.card>
        <div class="admin-sticky-actions">
            <a href="{{ route('sales.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Create Sale</button>
        </div>
    </form>
@endsection
