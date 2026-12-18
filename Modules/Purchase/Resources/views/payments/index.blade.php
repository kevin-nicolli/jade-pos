@extends('layouts.app')

@section('title', 'Purchase Payments')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('purchases.index') }}">Purchases</a></li>
        <li class="breadcrumb-item"><a href="{{ route('purchases.show', $purchase) }}">{{ $purchase->reference }}</a></li>
        <li class="breadcrumb-item active">Payments</li>
    </ol>
@endsection

@section('content')
    @php $addRoute = $purchase->due_amount > 0 ? route('purchase-payments.create', $purchase->id) : null; @endphp
    <x-ui.datatable :data-table="$dataTable" :add-route="$addRoute" add-label="Add Payment" />
@endsection
