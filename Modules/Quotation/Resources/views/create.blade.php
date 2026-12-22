@extends('layouts.app')

@section('title', 'Create Quotation')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('quotations.index') }}">Quotations</a></li>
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
        $saleChannel = old('sale_channel', \App\Enums\SaleChannel::B2C->value);
    @endphp
    <form id="quotation-form" action="{{ route('quotations.store') }}" method="POST" class="space-y-5" data-guard-unsaved>
        @csrf
        <x-ui.card title="Quotation Details" subtitle="Reference, customer and status information.">
            <div class="mt-4 mb-4">
                <x-sale-channel-switch :value="$saleChannel" :customer-channels="$customerChannels" />
            </div>
            <div class="admin-form-grid-3">
                <x-ui.input label="Reference" name="reference" required readonly :value="'QT'" hint="Generated when the quotation is saved." />
                <x-ui.combobox label="Customer" name="customer_id" required placeholder="Select customer" search-placeholder="Search customers…" empty-text="No customers found" :options="$customerOptions" :selected="old('customer_id')" />
                <x-ui.input label="Date" name="date" type="date" required :value="now()->format('Y-m-d')" />
            </div>
            <div class="admin-form-grid-3">
                <x-ui.select label="Status" name="status" required>
                    <option value="Pending" @selected(old('status', 'Pending') === 'Pending')>Pending</option>
                    <option value="Sent" @selected(old('status', 'Pending') === 'Sent')>Sent</option>
                </x-ui.select>
            </div>
        </x-ui.card>
        <x-ui.card title="Products" subtitle="Search products by name or code and add them to this quotation.">
            <div class="mb-4"><livewire:search-product /></div>
            <livewire:product-cart :cartInstance="'quotation'" :saleChannel="$saleChannel" />
        </x-ui.card>
        <x-ui.card title="Note">
            <x-ui.textarea label="Note (If Needed)" name="note" rows="3" :value="old('note')" placeholder="Optional notes for this quotation" />
        </x-ui.card>
        <div class="admin-sticky-actions">
            <a href="{{ route('quotations.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Create Quotation</button>
        </div>
    </form>
@endsection
