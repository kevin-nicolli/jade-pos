@extends('layouts.app')

@section('title', 'Create Sale From Quotation')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('quotations.index') }}">Quotations</a></li>
        <li class="breadcrumb-item active">Make Sale</li>
    </ol>
@endsection

@section('content')
    @php
        $quotationSource = \Modules\Quotation\Entities\Quotation::find($quotation_id) ?? $sale;
        $sourceCustomer = $quotationSource->customer_id ? \Modules\People\Entities\Customer::find($quotationSource->customer_id) : null;
        $customers = \Modules\People\Entities\Customer::orderBy('customer_name')->get();
        $customerOptions = $customers->map(fn ($customer) => [
            'value' => $customer->id,
            'label' => $customer->customer_name,
            'subtitle' => trim(($customer->customer_email ?? '') . ($customer->customer_phone ? ' · ' . $customer->customer_phone : '')),
        ])->all();
        $customerChannels = $customers->mapWithKeys(fn ($customer) => [(string) $customer->id => $customer->saleChannel()->value])->all();
        $saleChannel = old('sale_channel', $quotationSource->saleChannel()->value);
    @endphp
    <div class="space-y-5">
        <x-ui.card title="Quotation {{ $quotationSource->reference }}" subtitle="Converting this quotation into a sale.">
            <dl class="grid gap-3 text-sm sm:grid-cols-3">
                <div><dt class="admin-detail-label">Reference</dt><dd class="admin-detail-value mt-1">{{ $quotationSource->reference }}</dd></div>
                <div><dt class="admin-detail-label">Customer</dt><dd class="admin-detail-value mt-1">{{ $sourceCustomer->customer_name ?? 'No customer on quotation' }}</dd></div>
                <div><dt class="admin-detail-label">Quotation Date</dt><dd class="admin-detail-value mt-1">{{ $quotationSource->getAttributes()['date'] ?? '-' }}</dd></div>
            </dl>
        </x-ui.card>
        <form id="sale-form" action="{{ route('sales.store') }}" method="POST" class="space-y-5" data-guard-unsaved>
            @csrf
            <input type="hidden" name="quotation_id" value="{{ $quotation_id }}">
            <div class="mb-4">
                <x-sale-channel-switch :value="$saleChannel" :customer-channels="$customerChannels" />
            </div>
            <x-ui.card title="Sale Details" subtitle="Confirm customer, status and payment before creating the sale.">
                <div class="admin-form-grid-3">
                    <x-ui.input label="Reference" name="reference" required readonly :value="old('reference', 'SL')" hint="Generated when the sale is saved." />
                    <x-ui.combobox label="Customer" name="customer_id" required placeholder="Select customer" search-placeholder="Search customers…" empty-text="No customers found" :options="$customerOptions" :selected="$quotationSource->customer_id" />
                    <x-ui.input label="Date" name="date" type="date" required :value="now()->format('Y-m-d')" />
                </div>
                <div class="admin-form-grid-3">
                    <x-ui.select label="Status" name="status" required hint="Stock is deducted when status is Shipped or Completed.">
                        <option value="Pending" @selected(old('status', 'Pending') === 'Pending')>Pending</option>
                        @if(settings()->enable_shipping)<option value="Shipped" @selected(old('status', 'Pending') === 'Shipped')>Shipped</option>@endif
                        <option value="Completed" @selected(old('status', 'Pending') === 'Completed')>Completed</option>
                    </x-ui.select>
                    <x-ui.select label="Payment Method" name="payment_method" required>
                        <option value="Cash" @selected(old('payment_method', 'Cash') === 'Cash')>Cash</option>
                        <option value="Credit Card" @selected(old('payment_method') === 'Credit Card')>Credit Card</option>
                        <option value="Bank Transfer" @selected(old('payment_method') === 'Bank Transfer')>Bank Transfer</option>
                        <option value="Cheque" @selected(old('payment_method') === 'Cheque')>Cheque</option>
                        <option value="Other" @selected(old('payment_method') === 'Other')>Other</option>
                    </x-ui.select>
                    <x-ui.currency-input label="Amount Received" name="paid_amount" id="paid_amount" required :value="old('paid_amount')" hint="Use the button to copy the live cart total.">
                        <button id="getTotalAmount" class="btn btn-secondary shrink-0" type="button" data-fill-cart-total title="Fill cart total" aria-label="Fill cart total"><i class="bi bi-check-square"></i></button>
                    </x-ui.currency-input>
                </div>
            </x-ui.card>
            <x-ui.card title="Products" subtitle="Search products to add or adjust before creating the sale.">
                <div class="mb-4"><livewire:search-product /></div>
                <livewire:product-cart :cartInstance="'sale'" :data="$quotationSource" :saleChannel="$saleChannel" />
            </x-ui.card>
            <x-ui.card title="Note">
                <x-ui.textarea label="Note (If Needed)" name="note" rows="3" :value="old('note')" placeholder="Optional notes for this sale" />
            </x-ui.card>
            <div class="admin-sticky-actions">
                <a href="{{ route('quotations.index') }}" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Create Sale</button>
            </div>
        </form>
    </div>
@endsection
