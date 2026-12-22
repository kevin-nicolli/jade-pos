@extends('layouts.app')

@section('title', 'Edit Purchase Return')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('purchase-returns.index') }}">Purchase Returns</a></li>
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
    <form id="purchase_return-form" action="{{ route('purchase-returns.update', $purchase_return) }}" method="POST" class="space-y-5" data-guard-unsaved>
        @csrf
        @method('patch')
        <x-ui.card title="Purchase Return Details" subtitle="Reference, supplier and payment information.">
            <div class="admin-form-grid-3">
                <x-ui.input label="Reference" name="reference" required readonly :value="$purchase_return->reference" />
                <x-ui.combobox label="Supplier" name="supplier_id" required placeholder="Select supplier" search-placeholder="Search suppliers…" empty-text="No suppliers found" :options="$supplierOptions" :selected="$purchase_return->supplier_id" />
                <x-ui.input label="Date" name="date" type="date" required :value="$purchase_return->getAttributes()['date']" />
            </div>
            <div class="admin-form-grid-3">
                <x-ui.select label="Status" name="status" required hint="Stock is deducted when status is Shipped or Completed.">
                    <option value="Pending" @selected(old('status', $purchase_return->status) === 'Pending')>Pending</option>
                    <option value="Shipped" @selected(old('status', $purchase_return->status) === 'Shipped')>Shipped</option>
                    <option value="Completed" @selected(old('status', $purchase_return->status) === 'Completed')>Completed</option>
                </x-ui.select>
                <x-ui.input label="Payment Method" name="payment_method" required readonly :value="old('payment_method', $purchase_return->payment_method)" hint="Payment method is fixed after return creation." />
                <x-ui.currency-input label="Amount Paid" name="paid_amount" id="paid_amount" required readonly :value="old('paid_amount', $purchase_return->paid_amount)" hint="Amount paid cannot exceed the return total ({{ format_currency($purchase_return->total_amount) }})." />
            </div>
        </x-ui.card>
        <x-ui.card title="Order Items" subtitle="Search products, then update quantities or items in this return.">
            <div class="mb-4"><livewire:search-product /></div>
            <livewire:product-cart :cartInstance="'purchase_return'" :data="$purchase_return" />
        </x-ui.card>
        <x-ui.card title="Note">
            <x-ui.textarea label="Note (If Needed)" name="note" rows="3" :value="$purchase_return->note" placeholder="Optional notes for this purchase return" />
            <x-ui.audit-reason label="Reason for return change" hint="Stored in the audit history." />
        </x-ui.card>
        <div class="admin-sticky-actions">
            <a href="{{ route('purchase-returns.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Update Purchase Return</button>
        </div>
    </form>
@endsection
