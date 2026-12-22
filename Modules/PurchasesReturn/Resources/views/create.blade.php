@extends('layouts.app')

@section('title', 'Create Purchase Return')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('purchase-returns.index') }}">Purchase Returns</a></li>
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
    <form id="purchase_return-form" action="{{ route('purchase-returns.store') }}" method="POST" class="space-y-5" data-guard-unsaved>
        @csrf
        <x-ui.card title="Purchase Return Details" subtitle="Reference, supplier and payment information.">
            <div class="admin-form-grid-3">
                <x-ui.input label="Reference" name="reference" required readonly :value="'PRRN'" hint="Generated when the return is saved." />
                <x-ui.combobox label="Supplier" name="supplier_id" required placeholder="Select supplier" search-placeholder="Search suppliers…" empty-text="No suppliers found" :options="$supplierOptions" :selected="old('supplier_id')" />
                <x-ui.input label="Date" name="date" type="date" required :value="now()->format('Y-m-d')" />
            </div>
            <div class="admin-form-grid-3">
                <x-ui.select label="Status" name="status" required hint="Stock is deducted when status is Shipped or Completed.">
                    <option value="Pending" @selected(old('status', 'Pending') === 'Pending')>Pending</option>
                    <option value="Shipped" @selected(old('status', 'Pending') === 'Shipped')>Shipped</option>
                    <option value="Completed" @selected(old('status', 'Pending') === 'Completed')>Completed</option>
                </x-ui.select>
                <x-ui.select label="Payment Method" name="payment_method" required>
                    <option value="Cash" @selected(old('payment_method', 'Cash') === 'Cash')>Cash</option>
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
        <x-ui.card title="Products" subtitle="Search products by name or code and add them to this return.">
            <div class="mb-4"><livewire:search-product /></div>
            <livewire:product-cart :cartInstance="'purchase_return'" />
        </x-ui.card>
        <x-ui.card title="Note">
            <x-ui.textarea label="Note (If Needed)" name="note" rows="3" :value="old('note')" placeholder="Optional notes for this purchase return" />
        </x-ui.card>
        <div class="admin-sticky-actions">
            <a href="{{ route('purchase-returns.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Create Purchase Return</button>
        </div>
    </form>
@endsection
