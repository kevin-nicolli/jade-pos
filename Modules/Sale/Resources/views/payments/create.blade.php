@extends('layouts.app')

@section('title', 'Create Payment')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('sales.index') }}">Sales</a></li>
        <li class="breadcrumb-item"><a href="{{ route('sales.show', $sale) }}">{{ $sale->reference }}</a></li>
        <li class="breadcrumb-item active">Add Payment</li>
    </ol>
@endsection

@section('content')
    <x-ui.drawer id="salePaymentCreateDrawer" title="Add Payment" subtitle="Record a payment against {{ $sale->reference }}." :open="true" :close-href="route('sales.show', $sale)" max-width="sm:max-w-lg">
        @include('sale::payments._form', ['sale' => $sale])
    </x-ui.drawer>
@endsection
