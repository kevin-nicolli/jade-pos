@extends('layouts.app')

@section('title', 'Edit Purchase')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('purchases.index') }}">Purchases</a></li>
        <li class="breadcrumb-item active">Edit</li>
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
    <form id="purchase-form" action="{{ route('purchases.update', $purchase) }}" method="POST" class="space-y-5" data-guard-unsaved>
        @csrf
        @method('patch')
        <x-ui.card title="Purchase Details" subtitle="Reference, supplier and payment information.">
            <div class="admin-form-grid-3">
                <x-ui.input label="Reference" name="reference" required readonly :value="$purchase->reference" />
                <x-ui.combobox label="Supplier" name="supplier_id" required placeholder="Select supplier" search-placeholder="Search suppliers…" empty-text="No suppliers found" :options="$supplierOptions" :selected="$purchase->supplier_id" />
                <x-ui.input label="Date" name="date" type="date" required :value="$purchase->getAttributes()['date']" />
            </div>
            <div class="admin-form-grid-3">
                <x-ui.select label="Status" name="status" required hint="Stock increases when status is Completed.">
                    <option value="Pending" @selected(old('status', $purchase->status) === 'Pending')>Pending</option>
                    <option value="Ordered" @selected(old('status', $purchase->status) === 'Ordered')>Ordered</option>
                    <option value="Completed" @selected(old('status', $purchase->status) === 'Completed')>Completed</option>
                </x-ui.select>
                <x-ui.input label="Payment Method" name="payment_method" required readonly :value="old('payment_method', $purchase->payment_method)" hint="Payment method is fixed after purchase creation." />
                <x-ui.currency-input label="Amount Paid" name="paid_amount" id="paid_amount" required readonly :value="old('paid_amount', $purchase->paid_amount)" hint="Amount paid cannot exceed the purchase total ({{ format_currency($purchase->total_amount) }})." />
            </div>
        </x-ui.card>
        <x-ui.card title="Order Items" subtitle="Search products, then update quantities or prices in the cart.">
            <div class="mb-4"><livewire:search-product /></div>
            <livewire:product-cart :cartInstance="'purchase'" :data="$purchase" />
        </x-ui.card>
        <x-ui.card title="Note">
            <x-ui.textarea label="Note (If Needed)" name="note" rows="3" :value="$purchase->note" placeholder="Optional notes for this purchase" />
            <x-ui.audit-reason label="Reason for purchase change" hint="Stored in the audit history." />
        </x-ui.card>
        <div class="admin-sticky-actions">
            <a href="{{ route('purchases.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Update Purchase</button>
        </div>
    </form>
@endsection
