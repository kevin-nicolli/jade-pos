@extends('layouts.app')

@section('title', 'Sale Payments')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('sales.index') }}">Sales</a></li>
        <li class="breadcrumb-item"><a href="{{ route('sales.show', $sale) }}">{{ $sale->reference }}</a></li>
        <li class="breadcrumb-item active">Payments</li>
    </ol>
@endsection

@section('content')
    @php $addRoute = $sale->due_amount > 0 ? route('sale-payments.create', $sale->id) : null; @endphp
    <x-ui.datatable :data-table="$dataTable" :add-route="$addRoute" add-label="Add Payment" />
@endsection
