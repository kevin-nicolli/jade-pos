@extends('layouts.app')

@section('title', 'Create Payment')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('sale-returns.index') }}">Sale Returns</a></li>
        <li class="breadcrumb-item"><a href="{{ route('sale-returns.show', $sale_return) }}">{{ $sale_return->reference }}</a></li>
        <li class="breadcrumb-item active">Add Payment</li>
    </ol>
@endsection

@section('content')
    <x-ui.drawer id="saleReturnPaymentCreateDrawer" title="Record Payment" subtitle="Record a payment against {{ $sale_return->reference }}." :open="true" :close-href="route('sale-returns.show', $sale_return)" max-width="sm:max-w-lg">
        @include('salesreturn::payments._form', ['sale_return' => $sale_return])
    </x-ui.drawer>
@endsection
