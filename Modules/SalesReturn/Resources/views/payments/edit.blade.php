@extends('layouts.app')

@section('title', 'Edit Payment')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('sale-returns.index') }}">Sale Returns</a></li>
        <li class="breadcrumb-item"><a href="{{ route('sale-returns.show', $sale_return) }}">{{ $sale_return->reference }}</a></li>
        <li class="breadcrumb-item active">Edit Payment</li>
    </ol>
@endsection

@section('content')
<form id="payment-form" action="{{ route('sale-return-payments.update', $saleReturnPayment) }}" method="POST" class="space-y-5" data-guard-unsaved>
        @csrf
        @method('patch')
        <x-ui.card title="Payment Details" subtitle="Update payment against {{ $sale_return->reference }}.">
            @php $isEdit = isset($saleReturnPayment); @endphp
            <div class="admin-form-grid">
                <x-ui.input label="Reference" name="reference" required readonly :value="$isEdit ? $saleReturnPayment->reference : 'INV/'.$sale_return->reference" />
                <x-ui.input label="Date" name="date" type="date" required :value="$isEdit ? $saleReturnPayment->getAttributes()['date'] : now()->format('Y-m-d')" />
            </div>
            <div class="admin-form-grid-3">
                <x-ui.input label="Due Amount" name="due_amount" required readonly :value="format_currency($sale_return->due_amount)" />
                <div class="space-y-1.5">
                    <label for="amount" class="block text-sm font-semibold text-stone-700">Amount <span class="text-red-500">*</span></label>
                    <div class="flex gap-2">
                        <input id="amount" name="amount" type="text" inputmode="decimal" required value="{{ old('amount', $isEdit ? $saleReturnPayment->amount : '') }}" class="w-full min-h-[48px] rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100" placeholder="0.00">
                        <button id="getTotalAmount" class="btn btn-secondary shrink-0" type="button" title="Fill full due amount" aria-label="Fill full due amount"><i class="bi bi-check-square"></i></button>
                    </div>
                    @error('amount')<p class="text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                </div>
                <x-ui.select label="Payment Method" name="payment_method" required>
            <option value="Cash" @selected(old('payment_method', isset($saleReturnPayment) ? $saleReturnPayment->payment_method : 'Cash') === 'Cash')>Cash</option>
            <option value="GCash" @selected(old('payment_method', isset($saleReturnPayment) ? $saleReturnPayment->payment_method : 'Cash') === 'GCash')>GCash</option>
            <option value="Store Credit" @selected(old('payment_method', isset($saleReturnPayment) ? $saleReturnPayment->payment_method : 'Cash') === 'Store Credit')>Store Credit</option>
            <option value="Other" @selected(old('payment_method', isset($saleReturnPayment) ? $saleReturnPayment->payment_method : 'Cash') === 'Other')>Other</option>
                </x-ui.select>
            </div>
            <x-ui.textarea label="Note" name="note" rows="3" :value="$isEdit ? $saleReturnPayment->note : null" placeholder="Optional payment reference or notes" />
            <input type="hidden" value="{{ $sale_return->id }}" name="sale_return_id">
        </x-ui.card>
        <div class="admin-sticky-actions">
            <a href="{{ route('sale-returns.show', $sale_return) }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Update Payment</button>
        </div>
    </form>
@endsection

@push('page_scripts')
    <script src="{{ asset('js/jquery-mask-money.js') }}"></script>
    <script>
        $(document).ready(function () {
            $('#amount').maskMoney({
                prefix: '{{ settings()->currency->symbol }}',
                thousands: '{{ settings()->currency->thousand_separator }}',
                decimal: '{{ settings()->currency->decimal_separator }}',
            });
            $('#amount').maskMoney('mask');
            $('#getTotalAmount').on('click', function () {
                $('#amount').maskMoney('mask', {{ $sale_return->due_amount }});
            });
            $('#payment-form').on('submit', function () {
                var amount = $('#amount').maskMoney('unmasked')[0];
                $('#amount').val(amount);
            });
        });
    </script>
@endpush
