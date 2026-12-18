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
<div class="space-y-5">
        <x-ui.card title="Add Products" subtitle="Search products to add or adjust before creating the sale.">
            <livewire:search-product/>
        </x-ui.card>
        <form id="sale-form" action="{{ route('sales.store') }}" method="POST" class="space-y-5" data-guard-unsaved>
            @csrf
            <x-ui.card title="Sale Details" subtitle="Convert this quotation into a sale.">
                <div class="admin-form-grid-3">
                    <x-ui.input label="Reference" name="reference" required readonly value="SL" />
                    <x-ui.select label="Customer" name="customer_id" required>
                        <option value="0">Select Customer</option>
                        @foreach(\Modules\People\Entities\Customer::all() as $customer)
                            <option value="{{ $customer->id }}" @selected(old('customer_id', 0) == $customer->id)>{{ $customer->customer_name }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.input label="Date" name="date" type="date" required :value="now()->format('Y-m-d')" />
                </div>
                <div class="admin-form-grid-3">
                    <x-ui.select label="Status" name="status" required>
                        <option value="Pending" @selected(old('status') === 'Pending')>Pending</option>
                        <option value="Shipped" @selected(old('status') === 'Shipped')>Shipped</option>
                        <option value="Completed" @selected(old('status') === 'Completed')>Completed</option>
                    </x-ui.select>
                    <div class="space-y-1.5">
                        <label for="payment_method" class="block text-sm font-semibold text-stone-700">Payment Method <span class="text-red-500">*</span></label>
                        <select name="payment_method" id="payment_method" required class="w-full min-h-[48px] rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                            <option value="Cash">Cash</option>
                            <option value="Credit Card">Credit Card</option>
                            <option value="Bank Transfer">Bank Transfer</option>
                            <option value="Cheque">Cheque</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                    <div class="space-y-1.5">
                        <label for="paid_amount" class="block text-sm font-semibold text-stone-700">Amount Received <span class="text-red-500">*</span></label>
                        <div class="flex gap-2">
                            <input id="paid_amount" name="paid_amount" type="text" inputmode="decimal" required value="{{ old('paid_amount') }}" class="w-full min-h-[48px] rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100" placeholder="0.00">
                            <button id="getTotalAmount" class="btn btn-secondary shrink-0" type="button" title="Fill cart total" aria-label="Fill cart total"><i class="bi bi-check-square"></i></button>
                        </div>
                    </div>
                </div>
            </x-ui.card>
            <x-ui.card title="Products">
                <livewire:product-cart :cartInstance="'sale'"/>
            </x-ui.card>
            <x-ui.card title="Note">
                <x-ui.textarea label="Note (If Needed)" name="note" rows="4" placeholder="Optional notes for this sale" />
                <input type="hidden" name="quotation_id" value="{{ $quotation_id }}">
            </x-ui.card>
            <div class="admin-sticky-actions">
                <a href="{{ route('quotations.index') }}" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Create Sale</button>
            </div>
        </form>
    </div>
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
            $('#getTotalAmount').on('click', function () {
                $('#paid_amount').maskMoney('mask', {{ Cart::instance('sale')->total() }});
            });
            $('#sale-form').on('submit', function () {
                var paid_amount = $('#paid_amount').maskMoney('unmasked')[0];
                $('#paid_amount').val(paid_amount);
            });
        });
    </script>
@endpush
