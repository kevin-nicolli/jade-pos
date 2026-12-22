@extends('layouts.app')

@section('title', 'Create Payment')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('purchase-returns.index') }}">Purchase Returns</a></li>
        <li class="breadcrumb-item"><a href="{{ route('purchase-returns.show', $purchase_return) }}">{{ $purchase_return->reference }}</a></li>
        <li class="breadcrumb-item active">Add Payment</li>
    </ol>
@endsection

@section('content')
    <x-ui.drawer id="purchaseReturnPaymentCreateDrawer" title="Record Payment" subtitle="Record a payment against {{ $purchase_return->reference }}." :open="true" :close-href="route('purchase-returns.show', $purchase_return)" max-width="sm:max-w-lg">
        @include('purchasesreturn::payments._form', ['purchase_return' => $purchase_return])
    </x-ui.drawer>
@endsection
