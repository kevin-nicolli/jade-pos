@extends('layouts.app')

@section('title', 'Edit Payment')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('purchase-returns.index') }}">Purchase Returns</a></li>
        <li class="breadcrumb-item"><a href="{{ route('purchase-returns.show', $purchase_return) }}">{{ $purchase_return->reference }}</a></li>
        <li class="breadcrumb-item active">Edit Payment</li>
    </ol>
@endsection

@section('content')
    <x-ui.drawer id="purchaseReturnPaymentEditDrawer" title="Edit Payment" subtitle="Update this payment against {{ $purchase_return->reference }}." :open="true" :close-href="route('purchase-returns.show', $purchase_return)" max-width="sm:max-w-lg">
        @include('purchasesreturn::payments._form', ['purchase_return' => $purchase_return, 'purchaseReturnPayment' => $purchaseReturnPayment])
    </x-ui.drawer>
@endsection
