@extends('layouts.app')

@section('title', 'Edit Quotation')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('quotations.index') }}">Quotations</a></li>
        <li class="breadcrumb-item active">Edit</li>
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
        $saleChannel = old('sale_channel', $quotation->saleChannel()->value);
    @endphp
    <form id="quotation-form" action="{{ route('quotations.update', $quotation) }}" method="POST" class="space-y-5" data-guard-unsaved>
        @csrf
        @method('patch')
        <x-ui.card title="Quotation Details" subtitle="Reference, customer and status information.">
            <div class="mt-4 mb-4">
                <x-sale-channel-switch :value="$saleChannel" :customer-channels="$customerChannels" />
            </div>
            <div class="admin-form-grid-3">
                <x-ui.input label="Reference" name="reference" required readonly :value="$quotation->reference" />
                <x-ui.combobox label="Customer" name="customer_id" required placeholder="Select customer" search-placeholder="Search customers…" empty-text="No customers found" :options="$customerOptions" :selected="$quotation->customer_id" />
                <x-ui.input label="Date" name="date" type="date" required :value="$quotation->getAttributes()['date']" />
            </div>
            <div class="admin-form-grid-3">
                <x-ui.select label="Status" name="status" required>
                    <option value="Pending" @selected(old('status', $quotation->status) === 'Pending')>Pending</option>
                    <option value="Sent" @selected(old('status', $quotation->status) === 'Sent')>Sent</option>
                </x-ui.select>
            </div>
        </x-ui.card>
        <x-ui.card title="Order Items" subtitle="Search products, then update quantities or items in this quotation.">
            <div class="mb-4"><livewire:search-product /></div>
            <livewire:product-cart :cartInstance="'quotation'" :data="$quotation" :saleChannel="$saleChannel" />
        </x-ui.card>
        <x-ui.card title="Note">
            <x-ui.textarea label="Note (If Needed)" name="note" rows="3" :value="$quotation->note" placeholder="Optional notes for this quotation" />
            <x-ui.audit-reason label="Reason for quotation change" hint="Stored in the audit history." />
        </x-ui.card>
        <div class="admin-sticky-actions">
            <a href="{{ route('quotations.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Update Quotation</button>
        </div>
    </form>
@endsection
