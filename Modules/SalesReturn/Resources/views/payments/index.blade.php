@extends('layouts.app')

@section('title', 'Sale Return Payments')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('sale-returns.index') }}">Sale Returns</a></li>
        <li class="breadcrumb-item"><a href="{{ route('sale-returns.show', $sale_return) }}">{{ $sale_return->reference }}</a></li>
        <li class="breadcrumb-item active">Payments</li>
    </ol>
@endsection

@section('content')
    @php $addRoute = $sale_return->due_amount > 0 ? route('sale-return-payments.create', $sale_return->id) : null; @endphp
    <x-ui.datatable :data-table="$dataTable" :add-route="$addRoute" add-label="Add Payment" />
@endsection
