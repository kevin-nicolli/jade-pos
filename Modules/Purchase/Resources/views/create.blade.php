@extends('layouts.app')

@section('title', 'Create Purchase')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('purchases.index') }}">Purchases</a></li>
        <li class="breadcrumb-item active">Add</li>
    </ol>
@endsection

@section('content')
    @php
        $suppliers = \Modules\People\Entities\Supplier::orderBy('supplier_name')->get();
        $supplierOptions = $suppliers->map(fn ($supplier) => [
            'value' => $supplier->id,
            'label' => $supplier->supplier_name,
            'subtitle' => trim(($supplier->supplier_email ?? '') . ($supplier->supplier_phone ? ' · ' . $supplier->supplier_phone : '')),
        ])->all();
    @endphp
    <form id="purchase-form" action="{{ route('purchases.store') }}" method="POST" class="space-y-5" data-guard-unsaved data-inbox-form="purchase">
        @csrf
        @if(!empty($inboxId))
            <input type="hidden" name="inbox_id" value="{{ $inboxId }}">
            <x-inbox-draft-banner :inbox-id="$inboxId" note="Add the products in the cart. The draft fills the date, paid amount, payment method, and note." />
        @endif
        <x-ui.card title="Purchase Details" subtitle="Reference, supplier and payment information.">
            <div class="admin-form-grid-3">
                <x-ui.input label="Reference" name="reference" required readonly :value="'PR'" hint="Generated when the purchase is saved." />
                <x-ui.combobox label="Supplier" name="supplier_id" required placeholder="Select supplier" search-placeholder="Search suppliers…" empty-text="No suppliers found" :options="$supplierOptions" :selected="old('supplier_id')" />
                <x-ui.input label="Date" name="date" type="date" required :value="old('date', now()->format('Y-m-d'))" />
            </div>
            <div class="admin-form-grid-3">
                <x-ui.select label="Status" name="status" required hint="Stock increases when status is Completed.">
                    <option value="Pending" @selected(old('status', 'Pending') === 'Pending')>Pending</option>
                    <option value="Ordered" @selected(old('status', 'Pending') === 'Ordered')>Ordered</option>
                    <option value="Completed" @selected(old('status', 'Pending') === 'Completed')>Completed</option>
                </x-ui.select>
                <x-ui.select label="Payment Method" name="payment_method" required>
                    <option value="Cash" @selected(old('payment_method', 'Cash') === 'Cash')>Cash</option>
                    <option value="GCash" @selected(old('payment_method') === 'GCash')>GCash</option>
                    <option value="Maya" @selected(old('payment_method') === 'Maya')>Maya</option>
                    <option value="Credit Card" @selected(old('payment_method') === 'Credit Card')>Credit Card</option>
                    <option value="Bank Transfer" @selected(old('payment_method') === 'Bank Transfer')>Bank Transfer</option>
                    <option value="Cheque" @selected(old('payment_method') === 'Cheque')>Cheque</option>
                    <option value="Other" @selected(old('payment_method') === 'Other')>Other</option>
                </x-ui.select>
                <x-ui.currency-input label="Amount Paid" name="paid_amount" id="paid_amount" required :value="old('paid_amount')" hint="Use the button to copy the live cart total.">
                    <button id="getTotalAmount" class="btn btn-secondary shrink-0" type="button" data-fill-cart-total title="Fill cart total" aria-label="Fill cart total"><i class="bi bi-check-square"></i></button>
                </x-ui.currency-input>
            </div>
        </x-ui.card>
        <x-ui.card title="Products" subtitle="Search products by name or code. Purchase prices use product cost by default.">
            <div class="mb-4"><livewire:search-product /></div>
            <livewire:product-cart :cartInstance="'purchase'" />
        </x-ui.card>
        <x-ui.card title="Note">
            <x-ui.textarea label="Note (If Needed)" name="note" rows="3" :value="old('note')" placeholder="Optional notes for this purchase" />
        </x-ui.card>
        <div class="admin-sticky-actions">
            <a href="{{ route('purchases.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Create Purchase</button>
        </div>
    </form>
@endsection
