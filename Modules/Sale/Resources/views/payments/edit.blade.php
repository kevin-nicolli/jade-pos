@extends('layouts.app')

@section('title', 'Edit Payment')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('sales.index') }}">Sales</a></li>
        <li class="breadcrumb-item"><a href="{{ route('sales.show', $sale) }}">{{ $sale->reference }}</a></li>
        <li class="breadcrumb-item active">Edit Payment</li>
    </ol>
@endsection

@section('content')
    <x-ui.drawer id="salePaymentEditDrawer" title="Edit Payment" subtitle="Update this payment against {{ $sale->reference }}." :open="true" :close-href="route('sales.show', $sale)" max-width="sm:max-w-lg">
        @include('sale::payments._form', ['sale' => $sale, 'salePayment' => $salePayment])
    </x-ui.drawer>
@endsection
