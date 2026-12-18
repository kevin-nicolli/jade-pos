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
<form id="purchase_return-form" action="{{ route('purchase-returns.store') }}" method="POST" class="space-y-5" data-guard-unsaved>
        @csrf
        
        <x-ui.card title="Purchase Return Details" subtitle="Reference, supplier and payment information.">

<div class="admin-form-grid-3">
    <x-ui.input label="Reference" name="reference" required readonly  :value="'PRRN'" />
    <x-ui.select label="Supplier" name="supplier_id" required >
        <option value="0">Select Supplier</option>
        @foreach(\Modules\People\Entities\Supplier::all() as $party)
    <option value="{{ $party->id }}" @selected(old('supplier_id', 0) == $party->id)>{{ $party->supplier_name }}</option>
@endforeach
    </x-ui.select>
    <x-ui.input label="Date" name="date" type="date" required :value="now()->format('Y-m-d')" />
</div>
<div class="admin-form-grid-3">
    <x-ui.select label="Status" name="status" required>
        <option value="Pending" @selected(old('status', 'Pending') === 'Pending')>Pending</option>
<option value="Shipped" @selected(old('status', 'Pending') === 'Shipped')>Shipped</option>
<option value="Completed" @selected(old('status', 'Pending') === 'Completed')>Completed</option>
    </x-ui.select>
    <div class="space-y-1.5">
        <label for="payment_method" class="block text-sm font-semibold text-stone-700">Payment Method <span class="text-red-500">*</span></label>
        <select name="payment_method" id="payment_method" required class="w-full min-h-[48px] rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
        <option value="Cash" @selected(old('payment_method') === 'Cash')>Cash</option>
        <option value="Credit Card" @selected(old('payment_method') === 'Credit Card')>Credit Card</option>
        <option value="Bank Transfer" @selected(old('payment_method') === 'Bank Transfer')>Bank Transfer</option>
        <option value="Cheque" @selected(old('payment_method') === 'Cheque')>Cheque</option>
        <option value="Other" @selected(old('payment_method') === 'Other')>Other</option>
    </select>
        @error('payment_method')<p class="text-xs font-medium text-red-600">{{ $message }}</p>@enderror
    </div>
    <div class="space-y-1.5">
    <label for="paid_amount" class="block text-sm font-semibold text-stone-700">Amount Paid <span class="text-red-500">*</span></label>
    <div class="flex gap-2">
        <input id="paid_amount" name="paid_amount" type="text" inputmode="decimal" required  value="{{ old('paid_amount') }}" class="w-full min-h-[48px] rounded-xl border border-stone-300 bg-white text-stone-900 px-3 py-2 text-sm shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100" placeholder="0.00">
        <button id="getTotalAmount" class="btn btn-secondary shrink-0" type="button" title="Fill cart total" aria-label="Fill cart total"><i class="bi bi-check-square"></i></button>
    </div>
    @error('paid_amount')<p class="text-xs font-medium text-red-600">{{ $message }}</p>@enderror
</div>
</div>
        </x-ui.card>
        <x-ui.card title="Products" subtitle="Search and add products to this order.">
            <livewire:product-cart :cartInstance="'purchase_return'"/>
        </x-ui.card>
        <x-ui.card title="Note">
            <x-ui.textarea label="Note (If Needed)" name="note" rows="4" :value="null" placeholder="Optional notes for this purchase return" />
        </x-ui.card>
        <div class="admin-sticky-actions">
            <a href="{{ route('purchase-returns.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Create Purchase Return</button>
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
            $('#getTotalAmount').on('click', function () { $('#paid_amount').maskMoney('mask', {{ Cart::instance('purchase_return')->total() }}); });
            $('#purchase_return-form, #sale-form, #purchase-form').on('submit', function () {
                var paid_amount = $('#paid_amount').maskMoney('unmasked')[0];
                $('#paid_amount').val(paid_amount);
            });
        });
    </script>
@endpush
