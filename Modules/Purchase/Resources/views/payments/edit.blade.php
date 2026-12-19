@extends('layouts.app')

@section('title', 'Edit Payment')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('purchases.index') }}">Purchases</a></li>
        <li class="breadcrumb-item"><a href="{{ route('purchases.show', $purchase) }}">{{ $purchase->reference }}</a></li>
        <li class="breadcrumb-item active">Edit Payment</li>
    </ol>
@endsection

@section('content')
    <x-ui.drawer id="purchasePaymentEditDrawer" title="Edit Payment" subtitle="Update this payment against {{ $purchase->reference }}." :open="true" :close-href="route('purchases.show', $purchase)" max-width="sm:max-w-lg">
        @include('purchase::payments._form', ['purchase' => $purchase, 'purchasePayment' => $purchasePayment])
    </x-ui.drawer>
@endsection
