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
<div class="mb-1"><x-ui.card title="Add Products" subtitle="Search products to update this order."><livewire:search-product/></x-ui.card></div>
    <form id="purchase_return-form" action="{{ route('purchase-returns.update', $purchase_return) }}" method="POST" class="space-y-5" data-guard-unsaved>
        @csrf
        @method('patch')
        <x-ui.card title="Purchase Return Details" subtitle="Reference, supplier and payment information.">

<div class="admin-form-grid-3">
    <x-ui.input label="Reference" name="reference" required readonly bg-stone-100 :value="$purchase_return->reference" />
    <x-ui.select label="Supplier" name="supplier_id" required >
        
        @foreach(\Modules\People\Entities\Supplier::all() as $party)
    <option value="{{ $party->id }}" @selected(old('supplier_id', $purchase_return->supplier_id) == $party->id)>{{ $party->supplier_name }}</option>
@endforeach
    </x-ui.select>
    <x-ui.input label="Date" name="date" type="date" required :value="$purchase_return->getAttributes()['date']" />
</div>
<div class="admin-form-grid-3">
    <x-ui.select label="Status" name="status" required>
        <option value="Pending" @selected(old('status', $purchase_return->status) === 'Pending')>Pending</option>
<option value="Shipped" @selected(old('status', $purchase_return->status) === 'Shipped')>Shipped</option>
<option value="Completed" @selected(old('status', $purchase_return->status) === 'Completed')>Completed</option>
    </x-ui.select>
    <div class="space-y-1.5">
        <label for="payment_method" class="block text-sm font-semibold text-stone-700">Payment Method <span class="text-red-500">*</span></label>
        <input type="text" name="payment_method" required readonly value="{{ old('payment_method', $purchase_return->payment_method) }}" class="w-full min-h-[48px] rounded-xl border border-stone-200 bg-stone-100 px-3 py-2 text-sm text-stone-600 shadow-sm">
        @error('payment_method')<p class="text-xs font-medium text-red-600">{{ $message }}</p>@enderror
    </div>
    <div class="space-y-1.5">
    <label for="paid_amount" class="block text-sm font-semibold text-stone-700">Amount Paid <span class="text-red-500">*</span></label>
    <div class="flex gap-2">
        <input id="paid_amount" name="paid_amount" type="text" inputmode="decimal" required readonly value="{{ old('paid_amount', $purchase_return->paid_amount) }}" class="w-full min-h-[48px] rounded-xl border border-stone-300 bg-stone-100 text-stone-600 px-3 py-2 text-sm shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100" placeholder="0.00">
        
    </div>
    @error('paid_amount')<p class="text-xs font-medium text-red-600">{{ $message }}</p>@enderror
</div>
</div>
        </x-ui.card>
        <x-ui.card title="Order Items" subtitle="Update quantities or remove items from this order.">
            <livewire:product-cart :cartInstance="'purchase_return'" :data="$purchase_return"/>
        </x-ui.card>
        <x-ui.card title="Note">
            <x-ui.textarea label="Note (If Needed)" name="note" rows="4" :value="$purchase_return->note" placeholder="Optional notes for this purchase return" />
        </x-ui.card>
        <div class="admin-sticky-actions">
            <a href="{{ route('purchase-returns.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Update Purchase Return</button>
        </div>
    </form>
@endsection

@push('page_scripts')
    <script src="{{ asset('js/jquery-mask-money.js') }}"></script>
    <script>
        $(document).ready(function () {
            $('#paid_amount').maskMoney({
                prefix: '{{ settings()->currency->symbol }}',
                thousands: '{{ settings()->currency->thousand_separator }}',
                decimal: '{{ settings()->currency->decimal_separator }}',
                allowZero: true,
            });
            $('#paid_amount').maskMoney('mask');
            $('#purchase_return-form, #sale-form, #purchase-form').on('submit', function () {
                var paid_amount = $('#paid_amount').maskMoney('unmasked')[0];
                $('#paid_amount').val(paid_amount);
            });
        });
    </script>
@endpush
